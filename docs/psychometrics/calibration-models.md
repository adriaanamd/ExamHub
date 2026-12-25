# Dichotomous IRT calibration models

The private Python worker accepts `rasch`, `2pl` and `3pl` model names. All fits use Gaussian quadrature over a fixed standard-normal latent ability prior, which identifies the ability scale with mean 0 and variance 1. The prior is a scale constraint and a modeling assumption, not evidence that observed student abilities are normal.

For item `i` and ability `theta`, the response probabilities are:

```text
Rasch: P_i(theta) = logistic(theta - b_i), with a_i fixed to 1 and c_i fixed to 0
2PL:   P_i(theta) = logistic(a_i * (theta - b_i))
3PL:   P_i(theta) = c_i + (1 - c_i) * logistic(a_i * (theta - b_i))
```

The worker computes each student's posterior probabilities over quadrature nodes using stable log probabilities and log-sum-exp normalization. In the EM M-step, item parameters maximize expected complete-data log likelihood at the current posteriors. For 2PL and 3PL, bounded L-BFGS-B solves the item updates.

## Operational defaults

Default bounds are `b` in `[-4, 4]`, `a` in `[0.2, 4]`, and `c` in `[0, 0.35]`. The 2PL and 3PL log-discrimination update has a weak normal regularizer centered on `log(a) = 0` with standard deviation 1.5. The 3PL guessing parameter has a weak Beta(2, 8) regularizer to discourage an unsupported large lower asymptote. These regularizers affect the EM updates. AIC uses the marginal log likelihood and free item parameter count; BIC uses the number of response-bearing students as its sample-size term.

Default quadrature order is 21, maximum EM iterations is 500 and convergence tolerance is `1e-5` on the largest item parameter change. The queue applies operational minimums of 200 students for Rasch, 500 for 2PL and 1,000 for 3PL. These defaults are safeguards that make higher-parameter models progressively harder to queue; they are not universal statistical sample-size thresholds and do not establish sample adequacy. The worker also bounds student, item, response-cell and iteration counts. Boundary items omit standard errors and are reported as boundary estimates.

For 2PL and 3PL, standard errors use the approximate inverse penalized complete-data Hessian returned by the bounded item optimizer. They are not full observed-information intervals. The output includes convergence state, maximum parameter change, optimizer failure count, marginal log likelihood, AIC, BIC, item-level parameter estimates and available uncertainty.

The worker also computes EAP plug-in standardized residual means and RMS values by item. Rasch items include infit and outfit mean-square summaries, using the item residual sum of squares divided by expected variance and the mean standardized residual square respectively. Pairwise standardized residual correlations are reported when at least 30 responses are jointly observed; the output lists up to the 20 largest absolute correlations. To bound computation, banks above 100 items use a deterministic evenly spaced subset for pairwise diagnostics. An exploratory residual-correlation eigenvalue ratio is included when enough pairs are available. These summaries appear in the teacher calibration panel and are screening evidence: they have no significance claims, the plug-in residuals inherit ability-estimation error, and the PCA ratio is not a formal unidimensionality test. A successful optimizer exit or an unflagged residual summary does not establish model fit, unidimensionality, local independence or fairness.

## Release status

The public Analytics calibration queue supports Rasch, 2PL and 3PL and sends encrypted minimized response matrices to the private worker. The worker's fitted results remain provisional (or flagged at parameter boundaries). Item residual summaries inform teacher review but do not automatically determine eligibility. Production eligibility still requires explicit review, and evidence on real assessment populations remains necessary. Synthetic recovery is engineering evidence, not real-world psychometric validity.
