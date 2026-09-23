import json
import os
from pathlib import Path
from threading import Lock

import pymysql
from fastapi import FastAPI, HTTPException
from pydantic import BaseModel, Field

import daily
import voyage

MODEL_DIR = Path(os.getenv("MODEL_DIR", "/models"))
train_lock = Lock()
app = FastAPI(title="Bunker Forecast", version="3.0")


class PredictionInput(BaseModel):
    vessel_id: str = Field(min_length=1, max_length=20)
    departure_port: str = Field(min_length=1, max_length=255)
    destination: str = Field(min_length=1, max_length=255)
    distance_nm: float = Field(gt=0, le=20_000)
    month: int = Field(default=1, ge=1, le=12)


class DailyPredictionInput(BaseModel):
    vessel_id: str = Field(min_length=1, max_length=20)
    ship_speed: float = Field(ge=6, le=20)
    steam_time: float = Field(ge=5, le=48)
    month: int = Field(default=1, ge=1, le=12)


def connection():
    return pymysql.connect(
        host=os.getenv("DB_HOST", "db"), port=int(os.getenv("DB_PORT", "3306")),
        user=os.getenv("DB_USERNAME", "bunker"), password=os.getenv("DB_PASSWORD", ""),
        database=os.getenv("DB_DATABASE", "bunker"), cursorclass=pymysql.cursors.DictCursor,
    )


def read_json(name):
    path = MODEL_DIR / name
    if not path.exists():
        raise HTTPException(status_code=503, detail="Model belum dilatih")
    return json.loads(path.read_text(encoding="utf-8"))


def save_json(name, data):
    path = MODEL_DIR / name
    temporary = MODEL_DIR / (name + ".tmp")
    temporary.write_text(json.dumps(data, indent=2), encoding="utf-8")
    os.replace(temporary, path)


@app.get("/health")
def health():
    voyage_files = ("voyage_model.json", "metadata.json", "voyage_total_mfo.cbm", "voyage_total_hsd.cbm")
    daily_files = ("daily_model.json", "daily_metadata.json", "daily_mfo.cbm", "daily_hsd.cbm")
    return {"status": "ok", "engine": "historical_validated",
            "trained": all((MODEL_DIR / name).exists() for name in voyage_files),
            "daily_trained": all((MODEL_DIR / name).exists() for name in daily_files)}


@app.post("/train")
@app.post("/train-daily")
def train_models():
    if not train_lock.acquire(blocking=False):
        raise HTTPException(status_code=409, detail="Training is already running")
    try:
        MODEL_DIR.mkdir(parents=True, exist_ok=True)
        db = connection()
        try:
            voyage_model, voyage_metadata = voyage.train(db, MODEL_DIR)
            daily_model, daily_metadata = daily.train(db, MODEL_DIR)
        finally:
            db.close()
        save_json("voyage_model.json", voyage_model)
        save_json("daily_model.json", daily_model)
        save_json("metadata.json", voyage_metadata)
        save_json("daily_metadata.json", daily_metadata)
        return {"training_rows": voyage_metadata["training_rows"],
                "daily_training_rows": daily_metadata["training_rows"],
                "voyage": voyage_metadata, "daily": daily_metadata}
    except ValueError as error:
        raise HTTPException(status_code=422, detail=str(error)) from error
    finally:
        train_lock.release()


@app.post("/predict")
def predict(payload: PredictionInput):
    if train_lock.locked():
        raise HTTPException(status_code=503, detail="Model sedang dilatih")
    model = read_json("voyage_model.json")
    metadata = read_json("metadata.json")
    vessel = payload.vessel_id.strip().upper()
    origin = payload.departure_port.strip().upper()
    destination = payload.destination.strip().upper()
    estimates, basis, samples, typical_distance = voyage.forecast(
        model, vessel, origin, destination, payload.distance_nm,
        voyage.load_fuel_models(MODEL_DIR))
    distance_warning = (basis == "kapal + rute" and typical_distance > 0
                        and not 0.7 <= payload.distance_nm / typical_distance <= 1.3)
    metrics = metadata["metrics"]
    vessel_validation = metadata.get("vessel_metrics", {}).get(vessel)
    api_validation = metadata.get("validation_source_counts", {}).get("api", 0)
    purchase_ready = (basis == "kapal + rute" and samples >= 10 and not distance_warning
                      and api_validation >= max(30, metadata["validation_rows"] * 0.8)
                      and vessel_validation is not None and vessel_validation["validation_rows"] >= 10
                      and all(vessel_validation[fuel + "_wape"] is not None
                              and vessel_validation[fuel + "_wape"] <= 15 for fuel in ("mfo", "hsd"))
                      and all(metrics[fuel]["wape"] is not None and metrics[fuel]["wape"] <= 15
                              and metrics[fuel]["p10_p90_coverage"] >= 75
                              and metrics[fuel]["p90_upper_coverage"] >= 90
                              for fuel in ("total_mfo", "total_hsd")))
    return {"vessel_id": vessel, "departure_port": origin, "destination": destination,
            "distance_nm": payload.distance_nm, **estimates,
            "basis": basis, "basis_samples": samples,
            "route_samples": samples if basis == "kapal + rute" else 0,
            "typical_distance_nm": typical_distance if basis == "kapal + rute" else None,
            "distance_warning": distance_warning, "purchase_ready": purchase_ready,
            "vessel_validation": vessel_validation,
            "metadata": metadata}


@app.post("/predict-daily")
def predict_daily(payload: DailyPredictionInput):
    if train_lock.locked():
        raise HTTPException(status_code=503, detail="Model sedang dilatih")
    config = read_json("daily_model.json")
    vessel = payload.vessel_id.strip().upper()
    if vessel not in config["known_vessels"]:
        raise HTTPException(status_code=422, detail="Kapal belum punya histori At Sea untuk model harian")
    row = {"vessel_id": vessel, "speed": payload.ship_speed, "time": payload.steam_time,
           "dist": payload.ship_speed * payload.steam_time, "month": payload.month}
    estimates = daily.predict(daily.load_models(MODEL_DIR), config["pure_hsd_vessels"],
                              config["residuals"], row)
    return {**estimates, "metadata": read_json("daily_metadata.json")}
