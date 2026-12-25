"""Seeded, synthetic IRT response generation with no database integration."""

from __future__ import annotations

import json
import sys
from dataclasses import dataclass
from typing import Any

import numpy as np
from numpy.typing import NDArray
from scipy.special import expit


@dataclass(frozen=True)
class SimulationConfig:
    model: str = "rasch"
    student_count: int = 1_000
    item_count: int = 100
    seed: int = 42
    ability_distribution: str = "normal"
    ability_mean: float = 0.0
    ability_standard_deviation: float = 1.0
    difficulty_distribution: str = "uniform"
    difficulty_min: float = -2.5
    difficulty_max: float = 2.5
    difficulty_mean: float = 0.0
    difficulty_standard_deviation: float = 1.0
    discrimination_log_mean: float = 0.0
    discrimination_log_standard_deviation: float = 0.25
    guessing_maximum: float = 0.25
    missing_response_rate: float = 0.0
    topics: tuple[str, ...] = ("general",)
    max_response_cells: int = 5_000_000


@dataclass(frozen=True)
class SyntheticResponseDataset:
    config: SimulationConfig
    student_abilities: NDArray[np.float64]
    item_difficulties: NDArray[np.float64]
    item_discriminations: NDArray[np.float64]
    item_guessing: NDArray[np.float64]
    item_topics: tuple[str, ...]
    response_matrix: NDArray[np.int8]

    @property
    def student_count(self) -> int:
        return int(self.student_abilities.shape[0])

    @property
    def item_count(self) -> int:
        return int(self.item_difficulties.shape[0])

    def to_payload(self) -> dict[str, Any]:
        """Create a JSON-safe worker fixture, mapping -1 to unobserved null."""
        responses = self.response_matrix.astype(object)
        responses[responses == -1] = None
        return {
            "datasetKind": "synthetic",
            "model": self.config.model,
            "seed": self.config.seed,
            "config": {
                "studentCount": self.config.student_count,
                "itemCount": self.config.item_count,
                "abilityDistribution": self.config.ability_distribution,
                "difficultyDistribution": self.config.difficulty_distribution,
                "missingResponseRate": self.config.missing_response_rate,
            },
            "students": [
                {"id": f"synthetic-student-{index + 1:06d}", "ability": float(ability)}
                for index, ability in enumerate(self.student_abilities)
            ],
            "items": [
                {
                    "id": f"synthetic-item-{index + 1:06d}",
                    "topic": self.item_topics[index],
                    "difficulty": float(self.item_difficulties[index]),
                    "discrimination": float(self.item_discriminations[index]),
                    "guessing": float(self.item_guessing[index]),
                }
                for index in range(self.item_count)
            ],
            "responses": responses.tolist(),
        }


def _validate(config: SimulationConfig) -> None:
    if config.model not in {"rasch", "2pl", "3pl"}:
        raise ValueError("invalid_irt_model")
    if config.ability_distribution not in {"normal", "uniform"}:
        raise ValueError("invalid_ability_distribution")
    if config.difficulty_distribution not in {"uniform", "normal"}:
        raise ValueError("invalid_difficulty_distribution")
    if (isinstance(config.student_count, bool) or not isinstance(config.student_count, int)
            or config.student_count < 1 or config.student_count > 100_000):
        raise ValueError("student_count_out_of_bounds")
    if (isinstance(config.item_count, bool) or not isinstance(config.item_count, int)
            or config.item_count < 1 or config.item_count > 5_000):
        raise ValueError("item_count_out_of_bounds")
    if (isinstance(config.max_response_cells, bool) or not isinstance(config.max_response_cells, int)
            or config.max_response_cells < 1 or config.student_count * config.item_count > config.max_response_cells):
        raise ValueError("response_matrix_exceeds_limit")
    numeric_values = (
        config.ability_mean, config.ability_standard_deviation, config.difficulty_min,
        config.difficulty_max, config.difficulty_mean, config.difficulty_standard_deviation,
        config.discrimination_log_mean, config.discrimination_log_standard_deviation,
        config.guessing_maximum, config.missing_response_rate,
    )
    if not all(np.isfinite(value) for value in numeric_values):
        raise ValueError("simulation_parameters_must_be_finite")
    if config.ability_standard_deviation <= 0:
        raise ValueError("ability_standard_deviation_must_be_positive")
    if config.difficulty_min >= config.difficulty_max or config.difficulty_standard_deviation <= 0:
        raise ValueError("invalid_difficulty_bounds")
    if config.discrimination_log_standard_deviation < 0:
        raise ValueError("invalid_discrimination_distribution")
    if not 0.0 <= config.guessing_maximum <= 0.5:
        raise ValueError("guessing_maximum_out_of_bounds")
    if not 0.0 <= config.missing_response_rate <= 1.0:
        raise ValueError("missing_response_rate_out_of_bounds")
    if not isinstance(config.seed, int) or isinstance(config.seed, bool) or config.seed < 0:
        raise ValueError("seed_must_be_a_nonnegative_integer")
    if (not config.topics or len(config.topics) > 128
            or any(not isinstance(topic, str) or not topic.strip() or len(topic) > 64 for topic in config.topics)):
        raise ValueError("invalid_topic_names")


def generate_synthetic_dataset(config: SimulationConfig = SimulationConfig()) -> SyntheticResponseDataset:
    """Generate a reproducible dichotomous response matrix from a selected IRT model.

    Matrix values are 1 (correct), 0 (incorrect) and -1 (unobserved). The JSON
    payload converts -1 to null so it can be passed to offline calibration code.
    No student records or database APIs are read or written by this module.
    """
    _validate(config)
    rng = np.random.default_rng(config.seed)
    if config.ability_distribution == "normal":
        abilities = rng.normal(config.ability_mean, config.ability_standard_deviation, config.student_count)
    else:
        half_range = np.sqrt(3.0) * config.ability_standard_deviation
        abilities = rng.uniform(config.ability_mean - half_range, config.ability_mean + half_range, config.student_count)

    if config.difficulty_distribution == "uniform":
        difficulties = rng.uniform(config.difficulty_min, config.difficulty_max, config.item_count)
    else:
        difficulties = np.clip(
            rng.normal(config.difficulty_mean, config.difficulty_standard_deviation, config.item_count),
            config.difficulty_min,
            config.difficulty_max,
        )

    if config.model == "rasch":
        discriminations = np.ones(config.item_count, dtype=np.float64)
        guessing = np.zeros(config.item_count, dtype=np.float64)
    else:
        discriminations = rng.lognormal(
            config.discrimination_log_mean,
            config.discrimination_log_standard_deviation,
            config.item_count,
        )
        guessing = (
            rng.uniform(0.0, config.guessing_maximum, config.item_count)
            if config.model == "3pl"
            else np.zeros(config.item_count, dtype=np.float64)
        )

    probability = guessing[None, :] + (1.0 - guessing[None, :]) * expit(
        discriminations[None, :] * (abilities[:, None] - difficulties[None, :])
    )
    responses = rng.binomial(1, probability).astype(np.int8)
    if config.missing_response_rate > 0:
        responses[rng.random(responses.shape) < config.missing_response_rate] = -1
    topics = tuple(config.topics[item_index % len(config.topics)] for item_index in range(config.item_count))
    return SyntheticResponseDataset(
        config=config,
        student_abilities=abilities.astype(np.float64, copy=False),
        item_difficulties=difficulties.astype(np.float64, copy=False),
        item_discriminations=discriminations.astype(np.float64, copy=False),
        item_guessing=guessing.astype(np.float64, copy=False),
        item_topics=topics,
        response_matrix=responses,
    )


def _config_from_payload(raw: dict[str, Any]) -> SimulationConfig:
    """Read the camelCase configuration accepted by the worker CLI."""
    name_map = {
        "studentCount": "student_count", "itemCount": "item_count", "seed": "seed",
        "abilityDistribution": "ability_distribution", "abilityMean": "ability_mean",
        "abilityStandardDeviation": "ability_standard_deviation",
        "difficultyDistribution": "difficulty_distribution", "difficultyMin": "difficulty_min",
        "difficultyMax": "difficulty_max", "difficultyMean": "difficulty_mean",
        "difficultyStandardDeviation": "difficulty_standard_deviation",
        "discriminationLogMean": "discrimination_log_mean",
        "discriminationLogStandardDeviation": "discrimination_log_standard_deviation",
        "guessingMaximum": "guessing_maximum", "missingResponseRate": "missing_response_rate",
        "topics": "topics", "maxResponseCells": "max_response_cells",
    }
    values: dict[str, Any] = {"model": raw.get("model", "rasch")}
    for external_name, internal_name in name_map.items():
        if external_name in raw:
            value = raw[external_name]
            if internal_name == "topics" and isinstance(value, list):
                value = tuple(value)
            values[internal_name] = value
    if isinstance(values.get("model"), str):
        values["model"] = values["model"].lower()
    return SimulationConfig(**values)


def main() -> int:
    try:
        payload = json.load(sys.stdin)
        if not isinstance(payload, dict) or not isinstance(payload.get("config", {}), dict):
            raise ValueError("invalid_simulation_payload")
        config = _config_from_payload(payload.get("config", {}))
        result = generate_synthetic_dataset(config).to_payload()
        json.dump(result, sys.stdout, separators=(",", ":"), allow_nan=False)
        return 0
    except (ValueError, TypeError, KeyError, OverflowError) as error:
        json.dump({"error": str(error)}, sys.stdout, separators=(",", ":"), allow_nan=False)
        return 2


if __name__ == "__main__":
    raise SystemExit(main())
