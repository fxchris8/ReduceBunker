"""Read-only check of loaders and saved model metadata; never trains models."""

import json
import sys
import urllib.request
import pandas as pd
import app
import daily
import voyage

db = app.connection()
try:
    journeys = voyage.fetch_voyages(db)
    reports = daily.fetch_reports(db)
    with db.cursor() as cursor:
        cursor.execute("""SELECT COUNT(*) AS reports FROM voyages
            WHERE departure_payload IS NOT NULL AND departure_at IS NOT NULL AND distance_nm > 0
              AND arrival_at <= CURRENT_TIMESTAMP
              AND departure_port REGEXP '[A-Za-z]' AND destination REGEXP '[A-Za-z]'
              AND distance_nm / NULLIF(TIMESTAMPDIFF(SECOND, departure_at, arrival_at) / 3600.0, 0) BETWEEN 1 AND 25
              AND COALESCE(total_mfo, 0) + COALESCE(total_hsd, 0) > 0
              AND NOT (COALESCE(hsd_at_sea, 0) >= 10000 AND rob_hsd IS NOT NULL AND ABS(hsd_at_sea - rob_hsd) < 0.01)
              AND COALESCE(JSON_UNQUOTE(JSON_EXTRACT(arrival_payload, '$._event_time_unmeasured')), 'false') <> 'true'
              AND COALESCE(JSON_UNQUOTE(JSON_EXTRACT(departure_payload, '$._event_time_unmeasured')), 'false') <> 'true'
        """)
        analysis_count = cursor.fetchone()["reports"]
finally:
    db.close()

print(json.dumps({"health": app.health(), "analysis_all_history": analysis_count,
                  "forecast_journeys": len(journeys), "forecast_daily_reports": len(reports),
                  "nonpositive_journey_fuel": int((journeys.mfo + journeys.hsd <= 0).sum())}))
if len(journeys) != analysis_count or (journeys.mfo + journeys.hsd <= 0).any():
    raise RuntimeError("Forecast and analysis cohorts disagree; check negative fuel or loader guards.")
for name in ("metadata.json", "daily_metadata.json"):
    metadata = app.read_json(name)
    print(json.dumps({"file": name, "metadata": {key: value for key, value in metadata.items() if key != "vessel_metrics"}}))

if "--baseline" in sys.argv:
    dates = sorted(pd.to_datetime(journeys.arrival_at).dt.date.unique())
    first_cut, second_cut = dates[int(len(dates) * 0.6)], dates[int(len(dates) * 0.8)]
    event_dates = pd.to_datetime(journeys.arrival_at).dt.date
    baseline = voyage.fit(journeys[event_dates < first_cut])
    baseline["residuals"] = voyage.residuals(journeys[(event_dates >= first_cut) & (event_dates < second_cut)], baseline)
    metrics, _ = voyage.evaluate(journeys[event_dates >= second_cut], baseline)
    print(json.dumps({"median_baseline_same_split": metrics}))

if "--predict" in sys.argv:
    last = journeys.iloc[-1]
    payload = {"vessel_id": last.vessel_id, "departure_port": last.departure_port,
               "destination": last.destination, "distance_nm": float(last.distance_nm)}
    request = urllib.request.Request("http://localhost:8000/predict", json.dumps(payload).encode(),
                                     {"Content-Type": "application/json"})
    with urllib.request.urlopen(request, timeout=15) as response:
        prediction = json.load(response)
    for target in voyage.TARGETS:
        values = prediction[target]
        assert 0 <= values["p10"] <= values["p50"] <= values["p90"], target
    print(json.dumps({"http_prediction": payload, "purchase_ready": prediction["purchase_ready"],
                      "estimates": {target: prediction[target] for target in voyage.TARGETS}}))
