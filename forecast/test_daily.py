import unittest
from unittest.mock import patch

import pandas as pd

import daily


class DailyForecastTest(unittest.TestCase):
    def test_accuracy_includes_zero_fuel_reports(self):
        rows = pd.DataFrame([
            {"total_mfo": 200, "total_hsd": 20},
            {"total_mfo": 0, "total_hsd": 0},
        ])
        estimate = {"mfo": {"p10": 50, "p50": 100, "p90": 150},
                    "hsd": {"p10": 5, "p50": 10, "p90": 15}}

        with patch.object(daily, "predict", return_value=estimate):
            metrics = daily.evaluate(rows, None, None, None)

        self.assertEqual(metrics["mfo"]["wape"], 50)
        self.assertEqual(metrics["mfo"]["all_wape"], 100)
        self.assertEqual(metrics["mfo"]["small_or_zero_rows"], 1)
        self.assertEqual(metrics["hsd"]["all_wape"], 100)


if __name__ == "__main__":
    unittest.main()
