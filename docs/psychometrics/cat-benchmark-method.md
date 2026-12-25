# Synthetic CAT benchmark method

`examhub-backend/psychometrics-worker/benchmark_cat.py` compares six administration strategies: one seeded fixed form, random selection, maximum Fisher information, randomesque selection from the top five information items, posterior weighted information, and maximum information with hard topic quotas.

For every item-bank size and seed, the simulator creates one Rasch item bank, one synthetic population and one potential-response matrix. Each strategy uses that same generated input. Each CAT strategy receives the response for the item it selected; unobserved simulated responses update no ability likelihood. The fixed-form baseline receives the same seed-specific item set for every examinee in that repetition.

## Estimation and constraints

After each observed CAT response, ability is estimated by EAP on a standard-normal prior evaluated over a finite grid. Item selection uses Fisher information at the current EAP estimate, or the posterior expectation of information for posterior weighted selection. Information is computed from the item response probability and its derivative. Randomized strategies use independent deterministic seeds derived from the repetition seed.

All CAT strategies reject previously administered items and enforce a hard per-item administration cap of `ceil(exposureLimit * studentCount)`. The content-constrained strategy also preserves the ability to satisfy the configured minimum for every topic and the maximum topic count before selecting an item. A session that cannot satisfy a hard constraint ends as an exhaustion or feasibility failure; the benchmark reports that separately from precision stopping. The fixed-form baseline is intentionally not exposure capped.

Each result reports ability bias, RMSE, MAE, 95% posterior interval coverage, average item count, average posterior SD, precision-target rate, topic minimum and maximum compliance, maximum item exposure rate, completion rate, selection latency and EAP update latency. Repetitions report the mean, population SD, minimum and maximum across the configured seeds. Calibration recovery separately times the existing Rasch MML-EM worker on the 100-item bank when at least 200 synthetic students are available; this is not extrapolated to larger banks.

## Reproduction

Input uses JSON on standard input. Defaults run item banks of 100, 500, 1,000 and 5,000 items over three seeds. For a smaller smoke run:

```json
{"config":{"itemBankSizes":[100],"seeds":[17,29],"studentsPerSeed":200,"maximumLength":30,"minimumLength":10}}
```

The benchmark output includes its model, configuration and NumPy/SciPy versions. It measures synthetic engineering behavior, not real examination validity. Timing values depend on the host and should be compared only under documented, equivalent environments. No simulated records are inserted into ExamHub databases.
