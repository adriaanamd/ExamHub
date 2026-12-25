"""Exploratory residual diagnostics for fitted dichotomous IRT items.

These summaries are screening evidence, not significance tests or proof of
unidimensionality, local independence, or model validity.
"""

from __future__ import annotations

from typing import Any

import numpy as np
from numpy.typing import NDArray
from scipy.special import expit


def residual_diagnostics(
    item_ids: list[str],
    responses: NDArray[np.float64],
    observed: NDArray[np.bool_],
    posterior: NDArray[np.float64],
    theta_nodes: NDArray[np.float64],
    discrimination: NDArray[np.float64],
    difficulty: NDArray[np.float64],
    guessing: NDArray[np.float64],
    model: str,
    minimum_pair_n: int = 30,
    maximum_pairwise_items: int = 100,
) -> dict[str, Any]:
    if (responses.ndim != 2 or observed.shape != responses.shape
            or posterior.ndim != 2 or posterior.shape[0] != responses.shape[0]
            or posterior.shape[1] != theta_nodes.size
            or len(item_ids) != responses.shape[1]
            or any(parameters.shape != (responses.shape[1],)
                   for parameters in (discrimination, difficulty, guessing))):
        raise ValueError("diagnostic_input_shape_mismatch")
    if minimum_pair_n < 3 or maximum_pairwise_items < 2:
        raise ValueError("diagnostic_limits_out_of_bounds")

    ability = posterior @ theta_nodes
    logistic = expit(discrimination[None, :] * (ability[:, None] - difficulty[None, :]))
    probability = guessing[None, :] + (1.0 - guessing[None, :]) * logistic
    variance = probability * (1.0 - probability)
    safe_variance = np.maximum(variance, 1e-12)
    raw_residual = responses - probability
    standardized_residual = raw_residual / np.sqrt(safe_variance)
    standardized_residual[~observed] = 0.0

    item_diagnostics: dict[str, dict[str, float | int | None]] = {}
    for item_index, item_id in enumerate(item_ids):
        mask = observed[:, item_index]
        n = int(mask.sum())
        if n == 0:
            item_diagnostics[item_id] = {
                "validResponseCount": 0,
                "standardizedResidualMean": None,
                "standardizedResidualRms": None,
            }
            continue
        residual = raw_residual[mask, item_index]
        item_variance = safe_variance[mask, item_index]
        standardized = standardized_residual[mask, item_index]
        summary: dict[str, float | int | None] = {
            "validResponseCount": n,
            "standardizedResidualMean": float(np.mean(standardized)),
            "standardizedResidualRms": float(np.sqrt(np.mean(standardized ** 2))),
        }
        if model == "rasch":
            denominator = float(np.sum(item_variance))
            summary["infitMeanSquare"] = (
                float(np.sum(residual ** 2) / denominator) if denominator > 1e-12 else None
            )
            summary["outfitMeanSquare"] = float(np.mean((residual ** 2) / item_variance))
        item_diagnostics[item_id] = summary

    item_count = len(item_ids)
    if item_count > maximum_pairwise_items:
        selected_indices = np.linspace(0, item_count - 1, maximum_pairwise_items, dtype=int)
    else:
        selected_indices = np.arange(item_count)
    selected_residual = standardized_residual[:, selected_indices]
    selected_mask = observed[:, selected_indices].astype(np.float64)
    residual_squared = selected_residual ** 2
    counts = selected_mask.T @ selected_mask
    sum_x = selected_residual.T @ selected_mask
    sum_y = selected_mask.T @ selected_residual
    sum_xy = selected_residual.T @ selected_residual
    sum_x_squared = residual_squared.T @ selected_mask
    sum_y_squared = selected_mask.T @ residual_squared
    safe_counts = np.maximum(counts, 1.0)
    covariance = sum_xy - (sum_x * sum_y / safe_counts)
    variance_x = np.maximum(sum_x_squared - (sum_x ** 2 / safe_counts), 0.0)
    variance_y = np.maximum(sum_y_squared - (sum_y ** 2 / safe_counts), 0.0)
    denominator = np.sqrt(variance_x * variance_y)
    correlations = np.divide(
        covariance,
        denominator,
        out=np.full(covariance.shape, np.nan, dtype=np.float64),
        where=(denominator > 1e-12) & (counts >= minimum_pair_n),
    )

    pairs: list[dict[str, float | int | str]] = []
    for left in range(selected_indices.size):
        for right in range(left + 1, selected_indices.size):
            correlation = correlations[left, right]
            if not np.isfinite(correlation):
                continue
            pairs.append({
                "itemIdA": item_ids[int(selected_indices[left])],
                "itemIdB": item_ids[int(selected_indices[right])],
                "validPairCount": int(counts[left, right]),
                "standardizedResidualCorrelation": float(correlation),
            })
    pairs.sort(key=lambda pair: (-abs(float(pair["standardizedResidualCorrelation"])),
                                 str(pair["itemIdA"]), str(pair["itemIdB"])))
    largest_pairs = pairs[:20]

    included_indices = [
        index for index in range(selected_indices.size)
        if int(observed[:, int(selected_indices[index])].sum()) >= minimum_pair_n
    ]
    eigen_ratio: float | None = None
    if len(included_indices) >= 2:
        matrix = np.eye(len(included_indices), dtype=np.float64)
        for row, left in enumerate(included_indices):
            for column in range(row + 1, len(included_indices)):
                right = included_indices[column]
                value = correlations[left, right]
                if np.isfinite(value):
                    matrix[row, column] = float(value)
                    matrix[column, row] = float(value)
        eigenvalues = np.linalg.eigvalsh(matrix)[::-1]
        if eigenvalues.size >= 2 and eigenvalues[1] > 1e-12:
            eigen_ratio = float(eigenvalues[0] / eigenvalues[1])

    return {
        "method": "EAP plug-in standardized residuals with available-case pairwise correlations",
        "itemFit": item_diagnostics,
        "localDependence": {
            "minimumPairSample": minimum_pair_n,
            "pairCount": len(pairs),
            "maximumAbsoluteResidualCorrelation": (
                abs(float(largest_pairs[0]["standardizedResidualCorrelation"])) if largest_pairs else None
            ),
            "largestPairs": largest_pairs,
            "pairwiseItemLimit": maximum_pairwise_items,
            "pairwiseItemsSampled": item_count > maximum_pairwise_items,
        },
        "exploratoryResidualPca": {
            "method": "eigenvalue ratio of the available-case residual correlation matrix",
            "includedItemCount": len(included_indices),
            "firstToSecondEigenvalueRatio": eigen_ratio,
            "isFormalUnidimensionalityTest": False,
        },
        "warnings": [
            "residual_summaries_are_exploratory_not_significance_tests",
            "residual_pca_does_not_establish_unidimensionality",
            *( ["local_dependence_uses_deterministic_item_subset"]
               if item_count > maximum_pairwise_items else [] ),
        ],
    }
