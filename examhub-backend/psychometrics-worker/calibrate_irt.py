"""Fixed-scale 2PL and 3PL marginal maximum-likelihood EM calibration."""

from __future__ import annotations

from dataclasses import dataclass
from typing import Any

import numpy as np
from numpy.typing import NDArray
from scipy.optimize import minimize
from scipy.special import expit, logsumexp
from diagnostics import residual_diagnostics


@dataclass(frozen=True)
class IrtLimits:
    max_students: int = 100_000
    max_items: int = 5_000
    max_response_cells: int = 5_000_000
    max_iterations: int = 500
    min_calibration_n: int = 200
    quadrature_order: int = 21
    difficulty_min: float = -4.0
    difficulty_max: float = 4.0
    discrimination_min: float = 0.2
    discrimination_max: float = 4.0
    guessing_max: float = 0.35
    discrimination_log_prior_sd: float = 1.5
    tolerance: float = 1e-5
    optimizer_max_iterations: int = 150


def _prepare(payload: dict[str, Any], limits: IrtLimits) -> tuple[list[str], NDArray[np.float64], NDArray[np.bool_]]:
    item_ids = payload.get("itemIds")
    responses = payload.get("responses")
    if not isinstance(item_ids, list) or not item_ids or len(item_ids) > limits.max_items:
        raise ValueError("invalid_item_ids")
    if not isinstance(responses, list) or not responses or len(responses) > limits.max_students:
        raise ValueError("invalid_response_rows")
    if not all(isinstance(item_id, str) and item_id for item_id in item_ids) or len(set(item_ids)) != len(item_ids):
        raise ValueError("invalid_item_ids")
    if len(responses) * len(item_ids) > limits.max_response_cells:
        raise ValueError("response_matrix_exceeds_limit")
    if limits.quadrature_order < 5 or limits.quadrature_order > 81:
        raise ValueError("quadrature_order_out_of_bounds")
    if limits.max_iterations < 1 or limits.optimizer_max_iterations < 1:
        raise ValueError("iteration_limits_out_of_bounds")
    if limits.min_calibration_n < 1 or limits.max_students < 1:
        raise ValueError("sample_limits_out_of_bounds")
    if limits.max_response_cells < 1:
        raise ValueError("response_matrix_limit_out_of_bounds")
    if (not np.isfinite(limits.difficulty_min) or not np.isfinite(limits.difficulty_max)
            or limits.difficulty_min >= limits.difficulty_max):
        raise ValueError("invalid_difficulty_bounds")
    if (not np.isfinite(limits.discrimination_min) or not np.isfinite(limits.discrimination_max)
            or limits.discrimination_min <= 0 or limits.discrimination_min >= limits.discrimination_max):
        raise ValueError("invalid_discrimination_bounds")
    if not 0 <= limits.guessing_max < 1 or not np.isfinite(limits.guessing_max):
        raise ValueError("invalid_guessing_bounds")
    if (not np.isfinite(limits.discrimination_log_prior_sd)
            or limits.discrimination_log_prior_sd <= 0
            or not np.isfinite(limits.tolerance) or limits.tolerance <= 0):
        raise ValueError("invalid_calibration_tolerance_or_regularization")

    raw = np.asarray(responses, dtype=object)
    if raw.ndim != 2 or raw.shape != (len(responses), len(item_ids)):
        raise ValueError("response_matrix_shape_mismatch")
    observed = np.zeros(raw.shape, dtype=bool)
    numeric = np.zeros(raw.shape, dtype=np.float64)
    for row in range(raw.shape[0]):
        for col in range(raw.shape[1]):
            value = raw[row, col]
            if value is None:
                continue
            if isinstance(value, bool) or value not in (0, 1):
                raise ValueError("responses_must_be_binary_or_null")
            observed[row, col] = True
            numeric[row, col] = float(value)
    keep_rows = observed.any(axis=1)
    if int(keep_rows.sum()) < limits.min_calibration_n:
        raise ValueError("insufficient_calibration_sample")
    return item_ids, numeric[keep_rows], observed[keep_rows]


def _expectation(
    responses: NDArray[np.float64],
    observed: NDArray[np.bool_],
    discrimination: NDArray[np.float64],
    difficulty: NDArray[np.float64],
    guessing: NDArray[np.float64],
    theta: NDArray[np.float64],
    log_prior_weights: NDArray[np.float64],
) -> tuple[NDArray[np.float64], float]:
    log_likelihood = np.broadcast_to(log_prior_weights, (responses.shape[0], theta.size)).copy()
    for item in range(responses.shape[1]):
        rows = observed[:, item]
        if not rows.any():
            continue
        logistic = expit(discrimination[item] * (theta - difficulty[item]))
        probability = guessing[item] + (1.0 - guessing[item]) * logistic
        log_correct = np.log(np.clip(probability, 1e-300, 1.0))
        log_incorrect = np.log(np.clip(1.0 - probability, 1e-300, 1.0))
        item_responses = responses[rows, item, None]
        log_likelihood[rows] += item_responses * log_correct[None, :] + (1.0 - item_responses) * log_incorrect[None, :]
    normalizers = logsumexp(log_likelihood, axis=1)
    posterior = np.exp(log_likelihood - normalizers[:, None])
    return posterior, float(normalizers.sum())


def _fit(
    payload: dict[str, Any],
    model: str,
    limits: IrtLimits,
) -> dict[str, Any]:
    item_ids, responses, observed = _prepare(payload, limits)
    sample_size, item_count = responses.shape
    nodes, weights = np.polynomial.hermite.hermgauss(limits.quadrature_order)
    theta = np.sqrt(2.0) * nodes
    log_prior_weights = np.log(weights / np.sqrt(np.pi))
    item_observed_n = observed.sum(axis=0)
    item_correct_n = (responses * observed).sum(axis=0)
    proportions = np.divide(item_correct_n, item_observed_n, out=np.full(item_count, 0.5), where=item_observed_n > 0)
    clipped = np.clip(proportions, 1e-6, 1.0 - 1e-6)
    discrimination = np.ones(item_count, dtype=np.float64)
    difficulty = np.clip(-np.log(clipped / (1.0 - clipped)), limits.difficulty_min, limits.difficulty_max)
    guessing = np.zeros(item_count, dtype=np.float64)
    if model == "3pl":
        guessing[:] = min(limits.guessing_max * 0.25, 0.08)

    converged = False
    optimizer_failures = 0
    covariance_by_item: list[NDArray[np.float64] | None] = [None] * item_count
    delta = float("inf")
    posterior = np.empty((sample_size, limits.quadrature_order), dtype=np.float64)
    log_likelihood = float("-inf")
    iteration = 0
    for iteration in range(1, limits.max_iterations + 1):
        iteration_optimizer_failures = 0
        posterior, log_likelihood = _expectation(
            responses, observed, discrimination, difficulty, guessing, theta, log_prior_weights,
        )
        next_discrimination = discrimination.copy()
        next_difficulty = difficulty.copy()
        next_guessing = guessing.copy()
        for item in range(item_count):
            rows = observed[:, item]
            if not rows.any():
                continue
            item_posterior = posterior[rows]
            item_responses = responses[rows, item]
            node_total = item_posterior.sum(axis=0)
            node_correct = item_responses @ item_posterior
            node_incorrect = node_total - node_correct

            def objective(parameters: NDArray[np.float64]) -> float:
                item_a = float(np.exp(parameters[0]))
                item_b = float(parameters[1])
                item_c = float(parameters[2]) if model == "3pl" else 0.0
                probability = item_c + (1.0 - item_c) * expit(item_a * (theta - item_b))
                log_p = np.log(np.clip(probability, 1e-300, 1.0))
                log_q = np.log(np.clip(1.0 - probability, 1e-300, 1.0))
                value = -float(node_correct @ log_p + node_incorrect @ log_q)
                log_a = float(parameters[0])
                value += 0.5 * (log_a / limits.discrimination_log_prior_sd) ** 2
                if model == "3pl":
                    # A weak Beta(2, 8) prior regularizes guessing toward a plausible low asymptote.
                    value -= np.log(max(item_c, 1e-12)) + 7.0 * np.log(max(1.0 - item_c, 1e-12))
                return value

            initial = [float(np.log(discrimination[item])), float(difficulty[item])]
            bounds: list[tuple[float, float]] = [
                (float(np.log(limits.discrimination_min)), float(np.log(limits.discrimination_max))),
                (limits.difficulty_min, limits.difficulty_max),
            ]
            if model == "3pl":
                initial.append(float(guessing[item]))
                bounds.append((0.0, limits.guessing_max))
            result = minimize(
                objective, np.asarray(initial, dtype=np.float64), method="L-BFGS-B", bounds=bounds,
                options={"maxiter": limits.optimizer_max_iterations, "ftol": 1e-10, "maxls": 30},
            )
            if not np.all(np.isfinite(result.x)) or not np.isfinite(result.fun):
                optimizer_failures += 1
                iteration_optimizer_failures += 1
                continue
            if not result.success:
                optimizer_failures += 1
                iteration_optimizer_failures += 1
            next_discrimination[item] = float(np.exp(result.x[0]))
            next_difficulty[item] = float(result.x[1])
            if model == "3pl":
                next_guessing[item] = float(result.x[2])
            try:
                approximate_covariance = np.asarray(result.hess_inv.todense(), dtype=np.float64)
                if approximate_covariance.shape == (len(result.x), len(result.x)):
                    covariance_by_item[item] = approximate_covariance
            except (AttributeError, TypeError, ValueError):
                covariance_by_item[item] = None

        delta = float(max(
            np.max(np.abs(next_discrimination - discrimination)),
            np.max(np.abs(next_difficulty - difficulty)),
            np.max(np.abs(next_guessing - guessing)),
        ))
        discrimination, difficulty, guessing = next_discrimination, next_difficulty, next_guessing
        if delta <= limits.tolerance and iteration_optimizer_failures == 0:
            converged = True
            break

    posterior, log_likelihood = _expectation(
        responses, observed, discrimination, difficulty, guessing, theta, log_prior_weights,
    )
    item_output: list[dict[str, Any]] = []
    for item_index, item_id in enumerate(item_ids):
        covariance = covariance_by_item[item_index]
        boundary = (
            item_observed_n[item_index] > 0
            and (
                np.all(responses[observed[:, item_index], item_index] == 1)
                or np.all(responses[observed[:, item_index], item_index] == 0)
                or difficulty[item_index] <= limits.difficulty_min + 1e-6
                or difficulty[item_index] >= limits.difficulty_max - 1e-6
                or discrimination[item_index] <= limits.discrimination_min + 1e-6
                or discrimination[item_index] >= limits.discrimination_max - 1e-6
                or (model == "3pl" and (
                    guessing[item_index] <= 1e-6 or guessing[item_index] >= limits.guessing_max - 1e-6
                ))
            )
        )
        difficulty_se = None
        discrimination_se = None
        guessing_se = None
        if covariance is not None and not boundary:
            if covariance[1, 1] > 0 and np.isfinite(covariance[1, 1]):
                difficulty_se = float(np.sqrt(covariance[1, 1]))
            if covariance[0, 0] > 0 and np.isfinite(covariance[0, 0]):
                discrimination_se = float(discrimination[item_index] * np.sqrt(covariance[0, 0]))
            if model == "3pl" and covariance.shape[0] > 2 and covariance[2, 2] > 0 and np.isfinite(covariance[2, 2]):
                guessing_se = float(np.sqrt(covariance[2, 2]))
        no_responses = item_observed_n[item_index] == 0
        item_output.append({
            "itemId": item_id,
            "difficulty": float(difficulty[item_index]),
            "discrimination": float(discrimination[item_index]),
            "guessing": float(guessing[item_index]),
            "difficultyStandardError": difficulty_se,
            "discriminationStandardError": discrimination_se,
            "guessingStandardError": guessing_se,
            "validResponseCount": int(item_observed_n[item_index]),
            "status": "insufficient_item_responses" if no_responses else "boundary_estimate" if boundary else "provisional",
        })

    fitted_item_count = int(np.count_nonzero(item_observed_n))
    residuals = residual_diagnostics(
        item_ids, responses, observed, posterior, theta, discrimination, difficulty,
        guessing, model,
    )
    for item in item_output:
        item["fitStatistics"] = residuals["itemFit"][item["itemId"]]
    parameter_count = fitted_item_count * (3 if model == "3pl" else 2)
    observed_cell_count = int(observed.sum())
    aic = 2 * parameter_count - 2 * log_likelihood
    bic = parameter_count * np.log(max(sample_size, 1)) - 2 * log_likelihood
    warnings = []
    if not converged:
        warnings.append("maximum_iterations_reached")
    if optimizer_failures:
        warnings.append("item_optimizer_nonconvergence")
    if any(item["status"] == "boundary_estimate" for item in item_output):
        warnings.append("boundary_item_estimates_present")
    if any(item["status"] == "insufficient_item_responses" for item in item_output):
        warnings.append("items_without_observed_responses_present")
    return {
        "model": model,
        "estimationMethod": "marginal maximum likelihood with penalized expectation-maximization item updates",
        "scale": {"prior": "normal", "mean": 0.0, "standardDeviation": 1.0},
        "sampleSize": sample_size,
        "observedResponseCount": observed_cell_count,
        "iterations": iteration,
        "converged": converged,
        "convergenceDelta": delta,
        "itemOptimizerFailureCount": optimizer_failures,
        "logLikelihood": float(log_likelihood),
        "aic": float(aic),
        "bic": float(bic),
        "parameterCount": parameter_count,
        "uncertaintyMethod": "Approximate inverse penalized complete-data Hessian; boundary values omit standard errors.",
        "residualDiagnostics": {key: value for key, value in residuals.items() if key != "itemFit"},
        "items": item_output,
        "warnings": warnings,
    }


def calibrate_2pl(payload: dict[str, Any], limits: IrtLimits = IrtLimits()) -> dict[str, Any]:
    """Calibrate discrimination and difficulty with a fixed N(0,1) ability scale."""
    return _fit(payload, "2pl", limits)


def calibrate_3pl(payload: dict[str, Any], limits: IrtLimits = IrtLimits()) -> dict[str, Any]:
    """Calibrate discrimination, difficulty and guessing with explicit bounds."""
    return _fit(payload, "3pl", limits)
