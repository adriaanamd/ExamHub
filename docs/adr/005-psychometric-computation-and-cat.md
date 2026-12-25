# ADR-005: Psychometric calibration worker and CAT computation

- **Status:** Accepted for implementation; production activation remains gated on worker and data validation.
- **Date:** 2026-12-25

## Context

ExamHub has four coarse-grained PHP services behind Nginx. Analytics owns reporting and read-only historical data access; Assessment owns exams, attempts, results and accommodations; Integrity owns audit records. Identity remains the authentication authority. The shared database and stored-routine ownership are intentional constraints (ADR-002 and `docs/architecture/database-ownership-matrix.md`). Internal module boundaries are governed by ADR-004. Existing deployment already builds an `examhub-jobs` image and updates Code Engine jobs; a fifth public application would violate the established topology.

IRT calibration needs Python numerical libraries and can run for longer than an HTTP request. CAT item selection must remain fast and available while calibration is unavailable. Students must not control item selection or learn answers or future items. Completed sessions must reproduce the exact parameter versions they used.

## Decision

Calibration is an Analytics-owned asynchronous workflow. The existing jobs image gains a bounded Python command-line worker with pinned Python, NumPy and SciPy versions. It is invoked as a one-shot internal job; it has no public port, student route, or direct production database credentials. Analytics persists the requested job and a minimized response dataset using its existing database ownership, then invokes the worker with versioned JSON input. The worker emits versioned JSON output and diagnostics. Analytics validates the output, records provenance and uncertainty, and alone may activate or roll back a calibration. The payload includes construct and item revision IDs, dataset content hash, model and bounds, prior/quadrature configuration, iteration limits, random seed, solver build, and data-state policy. Worker dimensions, runtime, memory and iteration counts have hard limits. A timeout, invalid result, or nonconvergence leaves the prior active calibration unchanged.

Assessment owns CAT configuration, session transitions, item eligibility, exposure reservations, scoring and finalization. PHP domain code performs probability, Fisher information and EAP updates on immutable validated calibration snapshots. Shared numerical fixtures define accepted tolerances between worker calibration outputs and online computation. No request to the worker is needed while a student is taking an exam. Assessment pins the published question content and calibration version in the exam configuration, then copies that content snapshot and the full calibration parameters into each session. Editing the live exam after publication cannot change an active or recoverable session; republishing creates the snapshot used by future sessions. Online administration remains available if the worker or Analytics job system is down.

Assessment writes session state and a durable audit outbox record in the same transaction. Integrity consumes authenticated, idempotent outbox events and records audit history. The outbox retries delivery; it does not block a submitted answer on an Integrity outage. Existing Identity authentication and service-token contracts remain authoritative. Public routes continue through Nginx and existing route parity checks.

The latent scale is construct-specific. The initial Rasch model fixes discrimination to one and identifies the scale with a documented standard-normal prior. 2PL and 3PL remain opt-in until sample adequacy, convergence, uncertainty, fit and local dependence diagnostics pass configured operational safeguards. Convergence alone is not a validity claim. Distinct constructs are not pooled without a justified linking design. EAP is the early CAT estimator; posterior SD and information-derived conditional SE are reported separately. Extreme MLE patterns are marked as boundary cases.

## Architecture

```mermaid
flowchart LR
  T[Teacher] --> G[Nginx gateway]
  S[Student] --> G
  G --> A[Assessment PHP]
  G --> N[Analytics PHP]
  A --> ID[Identity contracts]
  N --> ID
  N --> DB[(Shared MariaDB)]
  A --> DB
  N --> J[Existing jobs image]
  J -->|versioned JSON result| N
  A -->|transactional outbox| I[Integrity]
  N -->|approved immutable snapshot| A
```

```mermaid
sequenceDiagram
  participant Teacher
  participant Analytics
  participant Jobs as Existing jobs worker
  participant DB as MariaDB
  participant Assessment
  participant Student
  Teacher->>Analytics: Request construct calibration
  Analytics->>DB: Persist authorized dataset hash and queued job
  Analytics->>Jobs: Invoke bounded calibration job
  Jobs-->>Analytics: Parameters, uncertainty and diagnostics
  Analytics->>DB: Validate and activate new version atomically
  Student->>Assessment: Start or resume adaptive exam
  Assessment->>DB: Pin published item content, calibration and revisions
  Assessment-->>Student: One sanitized item
  Student->>Assessment: Submit response with idempotency key
  Assessment->>DB: Lock session, score, update EAP and enqueue audit
  Assessment-->>Student: Completion or next item
```

## Consequences

- No fifth public microservice or external AI provider is introduced.
- Numerical jobs may be queued, rejected or retried without affecting existing fixed-form exams or active CAT sessions.
- The jobs image and deployment job definitions need pinned Python runtime and bounded resource settings.
- PHP online numerical routines and Python calibration require independent cross-language fixtures.
- Shared database tables need explicit owner and write rules; session state, response idempotency and exposure reservations require transactional constraints and concurrency tests.
- Calibration parameters and published question content are snapshotted for each session. This increases storage while preserving recovery and result reproducibility after item edits or calibration rollback.
- IBM Code Engine job invocation and local XAMPP/Docker execution must be proven before production activation. Missing deployment support is a release blocker, not a reason to expose an unbounded worker endpoint.

## Failure and rollback

Calibration rollback changes only the active pointer for future sessions. Existing sessions and completed results retain their exact snapshots. A failed worker never replaces an active calibration. CAT can be disabled for new sessions while existing sessions finish under their pinned snapshots, subject to an explicit operational policy. Fixed-form routes remain the default. Database migrations are additive; rollback uses the documented migration procedure and must not delete historical snapshots. If exposure reservations or session invariants cannot be guaranteed transactionally, adaptive publication stays blocked.

## Verification required during implementation

Prove the response-state extraction and construct scoping before calibrating production data. Validate a clean database bootstrap and upgrade from each supported baseline. Run PHP numerical fixtures, Python reference fixtures, worker resource-limit and malformed-output tests, cross-service authorization and route parity, concurrent exposure and idempotency tests, Docker image checks, and deployment workflow validation. Synthetic recovery results are engineering evidence only; they do not establish real-world psychometric validity.
