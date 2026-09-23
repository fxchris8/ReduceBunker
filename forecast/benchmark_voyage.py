"""Compare candidate voyage models on the same later-in-time holdout; no writes."""

import numpy as np
import pandas as pd
from catboost import CatBoostRegressor

import app
import voyage


def main():
    db = app.connection()
    try:
        rows = voyage.fetch_voyages(db)
    finally:
        db.close()
    dates = pd.to_datetime(rows["arrival_at"]).dt.date
    unique_dates = sorted(dates.unique())
    features = ["vessel_id", "departure_port", "destination", "distance_nm", "month"]
    for start_fraction, end_fraction in ((0.4, 0.6), (0.6, 0.8), (0.8, 1.0)):
        start = unique_dates[int(len(unique_dates) * start_fraction)]
        end = unique_dates[int(len(unique_dates) * end_fraction)] if end_fraction < 1 else None
        learning = rows[dates < start].copy()
        validation = rows[(dates >= start) & ((dates < end) if end else True)].copy()
        for frame in (learning, validation):
            frame["month"] = pd.to_datetime(frame["arrival_at"]).dt.month
        baseline = voyage.fit(learning)
        print(f"holdout {start} to {end or 'latest'}: {len(validation)} voyages")
        for output, target in voyage.TARGETS.items():
            actual = validation[target].to_numpy()
            median = np.array([voyage.point(baseline, row.vessel_id, row.departure_port,
                                            row.destination)[0]["rates"][output] * row.distance_nm
                               for row in validation.itertuples(index=False)])
            scores = {"median": np.abs(actual - median).sum() / actual.sum() * 100}
            for mode in ("amount", "per_nm", "amount_no_month"):
                model = CatBoostRegressor(iterations=400, depth=6, learning_rate=0.05,
                                          loss_function="MAE", random_seed=42, thread_count=2,
                                          allow_writing_files=False, verbose=False)
                selected = features[:-1] if mode == "amount_no_month" else features
                labels = learning[target] / learning["distance_nm"] if mode == "per_nm" else learning[target]
                model.fit(learning[selected], labels,
                          cat_features=["vessel_id", "departure_port", "destination"])
                predicted = model.predict(validation[selected])
                if mode == "per_nm":
                    predicted *= validation["distance_nm"].to_numpy()
                scores[mode] = np.abs(actual - np.maximum(0, predicted)).sum() / actual.sum() * 100
            print(output, {name: round(float(value), 2) for name, value in scores.items()})


if __name__ == "__main__":
    main()
