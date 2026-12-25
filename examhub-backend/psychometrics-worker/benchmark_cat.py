"""Reproducible synthetic comparison of fixed-form and adaptive item selection."""

from __future__ import annotations

import json
import sys
from dataclasses import dataclass
from math import ceil, floor, sqrt
from time import perf_counter_ns
from typing import Any

import numpy as np
import scipy
from numpy.typing import NDArray
from scipy.special import expit, logsumexp

from simulate import SimulationConfig, generate_synthetic_dataset


STRATEGIES = ("fixed_form", "random", "maximum_information", "randomesque", "posterior_weighted", "content_constrained")


@dataclass(frozen=True)
class BenchmarkConfig:
    item_bank_sizes: tuple[int, ...] = (100, 500, 1_000, 5_000)
    seeds: tuple[int, ...] = (17, 29, 43)
    students_per_seed: int = 200
    maximum_length: int = 30
    minimum_length: int = 10
    precision_target: float = 0.35
    exposure_limit: float = 0.2
    randomesque_k: int = 5
    topic_count: int = 5
    minimum_per_topic: int = 2
    maximum_topic_fraction: float = 0.4
    quadrature_points: int = 41
    missing_response_rate: float = 0.02


def _validate(config: BenchmarkConfig) -> None:
    if not config.item_bank_sizes or any(size < 1 or size > 5_000 for size in config.item_bank_sizes):
        raise ValueError("item_bank_sizes_out_of_bounds")
    if any(size < config.maximum_length for size in config.item_bank_sizes):
        raise ValueError("item_bank_too_small_for_examination")
    if any(size < config.topic_count * config.minimum_per_topic for size in config.item_bank_sizes):
        raise ValueError("item_bank_too_small_for_topic_requirements")
    if not config.seeds or any(not isinstance(seed, int) or isinstance(seed, bool) or seed < 0 for seed in config.seeds):
        raise ValueError("seeds_must_be_nonnegative_integers")
    if not 10 <= config.students_per_seed <= 5_000:
        raise ValueError("students_per_seed_out_of_bounds")
    if config.students_per_seed * max(config.item_bank_sizes) > 10_000_000:
        raise ValueError("benchmark_response_matrix_exceeds_limit")
    if not 2 <= config.minimum_length <= config.maximum_length <= 100:
        raise ValueError("examination_length_out_of_bounds")
    if not 0.0 < config.precision_target < 2.0:
        raise ValueError("precision_target_out_of_bounds")
    if not 0.0 < config.exposure_limit <= 1.0:
        raise ValueError("exposure_limit_out_of_bounds")
    if not 1 <= config.randomesque_k <= 100 or not 2 <= config.topic_count <= 20:
        raise ValueError("selection_or_topic_count_out_of_bounds")
    if config.minimum_per_topic < 1 or config.maximum_topic_fraction <= 0 or config.maximum_topic_fraction > 1:
        raise ValueError("topic_quota_out_of_bounds")
    maximum_topic_items = floor(config.maximum_length * config.maximum_topic_fraction)
    if maximum_topic_items < config.minimum_per_topic:
        raise ValueError("topic_minimum_exceeds_maximum_quota")
    if not 0.0 <= config.missing_response_rate <= 1.0:
        raise ValueError("missing_response_rate_out_of_bounds")
    if config.quadrature_points < 11 or config.quadrature_points > 101:
        raise ValueError("quadrature_points_out_of_bounds")


def _probability(theta: float | NDArray[np.float64], a: NDArray[np.float64], b: NDArray[np.float64], c: NDArray[np.float64]) -> NDArray[np.float64]:
    ability = np.asarray(theta, dtype=np.float64)
    logistic = expit(a * (ability - b))
    return c + (1.0 - c) * logistic


def _item_information(theta: float, a: NDArray[np.float64], b: NDArray[np.float64], c: NDArray[np.float64]) -> NDArray[np.float64]:
    logistic = expit(a * (theta - b))
    probability = c + (1.0 - c) * logistic
    derivative = (1.0 - c) * a * logistic * (1.0 - logistic)
    denominator = np.maximum(probability * (1.0 - probability), 1e-14)
    return derivative * derivative / denominator


def _posterior_state(log_posterior: NDArray[np.float64], grid: NDArray[np.float64]) -> tuple[NDArray[np.float64], float, float, float, float]:
    log_posterior = log_posterior - logsumexp(log_posterior)
    posterior = np.exp(log_posterior)
    mean = float(posterior @ grid)
    variance = float(posterior @ ((grid - mean) ** 2))
    cdf = np.cumsum(posterior)
    lower = float(grid[min(int(np.searchsorted(cdf, 0.025, side="left")), grid.size - 1)])
    upper = float(grid[min(int(np.searchsorted(cdf, 0.975, side="left")), grid.size - 1)])
    return posterior, mean, sqrt(max(variance, 0.0)), lower, upper


def _feasible_content_candidates(
    eligible: NDArray[np.int64],
    topic_index: NDArray[np.int64],
    topic_counts: NDArray[np.int64],
    remaining_slots: int,
    minimum_per_topic: int,
    maximum_per_topic: int,
    topic_count: int,
) -> NDArray[np.int64]:
    available_per_topic = np.bincount(topic_index[eligible], minlength=topic_count)
    accepted: list[NDArray[np.int64]] = []
    for selected_topic in range(topic_count):
        if available_per_topic[selected_topic] == 0 or topic_counts[selected_topic] >= maximum_per_topic:
            continue
        after_counts = topic_counts.copy()
        after_counts[selected_topic] += 1
        after_available = available_per_topic.copy()
        after_available[selected_topic] -= 1
        needed = np.maximum(0, minimum_per_topic - after_counts)
        if int(needed.sum()) > remaining_slots or np.any(needed > after_available):
            continue
        accepted.append(eligible[topic_index[eligible] == selected_topic])
    if not accepted:
        return np.empty(0, dtype=np.int64)
    return np.concatenate(accepted)


def _select_item(
    strategy: str,
    eligible: NDArray[np.int64],
    current_ability: float,
    posterior: NDArray[np.float64],
    information_grid: NDArray[np.float64],
    difficulties: NDArray[np.float64],
    discriminations: NDArray[np.float64],
    guessing: NDArray[np.float64],
    rng: np.random.Generator,
    randomesque_k: int,
    topic_index: NDArray[np.int64],
    topic_counts: NDArray[np.int64],
    remaining_slots: int,
    minimum_per_topic: int,
    maximum_per_topic: int,
) -> int | None:
    candidates = eligible
    if strategy == "content_constrained":
        candidates = _feasible_content_candidates(
            eligible, topic_index, topic_counts, remaining_slots,
            minimum_per_topic, maximum_per_topic, len(topic_counts),
        )
    if candidates.size == 0:
        return None
    if strategy == "random":
        return int(rng.choice(candidates))
    if strategy == "posterior_weighted":
        scores = posterior @ information_grid[:, candidates]
    else:
        scores = _item_information(current_ability, discriminations[candidates], difficulties[candidates], guessing[candidates])
    # Candidate order follows item ID order. lexsort makes score ties deterministic.
    ranked_order = np.lexsort((candidates, -scores))
    if strategy == "randomesque":
        top = candidates[ranked_order[:min(randomesque_k, candidates.size)]]
        return int(rng.choice(top))
    return int(candidates[ranked_order[0]])


def _run_one_strategy(
    strategy: str,
    dataset: Any,
    config: BenchmarkConfig,
    seed: int,
    information_grid: NDArray[np.float64],
    log_correct: NDArray[np.float64],
    log_incorrect: NDArray[np.float64],
    ability_grid: NDArray[np.float64],
    topic_index: NDArray[np.int64],
    fixed_form: NDArray[np.int64],
) -> dict[str, Any]:
    rng = np.random.default_rng(seed + 1_000_003 * (STRATEGIES.index(strategy) + 1))
    student_count = dataset.student_count
    item_count = dataset.item_count
    maximum_exposure = max(1, ceil(config.exposure_limit * student_count))
    maximum_per_topic = floor(config.maximum_length * config.maximum_topic_fraction)
    item_exposures = np.zeros(item_count, dtype=np.int64)
    true_abilities: list[float] = []
    estimated_abilities: list[float] = []
    interval_coverage: list[bool] = []
    posterior_ses: list[float] = []
    item_counts: list[int] = []
    precision_flags: list[bool] = []
    topic_min_flags: list[bool] = []
    topic_max_flags: list[bool] = []
    completed_flags: list[bool] = []
    selection_durations_ns: list[int] = []
    estimator_durations_ns: list[int] = []
    stopping_reasons: dict[str, int] = {}

    log_prior = -0.5 * ability_grid * ability_grid
    log_prior -= logsumexp(log_prior)
    for student_index in range(student_count):
        log_posterior = log_prior.copy()
        posterior, estimate, posterior_se, lower, upper = _posterior_state(log_posterior, ability_grid)
        administered: list[int] = []
        topic_counts = np.zeros(config.topic_count, dtype=np.int64)
        reason = "maximum_length"
        for _ in range(config.maximum_length):
            if strategy == "fixed_form":
                selected = int(fixed_form[len(administered)])
            else:
                eligible = np.flatnonzero(item_exposures < maximum_exposure)
                if administered:
                    used = np.zeros(item_count, dtype=bool)
                    used[np.asarray(administered, dtype=np.int64)] = True
                    eligible = eligible[~used[eligible]]
                started = perf_counter_ns()
                selected = _select_item(
                    strategy, eligible, estimate, posterior, information_grid,
                    dataset.item_difficulties, dataset.item_discriminations, dataset.item_guessing,
                    rng, config.randomesque_k, topic_index, topic_counts,
                    config.maximum_length - len(administered) - 1,
                    config.minimum_per_topic, maximum_per_topic,
                )
                selection_durations_ns.append(perf_counter_ns() - started)
                if selected is None:
                    reason = "content_infeasible" if strategy == "content_constrained" else "item_bank_exhausted"
                    break
            administered.append(selected)
            item_exposures[selected] += 1
            topic_counts[topic_index[selected]] += 1

            response = int(dataset.response_matrix[student_index, selected])
            started = perf_counter_ns()
            if response == 1:
                log_posterior += log_correct[:, selected]
            elif response == 0:
                log_posterior += log_incorrect[:, selected]
            posterior, estimate, posterior_se, lower, upper = _posterior_state(log_posterior, ability_grid)
            estimator_durations_ns.append(perf_counter_ns() - started)

            content_ready = strategy != "content_constrained" or (
                np.all(topic_counts >= config.minimum_per_topic) and np.all(topic_counts <= maximum_per_topic)
            )
            if len(administered) >= config.minimum_length and posterior_se <= config.precision_target and content_ready:
                reason = "precision"
                break
        stopping_reasons[reason] = stopping_reasons.get(reason, 0) + 1
        true_abilities.append(float(dataset.student_abilities[student_index]))
        estimated_abilities.append(estimate)
        posterior_ses.append(posterior_se)
        interval_coverage.append(lower <= float(dataset.student_abilities[student_index]) <= upper)
        item_counts.append(len(administered))
        precision_flags.append(posterior_se <= config.precision_target)
        topic_min_flags.append(bool(np.all(topic_counts >= config.minimum_per_topic)))
        topic_max_flags.append(bool(np.all(topic_counts <= maximum_per_topic)))
        completed_flags.append(reason in {"precision", "maximum_length"})

    errors = np.asarray(estimated_abilities) - np.asarray(true_abilities)
    maximum_exposure_rate = float(item_exposures.max(initial=0) / student_count)
    return {
        "bias": float(errors.mean()),
        "rmse": float(np.sqrt(np.mean(errors * errors))),
        "mae": float(np.mean(np.abs(errors))),
        "ability_interval_coverage_95": float(np.mean(interval_coverage)),
        "average_item_count": float(np.mean(item_counts)),
        "average_posterior_standard_error": float(np.mean(posterior_ses)),
        "precision_rate": float(np.mean(precision_flags)),
        "topic_minimum_coverage_rate": float(np.mean(topic_min_flags)),
        "topic_maximum_quota_compliance_rate": float(np.mean(topic_max_flags)),
        "maximum_item_exposure_rate": maximum_exposure_rate,
        "completion_rate": float(np.mean(completed_flags)),
        "mean_selection_latency_ms": float(np.mean(selection_durations_ns) / 1_000_000) if selection_durations_ns else 0.0,
        "mean_ability_update_latency_ms": float(np.mean(estimator_durations_ns) / 1_000_000) if estimator_durations_ns else 0.0,
        "stopping_reasons": stopping_reasons,
        "maximum_exposure_count": int(item_exposures.max(initial=0)),
        "exposure_limit_count": maximum_exposure,
    }


def _summarize_repetitions(repetitions: list[dict[str, Any]]) -> dict[str, Any]:
    summary: dict[str, Any] = {}
    for metric in repetitions[0]:
        values = [rep[metric] for rep in repetitions]
        if isinstance(values[0], (int, float)):
            array = np.asarray(values, dtype=np.float64)
            summary[metric] = {
                "mean": float(array.mean()),
                "standardDeviationAcrossSeeds": float(array.std(ddof=0)),
                "minimum": float(array.min()),
                "maximum": float(array.max()),
            }
        elif metric == "stopping_reasons":
            totals: dict[str, int] = {}
            for reasons in values:
                for reason, count in reasons.items():
                    totals[reason] = totals.get(reason, 0) + int(count)
            summary[metric] = totals
        else:
            summary[metric] = values[0]
    return summary


def run_benchmark(config: BenchmarkConfig = BenchmarkConfig()) -> dict[str, Any]:
    _validate(config)
    topic_names = tuple(f"topic-{index + 1}" for index in range(config.topic_count))
    ability_grid = np.linspace(-4.0, 4.0, config.quadrature_points, dtype=np.float64)
    bank_results: list[dict[str, Any]] = []
    calibration_results: list[dict[str, Any]] = []

    for item_count in config.item_bank_sizes:
        repetitions: dict[str, list[dict[str, Any]]] = {strategy: [] for strategy in STRATEGIES}
        generation_durations: list[float] = []
        for seed in config.seeds:
            started = perf_counter_ns()
            dataset = generate_synthetic_dataset(SimulationConfig(
                model="rasch", student_count=config.students_per_seed, item_count=item_count,
                seed=seed, ability_distribution="normal", ability_mean=0.0, ability_standard_deviation=1.0,
                difficulty_distribution="uniform", difficulty_min=-2.5, difficulty_max=2.5,
                missing_response_rate=config.missing_response_rate, topics=topic_names,
                max_response_cells=10_000_000,
            ))
            generation_durations.append((perf_counter_ns() - started) / 1_000_000)
            probability_grid = _probability(
                ability_grid[:, None], dataset.item_discriminations[None, :],
                dataset.item_difficulties[None, :], dataset.item_guessing[None, :],
            )
            information_grid = probability_grid * (1.0 - probability_grid)
            log_correct = np.log(np.clip(probability_grid, 1e-14, 1.0))
            log_incorrect = np.log(np.clip(1.0 - probability_grid, 1e-14, 1.0))
            topic_index = np.arange(item_count, dtype=np.int64) % config.topic_count
            fixed_rng = np.random.default_rng(seed + 73_931)
            fixed_form = np.sort(fixed_rng.choice(item_count, config.maximum_length, replace=False))
            for strategy in STRATEGIES:
                repetitions[strategy].append(_run_one_strategy(
                    strategy, dataset, config, seed, information_grid, log_correct,
                    log_incorrect, ability_grid, topic_index, fixed_form,
                ))

            if item_count == 100 and config.students_per_seed >= 200:
                from calibrate import Limits, calibrate_rasch

                calibration_started = perf_counter_ns()
                calibration = calibrate_rasch(
                    {
                        "itemIds": [f"synthetic-item-{index + 1:06d}" for index in range(item_count)],
                        "responses": [
                            [None if value == -1 else int(value) for value in row]
                            for row in dataset.response_matrix
                        ],
                    },
                    Limits(min_calibration_n=200, max_iterations=200, quadrature_order=15),
                )
                calibration_ms = (perf_counter_ns() - calibration_started) / 1_000_000
                estimates = calibration["items"]
                differences = np.asarray([item["difficulty"] for item in estimates]) - dataset.item_difficulties
                eligible_intervals = [
                    abs(differences[index]) <= 1.96 * float(item["difficultyStandardError"])
                    for index, item in enumerate(estimates)
                    if item["difficultyStandardError"] is not None
                ]
                calibration_results.append({
                    "seed": seed,
                    "itemCount": item_count,
                    "sampleSize": config.students_per_seed,
                    "converged": bool(calibration["converged"]),
                    "iterations": int(calibration["iterations"]),
                    "runtimeMs": calibration_ms,
                    "difficultyBias": float(differences.mean()),
                    "difficultyRmse": float(np.sqrt(np.mean(differences * differences))),
                    "difficultyIntervalCoverage95": float(np.mean(eligible_intervals)) if eligible_intervals else None,
                    "intervalItemCount": len(eligible_intervals),
                    "boundaryItemCount": sum(item["status"] == "boundary_estimate" for item in estimates),
                })

        bank_results.append({
            "itemCount": item_count,
            "studentsPerSeed": config.students_per_seed,
            "repetitions": len(config.seeds),
            "generationRuntimeMs": {
                "mean": float(np.mean(generation_durations)),
                "standardDeviationAcrossSeeds": float(np.std(generation_durations, ddof=0)),
            },
            "strategies": {
                strategy: _summarize_repetitions(values)
                for strategy, values in repetitions.items()
            },
        })

    return {
        "schemaVersion": 1,
        "datasetKind": "synthetic",
        "model": "rasch",
        "config": {
            "itemBankSizes": list(config.item_bank_sizes),
            "seeds": list(config.seeds),
            "studentsPerSeed": config.students_per_seed,
            "maximumLength": config.maximum_length,
            "minimumLength": config.minimum_length,
            "precisionTarget": config.precision_target,
            "exposureLimit": config.exposure_limit,
            "topicCount": config.topic_count,
            "minimumPerTopic": config.minimum_per_topic,
            "maximumTopicFraction": config.maximum_topic_fraction,
            "missingResponseRate": config.missing_response_rate,
        },
        "environment": {"numpy": np.__version__, "scipy": scipy.__version__},
        "bankResults": bank_results,
        "calibrationRecovery": calibration_results,
        "calibrationRecoveryScope": "Rasch MML-EM is run only for the 100-item bank when each repetition has at least 200 students; larger-bank calibration runtime is not measured by this CAT benchmark.",
    }


def _config_from_payload(raw: dict[str, Any]) -> BenchmarkConfig:
    mapping = {
        "itemBankSizes": "item_bank_sizes", "seeds": "seeds", "studentsPerSeed": "students_per_seed",
        "maximumLength": "maximum_length", "minimumLength": "minimum_length",
        "precisionTarget": "precision_target", "exposureLimit": "exposure_limit",
        "randomesqueK": "randomesque_k", "topicCount": "topic_count",
        "minimumPerTopic": "minimum_per_topic", "maximumTopicFraction": "maximum_topic_fraction",
        "quadraturePoints": "quadrature_points", "missingResponseRate": "missing_response_rate",
    }
    values: dict[str, Any] = {}
    for external_name, internal_name in mapping.items():
        if external_name in raw:
            value = raw[external_name]
            if external_name in {"itemBankSizes", "seeds"} and isinstance(value, list):
                value = tuple(value)
            values[internal_name] = value
    return BenchmarkConfig(**values)


def main() -> int:
    try:
        payload = json.load(sys.stdin)
        if not isinstance(payload, dict) or not isinstance(payload.get("config", {}), dict):
            raise ValueError("invalid_benchmark_payload")
        output = run_benchmark(_config_from_payload(payload.get("config", {})))
        json.dump(output, sys.stdout, separators=(",", ":"), allow_nan=False)
        return 0
    except (ValueError, TypeError, KeyError, OverflowError) as error:
        json.dump({"error": str(error)}, sys.stdout, separators=(",", ":"), allow_nan=False)
        return 2


if __name__ == "__main__":
    raise SystemExit(main())
