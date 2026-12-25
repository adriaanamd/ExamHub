import json
import subprocess
import unittest
from pathlib import Path
import sys

import numpy as np

sys.path.insert(0, str(Path(__file__).resolve().parents[1]))
from calibrate_irt import IrtLimits, _expectation, calibrate_2pl, calibrate_3pl
from simulate import SimulationConfig, generate_synthetic_dataset


class TwoParameterCalibrationTests(unittest.TestCase):
    def test_marginal_likelihood_matches_direct_quadrature_fixture(self):
        responses = np.asarray([[1.0], [0.0]])
        observed = np.ones((2, 1), dtype=bool)
        theta = np.asarray([-1.0, 0.0, 1.0])
        weights = np.asarray([0.25, 0.5, 0.25])
        discrimination = np.asarray([1.0])
        difficulty = np.asarray([0.25])
        guessing = np.asarray([0.0])
        posterior, log_likelihood = _expectation(
            responses, observed, discrimination, difficulty, guessing,
            theta, np.log(weights),
        )
        probability = 1.0 / (1.0 + np.exp(-(theta - 0.25)))
        direct = np.log(float(weights @ probability)) + np.log(float(weights @ (1.0 - probability)))
        self.assertAlmostEqual(log_likelihood, direct, places=12)
        np.testing.assert_allclose(posterior.sum(axis=1), np.ones(2), atol=1e-14)

    def test_recovers_synthetic_difficulties_and_positive_discriminations(self):
        dataset = generate_synthetic_dataset(SimulationConfig(
            model="2pl", student_count=500, item_count=12, seed=811,
            ability_distribution="normal", difficulty_distribution="uniform",
            difficulty_min=-1.8, difficulty_max=1.8, missing_response_rate=0.01,
        ))
        output = calibrate_2pl(
            {
                "itemIds": [f"item-{index}" for index in range(dataset.item_count)],
                "responses": [
                    [None if value == -1 else int(value) for value in row]
                    for row in dataset.response_matrix
                ],
            },
            IrtLimits(min_calibration_n=200, max_iterations=100, quadrature_order=15, tolerance=2e-4),
        )
        estimates = output["items"]
        estimated_b = np.asarray([item["difficulty"] for item in estimates])
        estimated_a = np.asarray([item["discrimination"] for item in estimates])
        self.assertTrue(output["converged"], output["warnings"])
        self.assertTrue(np.all(np.isfinite(estimated_b)))
        self.assertTrue(np.all(np.isfinite(estimated_a) & (estimated_a > 0)))
        self.assertLess(float(np.sqrt(np.mean((estimated_b - dataset.item_difficulties) ** 2))), 0.65)
        self.assertGreater(float(np.corrcoef(estimated_a, dataset.item_discriminations)[0, 1]), 0.25)
        self.assertTrue(np.isfinite(output["logLikelihood"]))
        self.assertTrue(np.isfinite(output["aic"]) and np.isfinite(output["bic"]))

    def test_three_parameter_calibration_respects_bounds_and_recovers_difficulty(self):
        dataset = generate_synthetic_dataset(SimulationConfig(
            model="3pl", student_count=1_200, item_count=8, seed=622,
            ability_distribution="normal", difficulty_distribution="uniform",
            difficulty_min=-1.3, difficulty_max=1.3, guessing_maximum=0.2,
        ))
        output = calibrate_3pl(
            {
                "itemIds": [f"item-{index}" for index in range(dataset.item_count)],
                "responses": [
                    [None if value == -1 else int(value) for value in row]
                    for row in dataset.response_matrix
                ],
            },
            IrtLimits(
                min_calibration_n=200, max_iterations=100, quadrature_order=15,
                difficulty_min=-3.0, difficulty_max=3.0, guessing_max=0.25, tolerance=5e-4,
            ),
        )
        estimated_b = np.asarray([item["difficulty"] for item in output["items"]])
        estimated_a = np.asarray([item["discrimination"] for item in output["items"]])
        estimated_c = np.asarray([item["guessing"] for item in output["items"]])
        self.assertTrue(output["converged"], output["warnings"])
        self.assertTrue(np.all((estimated_a >= 0.2) & (estimated_a <= 4.0)))
        self.assertTrue(np.all((estimated_c >= 0.0) & (estimated_c <= 0.25)))
        self.assertLess(float(np.sqrt(np.mean((estimated_b - dataset.item_difficulties) ** 2))), 0.65)
        self.assertGreater(float(np.corrcoef(estimated_a, dataset.item_discriminations)[0, 1]), 0.4)
        self.assertLess(float(np.sqrt(np.mean((estimated_c - dataset.item_guessing) ** 2))), 0.12)

    def test_extreme_items_are_bounded_and_invalid_responses_are_rejected(self):
        output = calibrate_2pl(
            {"itemIds": ["all-correct", "mixed"], "responses": [[1, index % 2] for index in range(200)]},
            IrtLimits(min_calibration_n=100, max_iterations=30, quadrature_order=11),
        )
        self.assertLessEqual(output["items"][0]["difficulty"], -3.9)
        self.assertEqual(output["items"][0]["status"], "boundary_estimate")
        with self.assertRaisesRegex(ValueError, "responses_must_be_binary_or_null"):
            calibrate_2pl({"itemIds": ["i"], "responses": [[2]]}, IrtLimits(min_calibration_n=1))

    def test_calibration_cli_dispatches_2pl_with_bounded_limits(self):
        worker_path = Path(__file__).resolve().parents[1] / "calibrate.py"
        for model in ("2pl", "3pl"):
            payload = {
                "model": model,
                "itemIds": ["easy", "hard"],
                "responses": [[int(index < 100), index % 2] for index in range(200)],
                "limits": {"min_calibration_n": 100, "max_iterations": 5, "quadrature_order": 11, "optimizer_max_iterations": 30},
            }
            completed = subprocess.run(
                [sys.executable, str(worker_path)],
                input=json.dumps(payload),
                capture_output=True,
                text=True,
                check=False,
            )
            self.assertEqual(completed.returncode, 0, completed.stderr or completed.stdout)
            self.assertEqual(json.loads(completed.stdout)["model"], model)


if __name__ == "__main__":
    unittest.main()
