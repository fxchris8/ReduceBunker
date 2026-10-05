"""Distance-normalized voyage forecast with chronological calibration and audit metrics."""

import json
import os

import numpy as np
import pandas as pd
from catboost import CatBoostRegressor

TARGETS = {"duration_hours": "hours", "total_mfo": "mfo", "total_hsd": "hsd"}
FUEL_FEATURES = ["vessel_id", "departure_port", "destination", "distance_nm"]
SUSPECT_ROB_COPY_MIN_LITERS = 10000


def suspect_rob_copy(payload):
    """Reject a high-volume HSD consumption value copied from arrival ROB."""
    try:
        report = json.loads(payload or "{}")
    except (TypeError, json.JSONDecodeError):
        return False
    if not isinstance(report, dict):
        return False
    engine = report.get("M/E HSD CONSUMPTION AT SEA")
    rob = report.get("ROB HSD")
    try:
        return float(engine) >= SUSPECT_ROB_COPY_MIN_LITERS and abs(float(engine) - float(rob)) < 0.01
    except (TypeError, ValueError):
        return False


def fetch_voyages(db):
    with db.cursor() as cursor:
        cursor.execute("""
            SELECT vessel_id, departure_port, destination, departure_at, arrival_at, source,
                   distance_nm, total_mfo, total_hsd, arrival_payload
            FROM voyages
            WHERE departure_payload IS NOT NULL AND departure_at IS NOT NULL AND arrival_at > departure_at
              AND arrival_at <= CURRENT_TIMESTAMP AND distance_nm > 0
              AND departure_port REGEXP '[A-Za-z]' AND destination REGEXP '[A-Za-z]'
              AND COALESCE(total_mfo, 0) + COALESCE(total_hsd, 0) > 0
              AND NOT (COALESCE(hsd_at_sea, 0) >= 10000 AND rob_hsd IS NOT NULL AND ABS(hsd_at_sea - rob_hsd) < 0.01)
              AND COALESCE(JSON_UNQUOTE(JSON_EXTRACT(arrival_payload, '$._event_time_unmeasured')), 'false') <> 'true'
              AND COALESCE(JSON_UNQUOTE(JSON_EXTRACT(departure_payload, '$._event_time_unmeasured')), 'false') <> 'true'
            ORDER BY arrival_at
        """)
        rows = pd.DataFrame(cursor.fetchall())
    if rows.empty:
        return rows
    rows["hours"] = (pd.to_datetime(rows["arrival_at"]) - pd.to_datetime(rows["departure_at"])).dt.total_seconds() / 3600
    rows["distance_nm"] = pd.to_numeric(rows["distance_nm"], errors="coerce")
    rows["mfo"] = pd.to_numeric(rows["total_mfo"], errors="coerce")
    rows["hsd"] = pd.to_numeric(rows["total_hsd"], errors="coerce")
    rows = rows[(rows["distance_nm"] / rows["hours"]).between(1, 25)
                & (rows["mfo"] >= 0) & (rows["hsd"] >= 0) & (rows["mfo"] + rows["hsd"] > 0)].copy()
    for col in ("vessel_id", "departure_port", "destination"):
        rows[col] = rows[col].astype(str).str.strip().str.upper()
    rows["route"] = rows["departure_port"] + "|" + rows["destination"]
    rows["vessel_route"] = rows["vessel_id"] + "|" + rows["route"]
    return rows


def _stats(rows):
    distance = rows["distance_nm"]
    return {
        "samples": len(rows),
        "median_distance_nm": float(distance.median()),
        "rates": {output: float((rows[column] / distance).median()) for output, column in TARGETS.items()},
    }


def fit(rows):
    return {
        "fleet": _stats(rows),
        "vessels": {key: _stats(group) for key, group in rows.groupby("vessel_id") if len(group) >= 10},
        "routes": {key: _stats(group) for key, group in rows.groupby("vessel_route") if len(group) >= 5},
    }


def point(model, vessel, origin, destination):
    route_key = vessel + "|" + origin + "|" + destination
    if route_key in model["routes"]:
        return model["routes"][route_key], "kapal + rute"
    if vessel in model["vessels"]:
        return model["vessels"][vessel], "kapal"
    return model["fleet"], "armada"


def fit_fuel_models(rows):
    models = {}
    for target in ("total_mfo", "total_hsd"):
        model = CatBoostRegressor(iterations=400, depth=6, learning_rate=0.05,
                                  loss_function="MAE", random_seed=42, thread_count=2,
                                  allow_writing_files=False, verbose=False)
        model.fit(rows[FUEL_FEATURES], rows[TARGETS[target]],
                  cat_features=["vessel_id", "departure_port", "destination"])
        models[target] = model
    return models


def fuel_center(models, vessel, origin, destination, distance):
    features = pd.DataFrame([{"vessel_id": vessel, "departure_port": origin,
                              "destination": destination, "distance_nm": distance}])
    return {target: max(0.0, float(model.predict(features[FUEL_FEATURES])[0]))
            for target, model in models.items()}


def residuals(rows, model, fuel_models=None):
    errors = {target: [] for target in TARGETS}
    for row in rows.itertuples(index=False):
        stats, _ = point(model, row.vessel_id, row.departure_port, row.destination)
        fuel = fuel_center(fuel_models, row.vessel_id, row.departure_port,
                           row.destination, row.distance_nm) if fuel_models else {}
        for target, column in TARGETS.items():
            predicted_rate = fuel[target] / row.distance_nm if target in fuel else stats["rates"][target]
            errors[target].append(getattr(row, column) / row.distance_nm - predicted_rate)
    return {target: {"p10": float(np.quantile(values, 0.1)), "p90": float(np.quantile(values, 0.9))}
            for target, values in errors.items()}


def forecast(model, vessel, origin, destination, distance, fuel_models=None):
    stats, basis = point(model, vessel, origin, destination)
    bands = model["residuals"]
    fuel = fuel_center(fuel_models, vessel, origin, destination, distance) if fuel_models else {}
    estimates = {}
    for target in TARGETS:
        mid = fuel.get(target, max(0, stats["rates"][target]) * distance)
        low = max(0, mid + bands[target]["p10"] * distance)
        high = max(mid, mid + bands[target]["p90"] * distance)
        estimates[target] = {"p10": round(min(low, mid), 2), "p50": round(mid, 2), "p90": round(high, 2)}
    return estimates, basis, stats["samples"], stats["median_distance_nm"]


def evaluate(rows, model, fuel_models=None):
    results = {target: {"actual": [], "predicted": [], "covered": [], "upper": []} for target in TARGETS}
    by_vessel = {}
    for row in rows.itertuples(index=False):
        estimates, _, _, _ = forecast(model, row.vessel_id, row.departure_port,
                                      row.destination, row.distance_nm, fuel_models)
        vessel_results = by_vessel.setdefault(row.vessel_id, {"rows": 0, "actual_mfo": 0.0, "error_mfo": 0.0,
                                                               "actual_hsd": 0.0, "error_hsd": 0.0})
        vessel_results["rows"] += 1
        for target, column in TARGETS.items():
            actual = float(getattr(row, column))
            results[target]["actual"].append(actual)
            results[target]["predicted"].append(estimates[target]["p50"])
            results[target]["covered"].append(estimates[target]["p10"] <= actual <= estimates[target]["p90"])
            results[target]["upper"].append(actual <= estimates[target]["p90"])
            if target in ("total_mfo", "total_hsd"):
                fuel = "mfo" if target == "total_mfo" else "hsd"
                vessel_results["actual_" + fuel] += actual
                vessel_results["error_" + fuel] += abs(actual - estimates[target]["p50"])
    metrics = {}
    for target, result in results.items():
        actual = np.array(result["actual"])
        difference = np.abs(actual - result["predicted"])
        metrics[target] = {
            "validation_rows": len(actual),
            "mae": round(float(difference.mean()), 2),
            "wape": round(float(difference.sum() / actual.sum() * 100), 2) if actual.sum() else None,
            "p10_p90_coverage": round(float(np.mean(result["covered"]) * 100), 1),
            "p90_upper_coverage": round(float(np.mean(result["upper"]) * 100), 1),
        }
    vessel_metrics = {vessel: {
        "validation_rows": data["rows"],
        "mfo_wape": round(data["error_mfo"] / data["actual_mfo"] * 100, 1) if data["actual_mfo"] else None,
        "hsd_wape": round(data["error_hsd"] / data["actual_hsd"] * 100, 1) if data["actual_hsd"] else None,
    } for vessel, data in by_vessel.items() if data["rows"] >= 5}
    return metrics, vessel_metrics


def train(db, model_dir):
    rows = fetch_voyages(db)
    if len(rows) < 100:
        raise ValueError("At least 100 valid completed voyages are required")
    dates = sorted(pd.to_datetime(rows["arrival_at"]).dt.date.unique())
    first_cut = dates[int(len(dates) * 0.6)]
    second_cut = dates[int(len(dates) * 0.8)]
    dates_by_row = pd.to_datetime(rows["arrival_at"]).dt.date
    learning = rows[dates_by_row < first_cut]
    calibration = rows[(dates_by_row >= first_cut) & (dates_by_row < second_cut)]
    validation = rows[dates_by_row >= second_cut]
    if min(len(learning), len(calibration), len(validation)) < 30:
        raise ValueError("Too few voyages in a chronological training split")
    earlier_model = fit(learning)
    earlier_fuel_models = fit_fuel_models(learning)
    earlier_model["residuals"] = residuals(calibration, earlier_model, earlier_fuel_models)
    metrics, vessel_metrics = evaluate(validation, earlier_model, earlier_fuel_models)
    final_model = fit(rows)
    final_model["residuals"] = earlier_model["residuals"]
    final_model["trained_until"] = str(rows["arrival_at"].max())
    for target, model in fit_fuel_models(rows).items():
        path = model_dir / f"voyage_{target}.cbm"
        temporary = model_dir / f"voyage_{target}.tmp"
        model.save_model(str(temporary))
        os.replace(temporary, path)
    return final_model, {
        "engine": "median_duration_catboost_fuel", "fuel_features": FUEL_FEATURES,
        "training_rows": len(rows), "calibration_rows": len(calibration), "validation_rows": len(validation),
        "validated_from": str(second_cut), "validated_until": str(rows["arrival_at"].max()),
        "source_counts": {str(key): int(value) for key, value in rows["source"].value_counts().items()},
        "validation_source_counts": {str(key): int(value) for key, value in validation["source"].value_counts().items()},
        "metrics": metrics, "vessel_metrics": vessel_metrics,
    }


def load_fuel_models(model_dir):
    models = {}
    for target in ("total_mfo", "total_hsd"):
        model = CatBoostRegressor()
        model.load_model(str(model_dir / f"voyage_{target}.cbm"))
        models[target] = model
    return models
