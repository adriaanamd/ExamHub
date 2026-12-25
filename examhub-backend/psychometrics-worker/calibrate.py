"""Bounded Rasch marginal maximum-likelihood EM worker."""

from __future__ import annotations

import json
import sys
from dataclasses import dataclass
from typing import Any

import numpy as np
from numpy.typing import NDArray
from scipy.optimize import brentq
from scipy.special import expit, logsumexp
from diagnostics import residual_diagnostics


@dataclass(frozen=True)
class Limits:
    max_students: int = 100_000
    max_items: int = 5_000
    max_response_cells: int = 5_000_000
    max_iterations: int = 500
    min_calibration_n: int = 200
    quadrature_order: int = 21
    difficulty_min: float = -4.0
    difficulty_max: float = 4.0
    tolerance: float = 1e-5


def calibrate_rasch(payload: dict[str, Any], limits: Limits = Limits()) -> dict[str, Any]:
    """Fit Rasch difficulties with a fixed N(0,1) latent scale.

    Input ``responses`` is an N x J matrix with 1, 0, and None; None means
    unobserved and is omitted from each conditional likelihood. The prior is
    fixed to N(0, 1), which identifies location and variance. All-correct or
    all-incorrect items are retained at configured difficulty bounds and
    explicitly flagged as boundary estimates.
    """
    item_ids = payload.get("itemIds")
    responses = payload.get("responses")
    if not isinstance(item_ids, list) or not item_ids or len(item_ids) > limits.max_items:
        raise ValueError("invalid_item_ids")
    if not isinstance(responses, list) or not responses or len(responses) > limits.max_students:
        raise ValueError("invalid_response_rows")
    if (limits.max_students < 1 or limits.max_items < 1 or limits.max_iterations < 1
            or limits.min_calibration_n < 1 or limits.max_response_cells < 1):
        raise ValueError("calibration_resource_limits_out_of_bounds")
    if len(responses) * len(item_ids) > limits.max_response_cells:
        raise ValueError("response_matrix_exceeds_limit")
    if not all(isinstance(item_id, str) and item_id for item_id in item_ids):
        raise ValueError("invalid_item_ids")
    if len(set(item_ids)) != len(item_ids):
        raise ValueError("duplicate_item_ids")
    if limits.quadrature_order < 5 or limits.quadrature_order > 81:
        raise ValueError("quadrature_order_out_of_bounds")
    if not (np.isfinite(limits.difficulty_min) and np.isfinite(limits.difficulty_max)
            and limits.difficulty_min < limits.difficulty_max
            and np.isfinite(limits.tolerance) and limits.tolerance > 0):
        raise ValueError("invalid_calibration_bounds")

    matrix = np.asarray(responses, dtype=object)
    if matrix.ndim != 2 or matrix.shape != (len(responses), len(item_ids)):
        raise ValueError("response_matrix_shape_mismatch")
    observed = np.zeros(matrix.shape, dtype=bool)
    numeric = np.zeros(matrix.shape, dtype=np.float64)
    for row in range(matrix.shape[0]):
        for col in range(matrix.shape[1]):
            value = matrix[row, col]
            if value is None:
                continue
            if isinstance(value, bool) or value not in (0, 1):
                raise ValueError("responses_must_be_binary_or_null")
            observed[row, col] = True
            numeric[row, col] = float(value)
    valid_rows = observed.any(axis=1)
    matrix = numeric[valid_rows]
    observed = observed[valid_rows]
    sample_size = int(matrix.shape[0])
    if sample_size < limits.min_calibration_n:
        raise ValueError("insufficient_calibration_sample")

    nodes, weights = np.polynomial.hermite.hermgauss(limits.quadrature_order)
    theta = np.sqrt(2.0) * nodes
    prior_weights = weights / np.sqrt(np.pi)
    item_count = len(item_ids)
    proportions = np.divide(
        (matrix * observed).sum(axis=0), observed.sum(axis=0),
        out=np.full(item_count, 0.5), where=observed.sum(axis=0) > 0,
    )
    clipped = np.clip(proportions, 1e-6, 1.0 - 1e-6)
    difficulties = np.clip(-np.log(clipped / (1.0 - clipped)), limits.difficulty_min, limits.difficulty_max)

    converged = False
    delta = float("inf")
    iteration = 0
    for iteration in range(1, limits.max_iterations + 1):
        predictors = theta[:, None] - difficulties[None, :]
        probabilities = expit(predictors)
        log_p = np.log(np.clip(probabilities, 1e-300, 1.0))
        log_q = np.log(np.clip(1.0 - probabilities, 1e-300, 1.0))
        conditional = np.log(prior_weights)[None, :] + (
            observed[:, :, None] * (matrix[:, :, None] * log_p.T[None, :, :]
            + (1.0 - matrix[:, :, None]) * log_q.T[None, :, :])
        ).sum(axis=1)
        posterior = np.exp(conditional - logsumexp(conditional, axis=1, keepdims=True))

        next_difficulties = difficulties.copy()
        for item in range(item_count):
            respondents = observed[:, item]
            if not respondents.any():
                continue
            item_posterior = posterior[respondents]
            item_responses = matrix[respondents, item]

            def expected_score(difficulty: float) -> float:
                p = expit(theta - difficulty)
                expected_correct = float(np.sum(item_posterior * item_responses[:, None]))
                return expected_correct - float(np.sum(item_posterior * p[None, :]))

            at_min = expected_score(limits.difficulty_min)
            at_max = expected_score(limits.difficulty_max)
            if at_min > 0.0:
                next_difficulties[item] = limits.difficulty_min
            elif at_max < 0.0:
                next_difficulties[item] = limits.difficulty_max
            else:
                next_difficulties[item] = brentq(
                    expected_score, limits.difficulty_min, limits.difficulty_max,
                    xtol=limits.tolerance * 0.1, maxiter=100,
                )
        delta = float(np.max(np.abs(next_difficulties - difficulties)))
        difficulties = next_difficulties
        if delta <= limits.tolerance:
            converged = True
            break

    flags = []
    final_probabilities = expit(theta[:, None] - difficulties[None, :])
    final_log_p = np.log(np.clip(final_probabilities, 1e-300, 1.0))
    final_log_q = np.log(np.clip(1.0 - final_probabilities, 1e-300, 1.0))
    final_conditional = np.log(prior_weights)[None, :] + (
        observed[:, :, None] * (matrix[:, :, None] * final_log_p.T[None, :, :]
        + (1.0 - matrix[:, :, None]) * final_log_q.T[None, :, :])
    ).sum(axis=1)
    final_posterior = np.exp(final_conditional - logsumexp(final_conditional, axis=1, keepdims=True))
    for item_index, (item, difficulty) in enumerate(zip(item_ids, difficulties, strict=True)):
        item_observed = observed[:, item_index]
        item_values = matrix[item_observed, item_index]
        boundary = bool(np.all(item_values == 1) or np.all(item_values == 0)
                        or abs(difficulty - limits.difficulty_min) < 1e-8
                        or abs(difficulty - limits.difficulty_max) < 1e-8)
        item_probability = expit(theta - difficulty)
        observed_information = 0.0
        for person_index in np.flatnonzero(item_observed):
            posterior_row = final_posterior[person_index]
            score = item_probability - matrix[person_index, item_index]
            posterior_score_mean = float(posterior_row @ score)
            conditional_information = float(posterior_row @ (item_probability * (1.0 - item_probability)))
            missing_information = float(posterior_row @ ((score - posterior_score_mean) ** 2))
            observed_information += conditional_information - missing_information
        standard_error = (1.0 / np.sqrt(observed_information)
                          if observed_information > 1e-10 and not boundary else None)
        flags.append({"itemId": item, "difficulty": float(difficulty), "discrimination": 1.0,
                      "guessing": 0.0, "validResponseCount": int(item_observed.sum()),
                      "difficultyStandardError": float(standard_error) if standard_error is not None else None,
                      "status": "boundary_estimate" if boundary else "provisional"})

    diagnostics = residual_diagnostics(
        item_ids, matrix, observed, final_posterior, theta, np.ones(item_count),
        difficulties, np.zeros(item_count), "rasch",
    )
    for item in flags:
        item["fitStatistics"] = diagnostics["itemFit"][item["itemId"]]
    log_likelihood = float(logsumexp(final_conditional, axis=1).sum())
    parameter_count = int(np.count_nonzero(observed.sum(axis=0)))
    observed_response_count = int(observed.sum())
    aic = 2 * parameter_count - 2 * log_likelihood
    bic = parameter_count * np.log(max(sample_size, 1)) - 2 * log_likelihood

    return {
        "model": "rasch", "scale": {"prior": "normal", "mean": 0.0, "standardDeviation": 1.0},
        "sampleSize": sample_size, "iterations": iteration, "converged": converged,
        "convergenceDelta": delta, "items": flags,
        "estimationMethod": "marginal maximum likelihood with expectation-maximization difficulty updates",
        "logLikelihood": log_likelihood, "aic": float(aic), "bic": float(bic),
        "parameterCount": parameter_count, "observedResponseCount": observed_response_count,
        "uncertaintyMethod": "Observed information with latent ability integrated over Gaussian quadrature; boundary values omit standard errors.",
        "residualDiagnostics": {key: value for key, value in diagnostics.items() if key != "itemFit"},
        "warnings": [] if converged else ["maximum_iterations_reached"],
    }


def main() -> int:
    try:
        payload = json.load(sys.stdin)
        if not isinstance(payload, dict):
            raise ValueError("invalid_calibration_payload")
        config = payload.get("limits", {})
        if not isinstance(config, dict):
            raise ValueError("invalid_calibration_limits")
        model = payload.get("model", "rasch")
        if not isinstance(model, str):
            raise ValueError("invalid_calibration_model")
        model = model.lower()
        if model == "rasch":
            allowed = Limits.__dataclass_fields__
            limits = Limits(**{key: config[key] for key in allowed if key in config})
            output = calibrate_rasch(payload, limits)
        elif model in {"2pl", "3pl"}:
            from calibrate_irt import IrtLimits, calibrate_2pl, calibrate_3pl

            allowed = IrtLimits.__dataclass_fields__
            limits = IrtLimits(**{key: config[key] for key in allowed if key in config})
            output = calibrate_2pl(payload, limits) if model == "2pl" else calibrate_3pl(payload, limits)
        else:
            raise ValueError("unsupported_calibration_model")
        json.dump(output, sys.stdout, separators=(",", ":"), allow_nan=False)
        return 0
    except (ValueError, TypeError, KeyError, OverflowError) as error:
        json.dump({"error": str(error)}, sys.stdout, separators=(",", ":"))
        return 2


if __name__ == "__main__":
    raise SystemExit(main())
