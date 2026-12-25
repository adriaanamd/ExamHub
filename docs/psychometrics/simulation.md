# Reproducible synthetic response simulation

`examhub-backend/psychometrics-worker/simulate.py` generates synthetic dichotomous response matrices for development and benchmarking. It does not connect to the database, accept student records, or write calibration results. Each output is labeled `datasetKind: synthetic`; generated IDs use `synthetic-student-*` and `synthetic-item-*` prefixes.

## Model and distributions

For each simulated student, the generator samples a construct-specific ability `theta`. Abilities may follow a normal distribution with configured mean and standard deviation, or a uniform distribution over a range with the same configured mean and standard deviation. Item difficulty may be uniform over configured bounds or normally distributed and clipped to those bounds.

Rasch items use `a = 1` and `c = 0`. 2PL and 3PL discrimination values are sampled from a configurable log-normal distribution. 3PL guessing values are sampled uniformly from zero to the configured maximum; Rasch and 2PL guessing values are zero. Responses are independent Bernoulli draws from:

`P(correct | theta) = c + (1 - c) / (1 + exp(-a * (theta - b)))`

Missing responses are sampled independently at the configured rate and encoded as `null` in JSON (`-1` in the in-memory NumPy matrix). Topics are assigned in deterministic round-robin order so a generated bank has known category coverage.

## Reproduction and limits

Every random draw uses NumPy's `default_rng` with the supplied nonnegative seed. Repeating the same version, configuration and seed produces the same students, item parameters, missingness and responses. The defaults cap the matrix at five million response cells, with additional limits of 100,000 students and 5,000 items. Larger designs must explicitly raise the cell cap and stay within their available memory budget.

The CLI accepts one JSON document on standard input. Example:

```json
{"config":{"model":"3pl","studentCount":500,"itemCount":100,"seed":7,"abilityDistribution":"normal","missingResponseRate":0.05,"topics":["algebra","geometry"]}}
```

Run the worker tests in the same pinned numerical image used by the job worker:

```bash
python -m unittest discover -s psychometrics-worker/tests -v
```

Synthetic recovery and simulation outputs are engineering fixtures. They do not establish calibration quality, fairness, measurement validity, or student outcomes for real examinations. Never import them into production calibration datasets.
