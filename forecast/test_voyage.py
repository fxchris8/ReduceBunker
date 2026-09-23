import unittest
from unittest.mock import patch

import pandas as pd

import voyage


class VoyageForecastTest(unittest.TestCase):
    def test_fuel_model_center_uses_distance_calibrated_bounds(self):
        rows = pd.DataFrame([{
            "vessel_id": "RET", "departure_port": "JAKARTA", "destination": "PERAWANG",
            "vessel_route": "RET|JAKARTA|PERAWANG", "distance_nm": 100,
            "hours": 10, "mfo": 1000, "hsd": 100,
        }] * 10)
        model = voyage.fit(rows)
        model["residuals"] = {target: {"p10": -1, "p90": 2} for target in voyage.TARGETS}

        with patch.object(voyage, "fuel_center", return_value={"total_mfo": 3000, "total_hsd": 400}):
            estimate, _, _, _ = voyage.forecast(model, "RET", "JAKARTA", "PERAWANG", 200, object())

        self.assertEqual(estimate["total_mfo"], {"p10": 2800, "p50": 3000, "p90": 3400})
        self.assertEqual(estimate["total_hsd"], {"p10": 200, "p50": 400, "p90": 800})

    def test_rejects_high_hsd_consumption_copied_from_rob(self):
        self.assertTrue(voyage.suspect_rob_copy('{"M/E HSD CONSUMPTION AT SEA":"88901","ROB HSD":"88901"}'))
        self.assertFalse(voyage.suspect_rob_copy('{"M/E HSD CONSUMPTION AT SEA":"88901","ROB HSD":"90000"}'))
        self.assertFalse(voyage.suspect_rob_copy('{"M/E HSD CONSUMPTION AT SEA":"500","ROB HSD":"500"}'))

    def test_distance_scales_each_quantile_once(self):
        rows = pd.DataFrame([{
            "vessel_id": "RET", "departure_port": "JAKARTA", "destination": "PERAWANG",
            "vessel_route": "RET|JAKARTA|PERAWANG", "distance_nm": 100,
            "hours": 10, "mfo": 1000, "hsd": 100,
        }] * 10)
        model = voyage.fit(rows)
        model["residuals"] = {target: {"p10": -1, "p90": 2} for target in voyage.TARGETS}

        estimate, basis, samples, _ = voyage.forecast(model, "RET", "JAKARTA", "PERAWANG", 200)

        self.assertEqual((basis, samples), ("kapal + rute", 10))
        self.assertEqual(estimate["total_mfo"], {"p10": 1800, "p50": 2000, "p90": 2400})
        self.assertEqual(estimate["total_hsd"], {"p10": 0, "p50": 200, "p90": 600})


if __name__ == "__main__":
    unittest.main()
