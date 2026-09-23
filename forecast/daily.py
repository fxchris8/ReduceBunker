"""At Sea fuel model: vessel, speed, time, distance, and month, validated forward in time."""

import os

import numpy as np
import pandas as pd
from catboost import CatBoostRegressor

FEATURES = {
    "mfo": ["vessel_id", "dist", "time", "speed", "month"],
    "hsd": ["vessel_id", "dist", "time", "speed"],
}
TARGETS = {"mfo": ("total_mfo", "dist", 100), "hsd": ("total_hsd", "time", 10)}


def fetch_reports(db):
    with db.cursor() as cursor:
        cursor.execute("""
            SELECT vessel_id, report_date, steam_dist, steam_time,
                   me_mfo, ae_mfo, boiler_mfo, me_hsd, ae_hsd, boiler_hsd, genset_consum_hsd
            FROM vessel_consumption_daily
            WHERE session_type = 'sea' AND steam_dist >= 40 AND steam_time BETWEEN 5 AND 48
              AND report_date <= CURRENT_DATE
            ORDER BY report_date
        """)
        rows = pd.DataFrame(cursor.fetchall())
    if rows.empty:
        return rows
    rows["vessel_id"] = rows["vessel_id"].astype(str).str.strip().str.upper()
    rows["dist"] = pd.to_numeric(rows["steam_dist"], errors="coerce")
    rows["time"] = pd.to_numeric(rows["steam_time"], errors="coerce")
    rows["speed"] = rows["dist"] / rows["time"]
    rows["month"] = pd.to_datetime(rows["report_date"]).dt.month
    for col in ("me_mfo", "ae_mfo", "boiler_mfo", "me_hsd", "ae_hsd", "boiler_hsd", "genset_consum_hsd"):
        rows[col] = pd.to_numeric(rows[col], errors="coerce").fillna(0)
    rows["total_mfo"] = rows[["me_mfo", "ae_mfo", "boiler_mfo"]].sum(axis=1)
    rows["total_hsd"] = rows[["me_hsd", "ae_hsd", "boiler_hsd", "genset_consum_hsd"]].sum(axis=1)
    return rows[rows["speed"].between(6, 20) & (rows["total_mfo"] >= 0) & (rows["total_hsd"] >= 0)].copy()


def fit(rows):
    models = {}
    for fuel, (target, _, minimum) in TARGETS.items():
        subset = rows[rows[target] > minimum]
        model = CatBoostRegressor(iterations=400, depth=6, learning_rate=0.05,
                                  loss_function="MAE", random_seed=42, thread_count=2,
                                  allow_writing_files=False, verbose=False)
        model.fit(subset[FEATURES[fuel]], subset[target], cat_features=["vessel_id"])
        models[fuel] = model
    zero_share = rows.groupby("vessel_id")["total_mfo"].agg(["count", lambda fuel: (fuel <= 100).mean()])
    pure_hsd = zero_share[(zero_share["count"] >= 20) & (zero_share["<lambda_0>"] >= 0.9)].index.tolist()
    return models, pure_hsd


def point(models, pure_hsd, row):
    features = pd.DataFrame([{
        "vessel_id": row["vessel_id"], "dist": row["dist"], "time": row["time"],
        "speed": row["speed"], "month": row["month"],
    }])
    return {
        "mfo": 0.0 if row["vessel_id"] in pure_hsd else max(0.0, float(models["mfo"].predict(features[FEATURES["mfo"]])[0])),
        "hsd": max(0.0, float(models["hsd"].predict(features[FEATURES["hsd"]])[0])),
    }


def calibrate(rows, models, pure_hsd):
    errors = {fuel: [] for fuel in TARGETS}
    for row in rows.to_dict("records"):
        predicted = point(models, pure_hsd, row)
        for fuel, (target, scale, minimum) in TARGETS.items():
            if row[target] > minimum:
                errors[fuel].append((row[target] - predicted[fuel]) / row[scale])
    return {fuel: {"p10": float(np.quantile(values, 0.1)), "p90": float(np.quantile(values, 0.9))}
            for fuel, values in errors.items()}


def predict(models, pure_hsd, bands, row):
    center = point(models, pure_hsd, row)
    estimates = {}
    for fuel, (_, scale, _) in TARGETS.items():
        if fuel == "mfo" and row["vessel_id"] in pure_hsd:
            estimates[fuel] = {"p10": 0.0, "p50": 0.0, "p90": 0.0}
            continue
        low = max(0.0, center[fuel] + bands[fuel]["p10"] * row[scale])
        high = max(center[fuel], center[fuel] + bands[fuel]["p90"] * row[scale])
        estimates[fuel] = {"p10": round(min(low, center[fuel]), 2),
                           "p50": round(center[fuel], 2), "p90": round(high, 2)}
    return estimates


def evaluate(rows, models, pure_hsd, bands):
    metrics = {}
    results = {fuel: [] for fuel in TARGETS}
    all_results = {fuel: [] for fuel in TARGETS}
    for row in rows.to_dict("records"):
        estimate = predict(models, pure_hsd, bands, row)
        for fuel, (target, _, minimum) in TARGETS.items():
            all_results[fuel].append((row[target], estimate[fuel]))
            if row[target] > minimum:
                results[fuel].append((row[target], estimate[fuel]))
    for fuel, observations in results.items():
        actual = np.array([item[0] for item in observations])
        predicted = np.array([item[1]["p50"] for item in observations])
        diff = np.abs(actual - predicted)
        metrics[fuel] = {
            "validation_rows": len(actual), "mae": round(float(diff.mean()), 2),
            "wape": round(float(diff.sum() / actual.sum() * 100), 2),
            "median_ape": round(float(np.median(diff / actual) * 100), 2),
            "p10_p90_coverage": round(100 * sum(item[1]["p10"] <= item[0] <= item[1]["p90"] for item in observations) / len(observations), 1),
            "p90_upper_coverage": round(100 * sum(item[0] <= item[1]["p90"] for item in observations) / len(observations), 1),
        }
        every = all_results[fuel]
        all_actual = np.array([item[0] for item in every])
        all_predicted = np.array([item[1]["p50"] for item in every])
        metrics[fuel].update({
            "all_validation_rows": len(every),
            "all_wape": round(float(np.abs(all_actual - all_predicted).sum() / all_actual.sum() * 100), 2)
            if all_actual.sum() else None,
            "small_or_zero_rows": len(every) - len(observations),
            "all_p90_upper_coverage": round(100 * sum(item[0] <= item[1]["p90"] for item in every) / len(every), 1),
        })
    return metrics


def train(db, model_dir):
    rows = fetch_reports(db)
    if len(rows) < 100:
        raise ValueError("At least 100 valid At Sea reports are required")
    dates = sorted(rows["report_date"].unique())
    first_cut, second_cut = dates[int(len(dates) * 0.6)], dates[int(len(dates) * 0.8)]
    learning = rows[rows["report_date"] < first_cut]
    calibration = rows[(rows["report_date"] >= first_cut) & (rows["report_date"] < second_cut)]
    validation = rows[rows["report_date"] >= second_cut]
    early_models, early_pure = fit(learning)
    bands = calibrate(calibration, early_models, early_pure)
    metrics = evaluate(validation, early_models, early_pure, bands)
    final_models, final_pure = fit(rows)
    for fuel, model in final_models.items():
        path = model_dir / f"daily_{fuel}.cbm"
        temporary = model_dir / f"daily_{fuel}.tmp"
        model.save_model(str(temporary))
        os.replace(temporary, path)
    configuration = {"pure_hsd_vessels": final_pure, "known_vessels": sorted(rows["vessel_id"].unique()),
                     "residuals": bands}
    metadata = {"engine": "catboost_daily", "training_rows": len(rows),
                "calibration_rows": len(calibration), "validation_rows": len(validation),
                "validated_from": str(second_cut), "validated_until": str(rows["report_date"].max()),
                "metrics": metrics, "features": FEATURES,
                "excluded_from_metrics": "Fuel <=100 L MFO or <=10 L HSD"}
    return configuration, metadata


def load_models(model_dir):
    models = {}
    for fuel in TARGETS:
        model = CatBoostRegressor()
        model.load_model(str(model_dir / f"daily_{fuel}.cbm"))
        models[fuel] = model
    return models
