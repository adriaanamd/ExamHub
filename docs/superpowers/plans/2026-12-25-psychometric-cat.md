# Psychometric Analytics and CAT Implementation Plan

> For the execution pass: use `superpowers:executing-plans`; follow the user's directive and this plan task by task. Do not delegate unless separately authorized.

**Goal:** Deliver construct-specific CTT, defensible IRT calibration and secure adaptive examinations alongside unchanged fixed-form exams.

**Architecture:** Follow `docs/architecture/psychometric-expansion-audit.md`: Analytics owns calibration and internal numerical jobs; Assessment owns authoritative CAT; Integrity owns audit; Identity supplies authentication. Offline Python and online PHP computations share independent numerical reference fixtures, not production records.

**Tech stack:** PHP 8.5, MariaDB/MySQL, React/TypeScript/FSD, Nginx, Python/NumPy/SciPy, Docker and existing CI.

## Global execution constraints

- Re-read the full user directive, local instructions, scripts and workflows; its detailed acceptance criteria govern every work package below. Record the new starting SHA and preserve untracked `backend/` and `frontend/`. Create a feature branch only in the execution pass; do not push without explicit authorization.
- The user clarified that 50 commits is a minimum: target the named 50 coherent commits below and add meaningful commits when needed. Never manufacture a commit. For existing planning documents, commit 01 can review and extend them rather than repeat this planning pass.
- Establish and record the actual baseline first, including `php examhub-backend/tests/run_all.php --with-db`, frontend typecheck, architecture, build and Playwright, and Docker CI equivalents. Use a supported PHP version and isolated disposable database; record blocked lanes honestly. Inspect `.github/workflows/cd-deploy.yml` and every affected service contract before edits.
- For each code task: write meaningful failing tests, verify the failure, implement, run targeted checks and then the complete affected CI-equivalent gates. Inspect `git diff --cached` before committing; use the exact supplied subject for its matching work package. Do not modify unrelated files or weaken tests. Target lanes under 110 seconds through safe sharding, preserving all coverage.
- Default fixed form and historical records remain unchanged. Feature-gate production CAT until security, reproducibility, data quality, feasibility and statistical diagnostics are verified. No external AI services, no public numerical service, no paid provisioning.

## File and interface map

- `examhub-backend/database/`: additive app/log migrations and stored routines; wire into `scripts/bootstrap_database.php` and verify clean install and upgrade. Confirm current migration sequence first.
- `examhub-backend/services/analytics/src/Modules/`: add psychometrics domain, application, infrastructure and presentation following existing module conventions; tests under its `tests/` and workspace integration suites.
- `examhub-backend/services/assessment/src/Modules/`: add adaptive configuration/session domain, application, repositories and routes; integrate existing Exams, Results and Accommodations deliberately.
- `examhub-backend/services/integrity/`: receive authenticated, idempotent selection and transition events; durable Assessment outbox handles failures.
- `examhub-backend/packages/contracts/`, gateway Nginx and local router: register and test public/internal route parity and authenticated service contracts.
- Proposed `examhub-backend/psychometrics-worker/`: pinned numerical environment, versioned JSON job protocol, solver, independent fixtures and tests; no DB credentials or public listener.
- `examhub-frontend/src/entities/` and `src/features/analytics/`, teacher exam builder, student take-exam and results features: add typed client and UI by FSD rules; retain fixed-form paths.
- `docs/adr/`, `docs/architecture/`, API and user documentation: capture decisions, mathematics, deployment, limitations and rollback.

The execution pass must define exact request/response schemas and migration details from actual code before implementation; use versioned DTOs with explicit null/error states, item and calibration revision IDs, numerical provenance and authorization context. Avoid creating speculative files merely to satisfy this map.

## Work packages and acceptance gates

Each checkbox represents a reviewable work package and the commit subject given in the directive. When a package is too broad, split into additional coherent commits while retaining the stated sequence. Tests belong with the behavior they protect. Run the named CI gates above after changes affecting them.

### A. Architecture and statistical foundations

- [ ] **01 `docs: audit assessment analytics and psychometric expansion requirements`** — extend the audit with traced schemas, response states, exact access controls and baseline output; document unknowns and data recovery limits. Verify links and staged diff.
- [ ] **02 `docs: define IRT CAT architecture and numerical computation ADR`** — decide worker execution, job isolation, scale identification, online computation and authenticated snapshot transport; include Mermaid sequence, failure and rollback. Check actual IBM deployment constraints.
- [ ] **03 `feat(database): add psychometric schema and calibration migrations`** — additive versioned construct, item revision, dataset, calibration, session, response, exposure and outbox schema with constraints and indexes. Test upgrade, fresh bootstrap, rollback and preservation against MariaDB and supported MySQL.
- [ ] **04 `feat(analytics): implement historical response matrix extraction`** — authorized construct-scoped extraction using actual encrypted data interfaces. Preserve observed/missing/omitted/invalidated distinctions and provenance; test historical fixtures, ownership and unsupported records.
- [ ] **05 `feat(psychometrics): implement classical item difficulty and discrimination`** — valid denominators, configurable upper/lower groups defaulting to 27% when possible, explicit insufficient-data states; test ties, small samples and extremes.
- [ ] **06 `feat(psychometrics): implement distractor analysis and corrected item-total correlation`** — option/omission counts, corrected correlation excluding target item; test missing, zero variance, unequal options.
- [ ] **07 `feat(psychometrics): implement reliability and measurement error statistics`** — distributions, variance, KR-20, alpha, SEM and appropriate intervals with explicit policies; independently verify hand-calculated fixtures and degenerate cases.
- [ ] **08 `test(psychometrics): establish numerical reference fixtures and statistical tests`** — record provenance and tolerances of independent reference fixtures, cross-check existing implementations and validate missing data and undefined statistics.

### B. IRT models and calibration

- [ ] **09 `feat(irt): implement stable logistic probability and likelihood primitives`** — stable sigmoid, log likelihood and finite-input validation; test extreme predictors against independent high-precision constants.
- [ ] **10 `feat(irt): implement Rasch one-parameter logistic model`** — fixed discrimination 1, identified scale and bounded difficulty; test probabilities and derivatives.
- [ ] **11 `feat(irt): implement two-parameter logistic model`** — positive bounded discrimination and numerical validation; test probability, monotonicity and 1PL equivalence.
- [ ] **12 `feat(irt): implement three-parameter logistic model`** — bounded lower asymptote and correct derivative; test limiting probabilities and 2PL equivalence.
- [ ] **13 `feat(calibration): implement latent ability priors and Gaussian quadrature`** — normalized configurable priors and quadrature nodes/weights; test moments and normalization against reference values.
- [ ] **14 `feat(calibration): implement marginal maximum likelihood estimation`** — integrate patterns over quadrature with regularization and bounded objective; compare independent small-matrix likelihood fixtures.
- [ ] **15 `feat(calibration): implement expectation-maximization calibration`** — E/M steps, reproducible seeds, iteration caps and model identification; test likelihood progression and synthetic recovery without conflating missing and incorrect.
- [ ] **16 `feat(calibration): implement convergence diagnostics and parameter uncertainty`** — numerical Hessian or defensible alternative, singularity and nonconvergence warnings, bounded worker resources; test failure and unstable parameters.
- [ ] **17 `feat(calibration): implement model fit and comparison statistics`** — likelihood, AIC/BIC, fit, residuals, local dependence, dimensionality, uncertainty and sample safeguards; test unavailable diagnostics and prohibit invalid cross-dataset comparisons.
- [ ] **18 `feat(calibration): implement versioned calibration jobs and rollback`** — authenticated queued job lifecycle, immutable datasets/config/output, approved activation and rollback; test retries, worker failure, provenance and tampering.

### C. Ability and item banks

- [ ] **19 `feat(ability): implement maximum likelihood ability estimation`** — bounded optimizer, explicit boundary status for extreme patterns and reference tests.
- [ ] **20 `feat(ability): implement maximum a posteriori ability estimation`** — configured prior and posterior mode with limits and independent reference tests.
- [ ] **21 `feat(ability): implement expected a posteriori ability estimation`** — log-normalized posterior, mean, variance and credible interval; test all-correct/incorrect and quadrature accuracy.
- [ ] **22 `feat(irt): implement Fisher item and test information functions`** — derivatives and general information, summed information and curves; compare analytical and numerical derivatives, including 3PL.
- [ ] **23 `feat(irt): implement measurement uncertainty and scale transformations`** — distinguish posterior SD and information SE, zero-information status and linear transformed uncertainty; test boundaries.
- [ ] **24 `feat(item-bank): implement calibrated item lifecycle and revision tracking`** — stable IDs, revision metadata and uncalibrated/provisional/calibrated/flagged/retired transitions; verify substantive edits retire future eligibility but preserve history.
- [ ] **25 `feat(item-bank): implement eligibility validation and calibration snapshots`** — enforce approved model, construct, fit, version and pilot policy; snapshot immutable parameters and content; test authorization and tampering.

### D. CAT

- [ ] **26 `feat(cat): implement adaptive examination configuration domain`** — versioned policy and validated constraints, prior, estimator, quotas, selection, duration, scoring and pilot flags; default existing exams to fixed form.
- [ ] **27 `feat(cat): implement adaptive session persistence and initialization`** — authenticate student/class, pin item bank and calibration revisions, initialize ability and accommodated deadline; test recovery and isolation.
- [ ] **28 `feat(cat): implement maximum Fisher information item selection`** — rank only feasible eligible items at current theta, deterministic test ties; return one sanitized active item and test exhaustion.
- [ ] **29 `feat(cat): implement randomesque and posterior-weighted selection`** — top-K cryptographic randomness in production and seeded simulation; integrate posterior information and test distributions and reproducibility.
- [ ] **30 `feat(cat): implement content balancing and remaining-quota feasibility`** — check hard min/max topics, objectives, types, mandatory and excluded items before publication and each selection; test impossible future quotas and never silently relax.
- [ ] **31 `feat(cat): implement item exposure monitoring and control`** — transactional reservation with explicit exposure denominator/window and version/topic counters, limits, penalty and expiry; concurrent database tests must prove capacity cannot be overrun.
- [ ] **32 `feat(cat): implement transactional response scoring and ability updates`** — lock session, validate active item and idempotency token, score server-side, persist response and posterior atomically; test duplicate, out-of-order and parallel requests.
- [ ] **33 `feat(cat): implement precision length time and exhaustion stopping rules`** — enforce minimum length/content, accommodation-aware deadline, maximum length, exhaustion and optional classification; record exact reason and precision status.
- [ ] **34 `feat(cat): implement adaptive result scoring and finalization`** — preserve raw count/percentage, construct ability, uncertainty and scale; respect release and teacher grading policies; test immutable snapshot and no cross-form equivalence claims.
- [ ] **35 `feat(cat): implement session recovery concurrency and idempotency`** — restore active question, deadline and immutable state after refresh/restart; verify replay, duplicate and conflicting requests with real transactions.
- [ ] **36 `feat(integrity): implement adaptive examination audit events`** — outbox delivery, authenticated receiver and idempotent events for selection, exposure and transitions without leaking keys; test retry, outage and access.

### E. API and frontend

- [ ] **37 `feat(api): integrate psychometric calibration and item bank endpoints`** — teacher ownership, restricted data, model controls and snapshot access; register route catalog, gateway, local router and contract/security tests.
- [ ] **38 `feat(api): integrate adaptive examination administration endpoints`** — create/feasibility/publish, start/recover/respond/finalize and released results, with scoped authorization, rate limits and sanitized responses; test route parity and leakage.
- [ ] **39 `feat(frontend): implement classical test theory analytics dashboard`** — integrate typed report client, item/distractor/reliability views, sample counts and undefined states; verify accessible render and existing analytics regression.
- [ ] **40 `feat(frontend): implement IRT calibration and model diagnostics interface`** — teacher job controls and model comparisons with diagnostics, provisional warnings and explicit failure states; verify ownership/API error UX.
- [ ] **41 `feat(frontend): implement item characteristic and information curve visualizations`** — plot server-provided curves and uncertainty, distinguish Bayesian and information SE, label construct and model; verify accessible alternatives.
- [ ] **42 `feat(frontend): implement calibrated item bank management`** — version history, item metadata, status, exposure, eligibility and guarded activation/rollback; test stale revision behavior.
- [ ] **43 `feat(frontend): implement adaptive examination configuration and feasibility reports`** — all policy controls, pilot labels, actionable hard-constraint failures and publication blocking; keep existing fixed-form builder behavior.
- [ ] **44 `feat(frontend): implement student adaptive examination interface`** — one question, no backward changes, resilient idempotent retry, accommodation/accessibility support and honest variable progress; test no sensitive data rendered.
- [ ] **45 `feat(frontend): implement adaptive results and measurement precision reports`** — teacher/student views per release policy, uncertainty, scale and stopping reason, explicit raw-score limitations; test no unauthorized release.

### F. Verification and deployment

- [ ] **46 `feat(simulation): implement reproducible synthetic IRT response generation`** — isolated seeded students/items/responses with missingness and construct labels; prohibit production import and verify exact reproducibility.
- [ ] **47 `perf(cat): benchmark fixed-form and adaptive item selection strategies`** — identical populations and banks across strategies, multiple seeds and 100/500/1000/5000 item stress where practical; record actual bias, RMSE, MAE, coverage, lengths, exposure, compliance, latency and variability, not projected gains.
- [ ] **48 `test: expand numerical property-based integration and security coverage`** — independent numerical references, parameter/ability recovery, property tests, contracts, concurrent locks, ownership, leakage, tampering and session replay; preserve existing coverage.
- [ ] **49 `test(e2e): verify complete adaptive workflows and fixed-form regressions`** — teacher calibration/publish, student completion/recovery, result policy and fixed-form regression in Playwright against realistic services; collect diagnostic artifacts.
- [ ] **50 `chore(release): finalize CI CD deployment documentation and verification`** — add pinned numerical, migration, contract, vulnerability and Docker checks; retain existing required gates, validate YAML and shard forwarding. Update README, methodology, formulas/tolerances, teacher/student guides, ownership, deployment, rollback, assumptions and measured benchmark report. Run full affected gates and document exact results.

## Completion evidence and handoff

Record each commit hash and subject, starting/ending SHAs, migration paths, endpoints, test commands/counts/results, synthetic recovery and benchmark measurements, exposure/content results, security checks, deployment prerequisites, statistical limitations, technical debt and deviations. Never state tests, remote CI, benchmark gains or real-world psychometric validity without evidence. If any prerequisite is blocked, report the exact command, error and impact; do not create filler commits or claim completion.
