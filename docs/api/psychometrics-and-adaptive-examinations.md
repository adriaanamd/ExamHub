# Psychometric and adaptive examination API

All routes below are public through the Nginx gateway and require the existing bearer authentication. Teacher operations require `teacher` or `admin`; student session operations require `student`. Responses use the API's normal `{ "data": ... }` envelope and error format. Path IDs must belong to the authenticated teacher's scope, or the current student for session routes.

## Analytics service

| Method | Path | Use |
| --- | --- | --- |
| `GET` | `/api/psychometrics/constructs` | List constructs visible to the current teacher/admin |
| `POST` | `/api/psychometrics/constructs` | Create a construct with `constructKey`, `displayName`, `subject`, and optional `description` |
| `GET` | `/api/psychometrics/constructs/{id}/items` | List versioned item calibrations for a visible construct |
| `GET` | `/api/psychometrics/exams/{id}/classical?missingPolicy=exclude_attempt&groupFraction=0.27` | CTT report; `missingPolicy` is `exclude_attempt` or `incorrect`, and `groupFraction` defaults to 0.27 |
| `GET` | `/api/psychometrics/exams/{id}/adaptive-results` | Owner-scoped, de-identified adaptive outcome report |
| `POST` | `/api/psychometrics/constructs/{id}/calibrations` | Queue a calibration from historical exam responses |
| `GET` | `/api/psychometrics/calibrations/{id}` | Read one run and its item estimates/diagnostics |
| `PATCH` | `/api/psychometrics/calibrations/{id}/items/{itemId}/lifecycle` | Review one exact item revision |
| `POST` | `/api/psychometrics/calibrations/{id}/activate` | Make a reviewed run active for future publications |
| `POST` | `/api/psychometrics/constructs/{id}/calibrations/rollback` | Restore the immediately previous eligible run |

Create a construct:

```json
{
  "constructKey": "biology-unit-1",
  "displayName": "Biology Unit 1",
  "subject": "Biology",
  "description": "Cell structure and function"
}
```

Queue a model. `model` accepts `rasch`, `2pl`, or `3pl` and defaults to `rasch`.

```json
{ "examId": "<owned-exam-id>", "model": "rasch" }
```

Review an item. The revision hash must match the result returned by the calibration read route. Eligible review applies the model-specific operational sample floor and parameter safeguards.

```json
{
  "revisionSha256": "<64-lowercase-hex-character-hash>",
  "status": "eligible",
  "reviewNotes": "Reviewed item wording and calibration diagnostics."
}
```

Lifecycle `status` accepts `eligible`, `flagged`, or `retired`. Activation and rollback accept an optional `{ "reviewNotes": "..." }`. Activation fails if the run has not converged or no item is eligible. Rollback fails if no previous eligible run exists. Historical run and review events remain available; active-session snapshots are not rewritten.

The classical report returns item-level valid response counts, difficulty, corrected discrimination where defined, distractor selection counts, omission/missing counts, score distribution, reliability, and warnings. Small or degenerate samples can produce `null` values with an explicit warning rather than a fabricated statistic. Calibration reads also include item residual summaries, Rasch infit/outfit where applicable, and bounded exploratory local-dependence summaries; see [calibration model limitations](../psychometrics/calibration-models.md).

## Assessment service: teacher configuration

| Method | Path | Use |
| --- | --- | --- |
| `GET` | `/api/exams/{id}/adaptive-config` | Read the current adaptive draft/publication |
| `PUT` | `/api/exams/{id}/adaptive-config` | Save a validated draft |
| `POST` | `/api/exams/{id}/adaptive-config/publish` | Run feasibility validation and publish a pinned snapshot |
| `POST` | `/api/exams/{id}/adaptive-results/release` | Teacher/admin releases completed valid results to students |

The `PUT` body accepts `constructId`, `calibrationRunId`, `selectionStrategy`, `abilityEstimator`, `minimumLength`, `maximumLength`, `precisionTarget`, `durationSeconds`, `topicQuotas`, `mandatoryItemIds`, `excludedItemIds`, `maximumExposure`, `priorMean`, `priorStandardDeviation`, `scaleSlope`, `scaleIntercept`, `pilotMode`, `exhaustionPolicy`, `randomesqueTopK`, and `resultReleasePolicy`. The result release policy accepts `teacher_approval` (default) or `immediate`.

```json
{
  "constructId": "<construct-id>",
  "calibrationRunId": "<converged-run-id>",
  "selectionStrategy": "posterior_weighted",
  "abilityEstimator": "eap",
  "minimumLength": 10,
  "maximumLength": 30,
  "precisionTarget": 0.3,
  "durationSeconds": 3600,
  "topicQuotas": { "cells": { "minimum": 3, "maximum": 8 } },
  "mandatoryItemIds": [],
  "excludedItemIds": [],
  "maximumExposure": 100,
  "priorMean": 0.0,
  "priorStandardDeviation": 1.0,
  "scaleSlope": 100.0,
  "scaleIntercept": 500.0,
  "pilotMode": false,
  "exhaustionPolicy": "invalidate",
  "randomesqueTopK": 5,
  "resultReleasePolicy": "teacher_approval"
}
```

`selectionStrategy` accepts `max_information`, `randomesque`, or `posterior_weighted`. `abilityEstimator` accepts `mle`, `map`, or `eap`. `exhaustionPolicy` accepts `complete` or `invalidate`. Publication can return `422` with feasibility reasons when the bank cannot meet its blueprint. A pilot may include provisional items when `pilotMode` is true; this mode must be labeled and controlled by the teacher.

## Assessment service: student session

| Method | Path | Use |
| --- | --- | --- |
| `GET` | `/api/adaptive-exams` | List published adaptive exams available to this student, including resumable sessions |
| `POST` | `/api/adaptive-sessions/start` | Start or recover the student's session; body is `{ "examId": "..." }` |
| `GET` | `/api/adaptive-sessions/{id}/next` | Return the one active item, or a terminal state |
| `POST` | `/api/adaptive-sessions/{id}/responses` | Submit the active response with an `Idempotency-Key` header |

Response body:

```json
{
  "itemId": "<currently-delivered-item-id>",
  "response": "<student-answer>"
}
```

The response endpoint returns `202` and `accepted` or `duplicate`. Repeating the current item request returns the same active item. An item already answered, a stale item ID, or a response submitted by a different student is rejected. The client cannot supply a next item, score, ability estimate, or stopping reason.

The student item representation omits answer keys, item parameters, selection scores, and future items. Completion reports include a result only when the session's release policy allows it; the current default is teacher approval. Teachers can inspect aggregate adaptive reports through the Analytics endpoint above.

The teacher release route returns `{ "releasedCount": n }` and affects completed valid results for the owned exam. Repeated release is safe. A student resuming a completed session can retrieve a result only after its persisted `resultReleased` state is true. Invalidated sessions do not release result details.

## Related documentation

- [Teacher and student workflows](../psychometrics/adaptive-examination-workflows.md)
- [Calibration jobs and lifecycle](../psychometrics/calibration-jobs.md)
- [API gateway routing matrix](../architecture/api-routing-matrix.md)
