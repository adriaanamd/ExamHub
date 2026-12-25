import unittest
from pathlib import Path
import sys

sys.path.insert(0, str(Path(__file__).resolve().parents[1]))
from benchmark_cat import BenchmarkConfig, STRATEGIES, run_benchmark


class CatBenchmarkTests(unittest.TestCase):
    def test_all_strategies_share_seeded_population_and_meet_hard_content_limits(self):
        config = BenchmarkConfig(
            item_bank_sizes=(30,), seeds=(11, 23), students_per_seed=30,
            maximum_length=8, minimum_length=3, precision_target=0.45,
            exposure_limit=0.4, topic_count=3, minimum_per_topic=1,
            maximum_topic_fraction=0.5, quadrature_points=21,
            missing_response_rate=0.05,
        )
        result = run_benchmark(config)
        strategies = result["bankResults"][0]["strategies"]
        self.assertEqual(set(strategies), set(STRATEGIES))
        self.assertEqual(result["datasetKind"], "synthetic")
        for strategy, metrics in strategies.items():
            self.assertGreaterEqual(metrics["completion_rate"]["mean"], 0.0)
            self.assertLessEqual(metrics["completion_rate"]["mean"], 1.0)
            self.assertLessEqual(metrics["average_item_count"]["maximum"], config.maximum_length)
            self.assertGreaterEqual(metrics["average_item_count"]["minimum"], config.minimum_length)
            expected_exposure_cap = 1.0 if strategy == "fixed_form" else config.exposure_limit
            self.assertLessEqual(metrics["maximum_item_exposure_rate"]["maximum"], expected_exposure_cap)
        content = strategies["content_constrained"]
        self.assertEqual(content["topic_minimum_coverage_rate"]["mean"], 1.0)
        self.assertEqual(content["topic_maximum_quota_compliance_rate"]["mean"], 1.0)

    def test_strategy_quality_metrics_are_seed_reproducible(self):
        config = BenchmarkConfig(
            item_bank_sizes=(30,), seeds=(19,), students_per_seed=20,
            maximum_length=8, minimum_length=3, precision_target=0.5,
            exposure_limit=0.5, topic_count=3, minimum_per_topic=1,
            maximum_topic_fraction=0.5, quadrature_points=21,
        )
        left = run_benchmark(config)["bankResults"][0]["strategies"]
        right = run_benchmark(config)["bankResults"][0]["strategies"]
        for strategy in STRATEGIES:
            for metric in ("bias", "rmse", "mae", "average_item_count", "precision_rate", "topic_minimum_coverage_rate"):
                self.assertEqual(left[strategy][metric]["mean"], right[strategy][metric]["mean"])

    def test_rejects_banks_that_cannot_deliver_the_configured_fixed_form(self):
        with self.assertRaisesRegex(ValueError, "item_bank_too_small_for_examination"):
            run_benchmark(BenchmarkConfig(item_bank_sizes=(5,), students_per_seed=20))
        with self.assertRaisesRegex(ValueError, "benchmark_response_matrix_exceeds_limit"):
            run_benchmark(BenchmarkConfig(item_bank_sizes=(5_000,), students_per_seed=3_000))


if __name__ == "__main__":
    unittest.main()
