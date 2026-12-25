# Teacher and student adaptive examination workflows

This document describes the current operational flow for classical analytics, calibration, and adaptive examinations. The Analytics service owns psychometric datasets, calibration runs, item review, and reporting. The Assessment service owns published adaptive configurations, sessions, item delivery, scoring, and stopping decisions. The Integrity service remains responsible for audit records. Identity continues to provide the existing authentication and role contracts.

```mermaid
flowchart LR
    T[Teacher] -->|review historical evidence| A[Analytics]
    A -->|encrypted response matrix| J[Private numerical worker]
    J -->|versioned estimates and diagnostics| A
    T -->|review items and activate run| A
    T -->|configure and publish| S[Assessment]
    S -->|published calibration snapshot| P[(MariaDB)]
    U[Student] -->|start, request item, submit response| S
    S -->|audit event| I[Integrity]
    T -->|classical and adaptive reports| A
```

## Teacher calibration flow

1. Inspect the fixed-form exam's classical report first. It shows the number of valid attempts, item difficulty and discrimination, distractor counts, reliability estimates, and warnings when a statistic is undefined or its sample is small.
2. Create or select a construct. The construct's subject must match the historical exam subject. This release does not link different subjects or constructs.
3. Queue a Rasch, 2PL, or 3PL run from an exam with enough student-linked completed attempts. Attempts invalidated by Integrity are excluded. Unanswered and omitted items remain missing in the response matrix; they are not scored as incorrect. The matrix is minimized and encrypted before it is persisted for the job worker.
4. Inspect convergence, likelihood, AIC/BIC, item parameters, parameter uncertainty, and warnings. A converged run is not a finding that the model assumptions hold.
5. Review each item. Marking it eligible requires a converged run, the model's operational sample floor, finite in-bounds parameters, and available uncertainty fields. The current floors (200 Rasch, 500 2PL, 1,000 3PL responses) are operational safeguards, not universal statistical laws. Flagged and retired items remain unavailable in production.
6. Activate a run only after reviewing its item-level evidence. Activation affects future publications. Existing published examinations and active sessions preserve their pinned calibration and item revision snapshots. Rollback restores the immediately previous still-eligible run and records an audit event.

```mermaid
sequenceDiagram
    actor Teacher
    participant Analytics
    participant DB as MariaDB
    participant Worker as Private worker
    Teacher->>Analytics: Queue calibration for owned construct and exam
    Analytics->>DB: Store encrypted response matrix and queued run
    Worker->>DB: Claim job, fit model, persist versioned results
    Teacher->>Analytics: Inspect diagnostics and review item revision
    Analytics->>DB: Append item review event and update eligibility
    Teacher->>Analytics: Activate reviewed run
    Analytics->>DB: Transactionally move active/previous pointers
```

## Adaptive configuration and publication

The teacher selects an existing examination and an owner-accessible construct/run pair, then configures:

| Setting | Current behavior |
| --- | --- |
| Ability estimator | `eap` by default; `map` and `mle` are selectable |
| Item selection | `max_information`, `randomesque`, or `posterior_weighted` |
| Length | Minimum and maximum item counts; maximum is always enforced |
| Precision | Target posterior standard deviation; precision stopping also needs minimum length and content coverage |
| Time | Duration in seconds; Assessment applies the exam's existing accommodation time adjustments |
| Content | Per-topic `{ minimum, maximum }` quotas, mandatory item IDs, and exclusions |
| Exposure | Maximum administrations per item within the configured exposure window |
| Prior | Normal-prior mean and standard deviation for initial EAP/MAP estimation |
| Scale | Linear score transformation slope and intercept; uncertainty is transformed by absolute slope |
| Result release | `teacher_approval` (default) or `immediate` after valid completion |
| Pilot | Explicitly permits provisional items for controlled pilots; production publication requires eligible calibration |
| Exhaustion | `complete` or `invalidate` when no valid item remains |
| Randomesque pool | `randomesqueTopK`, clamped to 1 through 20 |

Publication verifies that enough eligible item revisions exist to meet length, mandatory-item, and topic constraints. An infeasible configuration returns a validation error with reasons. Teachers should correct the bank or blueprint instead of relying on a hidden constraint exception. The published record pins the construct, run, question revisions, and bank hash.

## Student session flow

```mermaid
sequenceDiagram
    actor Student
    participant Assessment
    participant DB as MariaDB
    participant Integrity
    Student->>Assessment: Start published adaptive exam
    Assessment->>DB: Create or recover owner-bound session and snapshot
    Student->>Assessment: GET next item
    Assessment->>DB: Lock session, reserve exposure, select one item
    Assessment-->>Student: Return active item without answer key or parameters
    Student->>Assessment: Submit response with Idempotency-Key
    Assessment->>DB: Score once, update ability and state transactionally
    Assessment->>Integrity: Record adaptive delivery/response audit event
    Student->>Assessment: Request next item or resume after refresh
    Assessment-->>Student: Next item or completion status
```

The browser never chooses the next item and never receives the answer key, live ability estimate, item parameters, or future sequence. Repeating `GET next` for an active item returns the same item. A response is tied to the current active item; duplicate requests with the same idempotency key do not score twice. Student identity is taken from the authenticated request, and Assessment scopes every session lookup to that identity.

Progress reports the number already administered. It does not promise a fixed remaining count because precision or time can end the exam before its maximum length. On network recovery, the student returns to My Exams and resumes the active session. The teacher's adaptive result report includes completion and stopping reason, raw score, construct-specific ability, uncertainty, and optional transformed score. Ability is not an IQ score or a universal measure of intelligence.

## Stopping and result release

Assessment stops when precision is reached after minimum length and content requirements, the maximum length is reached, the deadline expires, or the eligible bank is exhausted. Classification stopping is supported when the configured ability threshold and uncertainty policy are present. Every finalized result stores its stopping reason. A maximum-length result with unmet precision remains marked as precision not met.

The current session flow defaults to teacher approval before returning final result details to a student. A teacher can release completed valid results for an owned exam from the adaptive results panel; the release timestamp and approving actor are persisted. The `immediate` policy records release at finalization. Invalidated sessions are never released to students. A completed session can be safely requested again after refresh and returns the result only when the persisted release state allows it.

## Statistical assumptions and limits

Calibration assumes a unidimensional construct, local independence conditional on ability, monotonic item response functions, identified ability scale, and adequate model fit. Optimization convergence is only a computational result. Item fit, local dependence, unidimensionality, parameter stability, fairness, and construct validity require separate evidence and review; current diagnostics do not establish all of them. Synthetic recovery and benchmark results validate code behavior under generated assumptions only, not real-world validity.

Do not pool unrelated subjects or use exploratory DIF flags to remove or penalize an item automatically. Do not compare raw percentages across adaptive forms as equivalent difficulty-adjusted scores. Use the pinned construct scale and its uncertainty, with documented linking evidence when comparing different calibrations.
