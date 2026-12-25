# Psychometric expansion: repository audit and architecture proposal

Status: planning proposal, 2026-12-25. Starting commit: `aad54c78293775c1c0c311edade130d5d2909a76` on `master`. This document does not assert implementation or validation.

## Existing system and investigation gates

The tracked applications are `examhub-backend/` and `examhub-frontend/`; untracked `backend/` and `frontend/` existed before this planning work and must be preserved. The backend has four PHP services, a shared kernel and contracts, Nginx, and a shared MySQL/MariaDB database. The frontend uses React, TypeScript and FSD. Existing analytics include `QuestionAnalyticsCalculator`, report routes and question analytics UI. Assessment owns examination, results, accommodations, submissions and question metrics; Analytics has read-only routine access. Integrity owns audit logs. See `docs/architecture/database-ownership-matrix.md` and `api-routing-matrix.md` for actual boundaries. Current migrations end at app_008 and logs_005; confirm numbering again at execution time.

Before schema design, trace question identity and revision storage, encrypted answer/submission serialization, attempt status and invalidation, omission representation, and the existing metric extraction path through `app_003`, `app_005`, `RoutineResultRepository`, `RoutineReportRepository`, and their tests. Do not claim historical information is recoverable until a fixture proves it. Record missing distinctions as unknown, never infer omitted or invalidated from absence. Use an explicit data eligibility policy and fail closed where provenance cannot be established.

## Proposed decision: bounded internal computation

Analytics owns datasets, calibration jobs, parameter versions and diagnostics. A pinned Python/NumPy/SciPy worker, launched by a bounded job runner with a versioned JSON input/output contract, performs offline MML/EM calibration; it is internal, has no public port, has no direct production database credentials, and receives only authorized, minimized datasets. Bound input dimensions, iterations, memory and wall time; validate all outputs and preserve solver version, configuration, dataset hash, seed and diagnostics. Deployment must support both Docker and IBM Cloud; establish a job execution mechanism before enabling production calibration. A failed worker never activates a calibration.

Assessment owns adaptive configurations, sessions, item reservation, scoring and finalization. Low-latency probability, information and EAP calculations run in PHP against versioned shared numerical fixtures and must match the worker within explicit tolerances; the PHP implementation must not rely on the worker being available during an exam. Identity continues authentication and authorization. Integrity receives durable, idempotent audit events through the existing internal service mechanism, with a transactional outbox where cross-service delivery cannot be atomic. Analytics publishes immutable approved calibration snapshots to Assessment through an authenticated internal contract; Assessment persists the exact snapshot used by each session. No frontend may read answer keys or choose items.

```mermaid
flowchart LR
  UI[React client] --> GW[Nginx gateway]
  GW --> A[Assessment PHP]
  GW --> R[Analytics PHP]
  A --> I[Identity]
  R --> I
  R --> W[Internal numerical job]
  R -->|approved immutable snapshot| A
  A -->|outbox events| L[Integrity]
  A --> DB[(MariaDB)]
  R --> DB
```

```mermaid
sequenceDiagram
  participant S as Student
  participant A as Assessment
  participant D as Database
  S->>A: Start or recover session
  A->>D: Lock session; reserve eligible item
  A-->>S: One sanitized active item
  S->>A: Submit item and idempotency key
  A->>D: Lock, validate, score, update and enqueue audit
  A-->>S: Completion state or next sanitized item
```

## Statistical and operational decisions

Use a construct-specific identified latent scale, initially standard normal with Rasch discrimination fixed to one. Separate observed correct/incorrect, omitted, missing and invalidated records; specify scoring and sample denominators in every report. Require diagnostics and operational minimum samples before production activation; pilot status is explicit. Convergence alone establishes neither fit nor assumptions. Do not pool constructs or equate calibrations without justified linking.

EAP with a documented prior is the early CAT default. Preserve posterior SD separately from information-based SE. Extreme MLE patterns require a boundary warning rather than a false finite interior optimum. Selection applies eligibility, content feasibility and exposure reservation before information ranking. A failed hard constraint causes a documented non-success stopping state. Store immutable item revision and calibration snapshots and protect final results from recalibration. A substantive edit retires prior eligibility without altering existing sessions.

The database design must enforce uniqueness of active items and response idempotency and serialize selection and exposure reservations with transaction locks. Define deadlock retries and reservation release on expiry, as well as a denominator and atomic capacity policy for exposure rates. Never expose ability, parameters, scoring keys or future items in student responses. Teacher reports must distinguish provisional estimates, sample sizes and uncertainty; scores are not intelligence or automatic grades.

## Verification and deployment baseline

Backend CI installs PHP 8.5 and MariaDB 11.4, lints PHP and runs `php examhub-backend/tests/run_all.php --with-db`. Frontend CI runs `npm --prefix examhub-frontend ci`, typecheck, FSD architecture checks, build and Playwright. Docker CI validates, builds and smoke-tests Compose. On 2026-12-25, XAMPP PHP 8.6.1 was installed and selected for Composer; all seven Composer projects completed `install` and `check-platform-reqs` without dependency updates. The existing backend non-database suite passed all 11 suites. Frontend `npm ci` is currently still running without output, so frontend checks, database-backed backend checks, and Docker checks remain unverified. Preserve the pre-existing untracked top-level `backend/` and `frontend/` directories.

This proposal must be finalized as an ADR during execution after verifying deployment, data and transaction constraints. Numerical reference fixtures, synthetic recovery and real-world model validity are distinct evidence; synthetic success does not establish real-world validity.

