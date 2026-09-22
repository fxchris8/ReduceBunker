import json
import os
from pathlib import Path
from threading import Lock

import pandas as pd
import pymysql
from catboost import CatBoostRegressor
from fastapi import FastAPI, HTTPException
from pydantic import BaseModel, Field


MODEL_DIR = Path(os.getenv("MODEL_DIR", "/models"))
FEATURES = ["vessel_id", "departure_port", "destination", "distance_nm", "month"]
CATEGORICAL = ["vessel_id", "departure_port", "destination"]
TARGETS = ["duration_hours", "total_mfo", "total_hsd"]
QUANTILES = [0.1, 0.5, 0.9]
train_lock = Lock()
app = FastAPI(title="Bunker Forecast", version="1.0")


class PredictionInput(BaseModel):
    vessel_id: str = Field(min_length=1, max_length=20)
    departure_port: str = Field(min_length=1, max_length=255)
    destination: str = Field(min_length=1, max_length=255)
    distance_nm: float = Field(gt=0, le=20_000)
    month: int = Field(default=1, ge=1, le=12)


def connection():
    return pymysql.connect(
        host=os.getenv("DB_HOST", "db"),
        port=int(os.getenv("DB_PORT", "3306")),
        user=os.getenv("DB_USERNAME", "bunker"),
        password=os.getenv("DB_PASSWORD", ""),
        database=os.getenv("DB_DATABASE", "bunker"),
        cursorclass=pymysql.cursors.DictCursor,
    )


def training_data() -> pd.DataFrame:
    query = """
        SELECT vessel_id, departure_port, destination, distance_nm,
               duration_hours, total_mfo, total_hsd,
               MONTH(arrival_at) AS month, arrival_at
        FROM voyages
        WHERE departure_at IS NOT NULL
          AND arrival_at IS NOT NULL
          AND duration_hours BETWEEN 1 AND 720
          AND distance_nm BETWEEN 1 AND 20000
          AND average_speed_knots BETWEEN 1 AND 40
          AND total_mfo >= 0
          AND total_hsd >= 0
          AND arrival_at <= NOW()
        ORDER BY arrival_at
    """
    db = connection()
    try:
        with db.cursor() as cursor:
            cursor.execute(query)
            data = pd.DataFrame(cursor.fetchall())
            for column in ["distance_nm", *TARGETS, "month"]:
                data[column] = pd.to_numeric(data[column]).astype(float)
            return data
    finally:
        db.close()


def grouped_mean(train: pd.DataFrame, valid: pd.DataFrame, target: str) -> pd.Series:
    keys = ["vessel_id", "departure_port", "destination"]
    means = train.groupby(keys, observed=True)[target].mean()
    global_mean = float(train[target].mean())
    return valid.apply(lambda row: means.get(tuple(row[key] for key in keys), global_mean), axis=1)


def mae(actual: pd.Series, predicted) -> float:
    return float((actual.reset_index(drop=True) - pd.Series(predicted).reset_index(drop=True)).abs().mean())


def model_path(target: str) -> Path:
    return MODEL_DIR / f"{target}.cbm"


def metadata_path() -> Path:
    return MODEL_DIR / "metadata.json"


@app.get("/health")
def health():
    return {"status": "ok", "trained": metadata_path().exists()}


@app.post("/train")
def train_models():
    if not train_lock.acquire(blocking=False):
        raise HTTPException(status_code=409, detail="Training is already running")

    try:
        data = training_data()
        if len(data) < 100:
            raise HTTPException(status_code=422, detail="At least 100 valid voyages are required")

        split = max(1, int(len(data) * 0.8))
        train = data.iloc[:split].copy()
        valid = data.iloc[split:].copy()
        MODEL_DIR.mkdir(parents=True, exist_ok=True)
        metrics = {}

        for target in TARGETS:
            model = CatBoostRegressor(
                loss_function="MultiQuantile:alpha=0.1,0.5,0.9",
                iterations=400,
                depth=6,
                learning_rate=0.05,
                random_seed=42,
                verbose=False,
                allow_writing_files=False,
            )
            model.fit(
                train[FEATURES],
                train[target],
                cat_features=CATEGORICAL,
                eval_set=(valid[FEATURES], valid[target]),
                early_stopping_rounds=40,
                use_best_model=True,
            )
            predictions = model.predict(valid[FEATURES])
            model_mae = mae(valid[target], predictions[:, 1])
            mean_mae = mae(valid[target], grouped_mean(train, valid, target))
            model.save_model(model_path(target))
            metrics[target] = {
                "mae": round(model_mae, 2),
                "mean_baseline_mae": round(mean_mae, 2),
                "improves_mean": model_mae <= mean_mae,
            }

        metadata = {
            "training_rows": len(train),
            "validation_rows": len(valid),
            "first_arrival": str(data["arrival_at"].min()),
            "last_arrival": str(data["arrival_at"].max()),
            "metrics": metrics,
        }
        metadata_path().write_text(json.dumps(metadata, indent=2), encoding="utf-8")
        return metadata
    finally:
        train_lock.release()


@app.post("/predict")
def predict(payload: PredictionInput):
    if not metadata_path().exists():
        raise HTTPException(status_code=503, detail="Models have not been trained")

    row = pd.DataFrame([{
        "vessel_id": payload.vessel_id.strip().upper(),
        "departure_port": payload.departure_port.strip().upper(),
        "destination": payload.destination.strip().upper(),
        "distance_nm": payload.distance_nm,
        "month": payload.month,
    }])
    result = {}

    for target in TARGETS:
        model = CatBoostRegressor()
        model.load_model(model_path(target))
        values = sorted(float(value) for value in model.predict(row)[0])
        result[target] = {
            "p10": round(max(0.0, values[0]), 2),
            "p50": round(max(0.0, values[1]), 2),
            "p90": round(max(0.0, values[2]), 2),
        }

    db = connection()
    try:
        with db.cursor() as cursor:
            cursor.execute(
                """SELECT duration_hours, total_mfo, total_hsd FROM voyages
                   WHERE vessel_id=%s AND departure_port=%s AND destination=%s
                     AND departure_at IS NOT NULL AND arrival_at IS NOT NULL
                     AND duration_hours BETWEEN 1 AND 720
                     AND distance_nm BETWEEN 1 AND 20000
                     AND average_speed_knots BETWEEN 1 AND 40
                     AND total_mfo >= 0 AND total_hsd >= 0
                     AND arrival_at <= NOW()""",
                (row.iloc[0]["vessel_id"], row.iloc[0]["departure_port"], row.iloc[0]["destination"]),
            )
            history = cursor.fetchall()
    finally:
        db.close()

    # Sparse categorical routes are stabilized with their own observed quantiles.
    # The model remains dominant for unseen routes; known routes get empirical calibration.
    if len(history) >= 3:
        for target in TARGETS:
            observed = pd.Series([float(item[target]) for item in history])
            empirical = observed.quantile(QUANTILES).tolist()
            calibrated = sorted(
                0.1 * result[target][label] + 0.9 * value
                for label, value in zip(["p10", "p50", "p90"], empirical)
            )
            result[target] = dict(zip(["p10", "p50", "p90"], [round(max(0, value), 2) for value in calibrated]))

    result["route_samples"] = len(history)

    result["metadata"] = json.loads(metadata_path().read_text(encoding="utf-8"))
    return result
