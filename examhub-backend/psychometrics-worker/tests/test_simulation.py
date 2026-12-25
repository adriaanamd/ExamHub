import math
import unittest
from pathlib import Path
import sys

import numpy as np

sys.path.insert(0, str(Path(__file__).resolve().parents[1]))
from simulate import SimulationConfig, generate_synthetic_dataset


class SyntheticSimulationTests(unittest.TestCase):
    def test_seed_reproduces_students_items_and_missing_response_matrix(self):
        config = SimulationConfig(
            model="3pl", student_count=80, item_count=12, seed=731,
            missing_response_rate=0.2, topics=("algebra", "geometry", "logic"),
        )
        left = generate_synthetic_dataset(config)
        right = generate_synthetic_dataset(config)

        np.testing.assert_array_equal(left.student_abilities, right.student_abilities)
        np.testing.assert_array_equal(left.item_difficulties, right.item_difficulties)
        np.testing.assert_array_equal(left.item_discriminations, right.item_discriminations)
        np.testing.assert_array_equal(left.item_guessing, right.item_guessing)
        np.testing.assert_array_equal(left.response_matrix, right.response_matrix)
        self.assertEqual(left.to_payload(), right.to_payload())
        self.assertTrue(all(item["id"].startswith("synthetic-item-") for item in left.to_payload()["items"]))
        self.assertTrue(all(student["id"].startswith("synthetic-student-") for student in left.to_payload()["students"]))
        self.assertGreater(int(np.count_nonzero(left.response_matrix == -1)), 0)

    def test_models_have_valid_parameters_and_topics_are_balanced(self):
        for model in ("rasch", "2pl", "3pl"):
            with self.subTest(model=model):
                dataset = generate_synthetic_dataset(SimulationConfig(
                    model=model, student_count=250, item_count=11, seed=22,
                    topics=("algebra", "geometry", "logic"),
                ))
                self.assertTrue(np.all(np.isfinite(dataset.response_matrix)))
                self.assertTrue(np.all((dataset.response_matrix == 0) | (dataset.response_matrix == 1)))
                self.assertTrue(np.all(dataset.item_discriminations > 0))
                self.assertTrue(np.all((dataset.item_guessing >= 0) & (dataset.item_guessing <= 0.25)))
                if model == "rasch":
                    np.testing.assert_array_equal(dataset.item_discriminations, np.ones(11))
                    np.testing.assert_array_equal(dataset.item_guessing, np.zeros(11))
                elif model == "2pl":
                    np.testing.assert_array_equal(dataset.item_guessing, np.zeros(11))
                self.assertEqual([item["topic"] for item in dataset.to_payload()["items"]], [
                    "algebra", "geometry", "logic", "algebra", "geometry", "logic",
                    "algebra", "geometry", "logic", "algebra", "geometry",
                ])

    def test_sampled_item_scores_track_independent_model_probabilities(self):
        dataset = generate_synthetic_dataset(SimulationConfig(
            model="3pl", student_count=20_000, item_count=4, seed=912,
            missing_response_rate=0,
        ))
        for item_index in range(dataset.item_count):
            expected = []
            for ability in dataset.student_abilities:
                z = dataset.item_discriminations[item_index] * (ability - dataset.item_difficulties[item_index])
                logistic = 1.0 / (1.0 + math.exp(-float(z)))
                expected.append(dataset.item_guessing[item_index] + (1.0 - dataset.item_guessing[item_index]) * logistic)
            observed = float(np.mean(dataset.response_matrix[:, item_index]))
            self.assertLess(abs(observed - float(np.mean(expected))), 0.015)

    def test_distribution_missingness_and_resource_bounds_are_validated(self):
        uniform = generate_synthetic_dataset(SimulationConfig(
            model="2pl", student_count=200, item_count=10, seed=9,
            ability_distribution="uniform", difficulty_distribution="normal",
            missing_response_rate=1.0,
        ))
        self.assertAlmostEqual(float(np.mean(uniform.student_abilities)), 0.0, delta=0.18)
        self.assertTrue(np.all(uniform.response_matrix == -1))
        with self.assertRaisesRegex(ValueError, "response_matrix_exceeds_limit"):
            generate_synthetic_dataset(SimulationConfig(student_count=100, item_count=100, max_response_cells=1000))
        with self.assertRaisesRegex(ValueError, "invalid_ability_distribution"):
            generate_synthetic_dataset(SimulationConfig(ability_distribution="empirical"))
        with self.assertRaisesRegex(ValueError, "missing_response_rate_out_of_bounds"):
            generate_synthetic_dataset(SimulationConfig(missing_response_rate=1.1))


if __name__ == "__main__":
    unittest.main()
