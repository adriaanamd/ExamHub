# Measured synthetic CAT benchmark (2026-12-25)

This report records one local run of the reproducible benchmark. It is synthetic engineering evidence only, not real-world psychometric validation.

Environment: NumPy 2.5.5, SciPy 1.18.1; seeds 17, 29, 43; 200 students per seed; Rasch items; 2% missing responses; maximum 30 items; minimum 10; target posterior SD 0.35; per-item adaptive exposure cap 20%.

RMSE, MAE, item count, precision rate, 95% posterior interval coverage, topic minimum coverage, completion, exposure, and selection latency are means across repetitions. `±` shows population standard deviation across the three seed-level results.

| Bank items | Strategy | Ability RMSE (± seed SD) | MAE | Mean items | Precision rate | 95% interval coverage | Topic minimum coverage | Completion | Max item exposure | Selection ms/item |
|---:|---|---:|---:|---:|---:|---:|---:|---:|---:|---:|
| 100 | fixed_form | 0.444 ± 0.019 | 0.353 | 30.00 | 0.0 % | 92.7 % | 100.0 % | 100.0 % | 100.0 % | 0.0000 |
| 100 | random | 0.708 ± 0.023 | 0.519 | 20.00 | 0.0 % | 94.3 % | 64.7 % | 65.2 % | 20.0 % | 0.0149 |
| 100 | maximum_information | 0.677 ± 0.017 | 0.490 | 20.00 | 0.0 % | 94.5 % | 64.0 % | 59.2 % | 20.0 % | 0.0237 |
| 100 | randomesque | 0.688 ± 0.008 | 0.506 | 20.00 | 0.0 % | 94.0 % | 65.2 % | 60.2 % | 20.0 % | 0.0363 |
| 100 | posterior_weighted | 0.675 ± 0.017 | 0.489 | 20.00 | 0.0 % | 94.3 % | 63.3 % | 59.2 % | 20.0 % | 0.0147 |
| 100 | content_constrained | 0.703 ± 0.015 | 0.503 | 19.22 | 0.0 % | 94.5 % | 65.5 % | 59.3 % | 20.0 % | 0.0763 |
| 500 | fixed_form | 0.415 ± 0.006 | 0.336 | 30.00 | 0.0 % | 96.0 % | 100.0 % | 100.0 % | 100.0 % | 0.0000 |
| 500 | random | 0.427 ± 0.012 | 0.337 | 30.00 | 0.0 % | 93.8 % | 96.8 % | 100.0 % | 12.8 % | 0.0152 |
| 500 | maximum_information | 0.368 ± 0.006 | 0.296 | 30.00 | 13.3 % | 93.5 % | 95.7 % | 100.0 % | 20.0 % | 0.0526 |
| 500 | randomesque | 0.344 ± 0.008 | 0.276 | 30.00 | 14.0 % | 95.7 % | 96.2 % | 100.0 % | 20.0 % | 0.0695 |
| 500 | posterior_weighted | 0.349 ± 0.013 | 0.279 | 30.00 | 14.3 % | 93.5 % | 96.5 % | 100.0 % | 20.0 % | 0.0580 |
| 500 | content_constrained | 0.365 ± 0.008 | 0.293 | 30.00 | 13.5 % | 93.5 % | 100.0 % | 100.0 % | 20.0 % | 0.1182 |
| 1000 | fixed_form | 0.453 ± 0.031 | 0.369 | 30.00 | 0.0 % | 93.5 % | 66.7 % | 100.0 % | 100.0 % | 0.0000 |
| 1000 | random | 0.435 ± 0.012 | 0.348 | 30.00 | 0.0 % | 94.8 % | 94.8 % | 100.0 % | 8.3 % | 0.0147 |
| 1000 | maximum_information | 0.352 ± 0.018 | 0.277 | 30.00 | 13.5 % | 95.0 % | 92.0 % | 100.0 % | 20.0 % | 0.1050 |
| 1000 | randomesque | 0.370 ± 0.014 | 0.290 | 30.00 | 13.0 % | 93.7 % | 94.7 % | 100.0 % | 20.0 % | 0.1201 |
| 1000 | posterior_weighted | 0.351 ± 0.011 | 0.276 | 30.00 | 14.3 % | 94.5 % | 93.3 % | 100.0 % | 20.0 % | 0.1381 |
| 1000 | content_constrained | 0.353 ± 0.016 | 0.278 | 30.00 | 13.7 % | 94.8 % | 100.0 % | 100.0 % | 20.0 % | 0.2074 |
| 5000 | fixed_form | 0.436 ± 0.007 | 0.340 | 30.00 | 0.0 % | 93.5 % | 100.0 % | 100.0 % | 100.0 % | 0.0000 |
| 5000 | random | 0.428 ± 0.011 | 0.337 | 30.00 | 0.0 % | 94.5 % | 94.2 % | 100.0 % | 3.2 % | 0.0151 |
| 5000 | maximum_information | 0.361 ± 0.015 | 0.289 | 29.99 | 13.8 % | 94.3 % | 95.2 % | 100.0 % | 20.0 % | 0.5475 |
| 5000 | randomesque | 0.363 ± 0.017 | 0.286 | 30.00 | 14.7 % | 93.5 % | 94.8 % | 100.0 % | 20.0 % | 0.6047 |
| 5000 | posterior_weighted | 0.348 ± 0.017 | 0.279 | 30.00 | 12.8 % | 93.7 % | 95.0 % | 100.0 % | 20.0 % | 0.7383 |
| 5000 | content_constrained | 0.360 ± 0.015 | 0.290 | 29.99 | 13.8 % | 94.5 % | 100.0 % | 100.0 % | 20.0 % | 0.7424 |

## Calibration recovery

The worker ran Rasch MML-EM only on the 100-item bank with 200 students per seed. Item difficulty interval coverage is computed for the returned 95% normal intervals when standard errors were available.

| Seed | Converged | Iterations | Runtime ms | Difficulty bias | Difficulty RMSE | 95% item interval coverage | Boundary items |
|---:|:---:|---:|---:|---:|---:|---:|---:|
| 17 | True | 87 | 2510.3 | -0.012 | 0.187 | 94.0 % | 0 |
| 29 | True | 46 | 1376.5 | -0.079 | 0.197 | 92.0 % | 0 |
| 43 | True | 38 | 1188.3 | 0.175 | 0.245 | 87.0 % | 0 |

## Reading the run

- The 100-item bank could not support every 30-item session under a 20% cap: aggregate adaptive completion ranged from 59.2% to 65.2%, and the strategies administered about 19.2–20.0 items on average before item exhaustion or content infeasibility.
- With 500 or more items, all strategies completed in this simulation, but no CAT strategy consistently reduced average length below 30. The 0.35 posterior-SD target was reached in only about 12.8–14.7% of adaptive sessions in those banks.
- Only content-constrained CAT satisfied the minimum topic requirement for every session at the 500, 1,000 and 5,000 item sizes. Other strategies had lower topic coverage compliance.
- Adaptive exposure stayed at or below the configured 20% rate. The fixed form repeatedly administered the same items, so its maximum item exposure rate was 100%.
- Across 500+ item banks, information-directed CAT RMSE was roughly 0.344–0.370 versus fixed-form RMSE 0.415–0.453 in this run. Random selection had RMSE 0.427–0.435 and was similar to or worse than the fixed form. Seed variability and synthetic Rasch assumptions limit these comparisons. The 100-item bank was exposure-constrained and produced worse CAT RMSE (0.675–0.708).
- Selection latency rose with bank size. Posterior-weighted selection averaged about 0.0147 ms/item at 100 items and 0.7383 ms/item at 5,000 items on this host. These measurements are environment-specific and should not be treated as service-level guarantees.

The 95% ability interval coverage was approximately 92.7–96.0% for the fixed form and 93.5–95.7% for adaptive strategies at these sample sizes, with variation by bank and strategy. The fit uses a correctly specified one-dimensional Rasch generator; it does not assess multidimensionality, local dependence, fairness, or real student behavior.
