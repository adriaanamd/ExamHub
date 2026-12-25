import sys
import unittest
from pathlib import Path

import numpy as np

sys.path.insert(0, str(Path(__file__).resolve().parents[1]))
from diagnostics import residual_diagnostics


class ResidualDiagnosticTests(unittest.TestCase):
    def test_rasch_infit_outfit_and_pair_dependence_match_independent_fixture(self):
        responses = np.asarray([[1.0, 1.0], [0.0, 0.0], [1.0, 1.0], [0.0, 0.0]])
        observed = np.ones(responses.shape, dtype=bool)
        posterior = np.tile(np.asarray([0.0, 1.0, 0.0]), (4, 1))
        result = residual_diagnostics(
            ["item-a", "item-b"], responses, observed, posterior,
            np.asarray([-1.0, 0.0, 1.0]), np.ones(2), np.zeros(2), np.zeros(2),
            "rasch", minimum_pair_n=3,
        )
        self.assertAlmostEqual(result["itemFit"]["item-a"]["infitMeanSquare"], 1.0)
        self.assertAlmostEqual(result["itemFit"]["item-a"]["outfitMeanSquare"], 1.0)
        self.assertAlmostEqual(
            result["localDependence"]["largestPairs"][0]["standardizedResidualCorrelation"], 1.0,
        )
        self.assertFalse(result["exploratoryResidualPca"]["isFormalUnidimensionalityTest"])

    def test_two_parameter_fit_reports_residuals_without_rasch_only_statistics(self):
        responses = np.asarray([[1.0], [0.0], [1.0], [0.0]])
        observed = np.ones(responses.shape, dtype=bool)
        posterior = np.tile(np.asarray([0.0, 1.0, 0.0]), (4, 1))
        result = residual_diagnostics(
            ["item-a"], responses, observed, posterior,
            np.asarray([-1.0, 0.0, 1.0]), np.asarray([1.2]), np.asarray([0.0]),
            np.asarray([0.0]), "2pl", minimum_pair_n=3,
        )
        fit = result["itemFit"]["item-a"]
        self.assertAlmostEqual(fit["standardizedResidualMean"], 0.0)
        self.assertAlmostEqual(fit["standardizedResidualRms"], 1.0)
        self.assertNotIn("infitMeanSquare", fit)
        self.assertIsNone(result["exploratoryResidualPca"]["firstToSecondEigenvalueRatio"])

    def test_pairwise_subset_is_deterministic_and_empty_items_are_explicit(self):
        responses = np.asarray([[1.0, 0.0, 1.0, 0.0], [0.0, 1.0, 0.0, 1.0]])
        observed = np.asarray([[True, True, True, False], [True, True, False, False]])
        posterior = np.tile(np.asarray([0.0, 1.0, 0.0]), (2, 1))
        args = (
            ["a", "b", "c", "missing"], responses, observed, posterior,
            np.asarray([-1.0, 0.0, 1.0]), np.ones(4), np.zeros(4), np.zeros(4), "rasch",
        )
        first = residual_diagnostics(*args, minimum_pair_n=3, maximum_pairwise_items=2)
        second = residual_diagnostics(*args, minimum_pair_n=3, maximum_pairwise_items=2)
        self.assertEqual(first, second)
        self.assertTrue(first["localDependence"]["pairwiseItemsSampled"])
        self.assertIsNone(first["itemFit"]["missing"]["standardizedResidualMean"])
        self.assertIn("local_dependence_uses_deterministic_item_subset", first["warnings"])


if __name__ == "__main__":
    unittest.main()
