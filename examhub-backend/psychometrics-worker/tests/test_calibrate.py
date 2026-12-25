import unittest
from pathlib import Path
import sys

import numpy as np
from scipy.special import expit

sys.path.insert(0, str(Path(__file__).resolve().parents[1]))
from calibrate import Limits, calibrate_rasch


class RaschCalibrationTests(unittest.TestCase):
    def test_calibrates_ordered_difficulties_and_preserves_missing(self):
        rows = []
        for index in range(400):
            ability = ((index % 101) - 50) / 25
            row = []
            for difficulty in (-1.0, 0.0, 1.0):
                p = 1.0 / (1.0 + __import__("math").exp(-(ability - difficulty)))
                row.append(int(((index * 37 + len(row) * 19) % 100) / 100 < p))
            if index % 11 == 0:
                row[1] = None
            rows.append(row)
        output = calibrate_rasch(
            {"itemIds": ["easy", "middle", "hard"], "responses": rows},
            Limits(min_calibration_n=100, max_iterations=500, tolerance=1e-4),
        )
        self.assertTrue(output["converged"])
        difficulties = [item["difficulty"] for item in output["items"]]
        self.assertLess(difficulties[0], difficulties[1])
        self.assertLess(difficulties[1], difficulties[2])
        self.assertEqual(output["items"][1]["validResponseCount"], 400 - 37)
        self.assertTrue(all(item["difficultyStandardError"] > 0 for item in output["items"]))

    def test_rejects_invalid_and_insufficient_matrices(self):
        with self.assertRaisesRegex(ValueError, "insufficient_calibration_sample"):
            calibrate_rasch({"itemIds": ["i"], "responses": [[1], [0]]})
        with self.assertRaisesRegex(ValueError, "responses_must_be_binary_or_null"):
            calibrate_rasch({"itemIds": ["i"], "responses": [[2]]}, Limits(min_calibration_n=1))

    def test_flags_extreme_item_at_bound(self):
        output = calibrate_rasch(
            {"itemIds": ["all-correct"], "responses": [[1]] * 200},
            Limits(min_calibration_n=100),
        )
        self.assertEqual(output["items"][0]["status"], "boundary_estimate")
        self.assertEqual(output["items"][0]["difficulty"], -4.0)
        self.assertIsNone(output["items"][0]["difficultyStandardError"])

    def test_rasch_marginal_likelihood_and_information_criteria_match_direct_quadrature(self):
        output = calibrate_rasch(
            {"itemIds": ["item"], "responses": [[1], [0]]},
            Limits(min_calibration_n=2, quadrature_order=21),
        )
        nodes, weights = np.polynomial.hermite.hermgauss(21)
        theta = np.sqrt(2.0) * nodes
        prior = weights / np.sqrt(np.pi)
        difficulty = output["items"][0]["difficulty"]
        probabilities = expit(theta - difficulty)
        direct_log_likelihood = np.log(prior @ probabilities) + np.log(prior @ (1.0 - probabilities))
        self.assertAlmostEqual(output["logLikelihood"], float(direct_log_likelihood), places=12)
        self.assertEqual(output["parameterCount"], 1)
        self.assertEqual(output["observedResponseCount"], 2)
        self.assertAlmostEqual(output["aic"], 2 - 2 * direct_log_likelihood, places=12)
        self.assertAlmostEqual(output["bic"], np.log(2) - 2 * direct_log_likelihood, places=12)

    def test_rejects_response_cell_count_above_configured_limit(self):
        with self.assertRaisesRegex(ValueError, "response_matrix_exceeds_limit"):
            calibrate_rasch(
                {"itemIds": ["i1", "i2"], "responses": [[1, 0], [0, 1]]},
                Limits(min_calibration_n=1, max_response_cells=3),
            )


if __name__ == "__main__":
    unittest.main()
