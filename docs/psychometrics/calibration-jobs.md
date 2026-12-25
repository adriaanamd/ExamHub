# Calibration job processing

Analytics owns calibration requests and their persisted results. The numerical worker runs as a private process in the existing jobs image; it has no HTTP listener and does not connect to the database. PHP owns authentication, dataset extraction, encryption, durable job state, and result persistence.

```mermaid
flowchart LR
    Teacher --> Gateway
    Gateway --> Analytics
    Analytics -->|AES-GCM encrypted matrix| AppDB[(MySQL or MariaDB)]
    JobRunner[Private PHP job runner] -->|claim, renew, finish| AppDB
    JobRunner -->|decrypted JSON over stdin| Python[NumPy and SciPy worker]
    Python -->|parameters and diagnostics over stdout| JobRunner
    JobRunner -->|versioned item estimates| AppDB
```

```mermaid
sequenceDiagram
    participant A as Analytics service
    participant D as Application database
    participant J as Jobs image
    participant P as Python worker process
    A->>D: Store run plus AES-GCM encrypted, minimized response matrix
    J->>D: Claim one queued run under row lock
    D-->>J: Run, configuration, ciphertext, and dataset hash
    J->>J: Decrypt and verify SHA-256
    J->>P: Send model and binary matrix through stdin
    loop During a long fit
      J->>D: Renew the 60 minute lease
    end
    P-->>J: Item parameters and model diagnostics
    J->>D: Upsert revision-bound item results
    J->>D: Mark run terminal and delete encrypted dataset
```

## Data handling

The queued payload contains item identifiers, item revision hashes, and a binary response matrix. It does not contain student or attempt identifiers. Analytics asks Integrity for the exam's invalidated student IDs and excludes those students before building the matrix; historical attempts without a student link are rejected so they cannot bypass that check. Missing, omitted, and non-scorable item responses map to `null`; the fitting likelihood excludes those cells. The matrix is encrypted with ExamHub's existing `APP_ENCRYPTION_KEY` using AES-256-GCM before the database write. The stored dataset hash covers the exact decrypted JSON bytes and is checked before processing.

The encrypted payload is retained while a job can be retried. A successfully completed or failed run deletes its payload. A worker that exits without recording a terminal state leaves the payload available for a leased retry. After three claims without completion, the run is marked failed and its payload is deleted. Stored results retain the item revision hashes, run hash, model, diagnostics, sample size, and parameter estimates.

The Analytics service caps an input at 100,000 rows, 5,000 items, 5,000,000 response cells, and 11 MiB of JSON. The lower JSON cap leaves space for authenticated-encryption encoding inside the database's `MEDIUMTEXT` field and for worker request metadata. The worker process independently caps serialized input and output at 15 MiB.

## Running the worker

For local Docker development, start the optional worker profile with the rest of the stack:

```sh
docker compose --profile worker up --build -d
```

The worker polls every ten seconds and claims up to five jobs per pass. A one-shot run can be started with:

```sh
docker compose run --rm --entrypoint php calibration-worker \
  /var/www/html/scripts/process_psychometric_calibrations.php 5
```

On IBM Cloud Code Engine, `deploy-code-engine.sh` creates the same jobs image and a cron subscription that invokes the one-shot processor every minute. Each run claims at most five queued jobs and has a 70 minute platform execution limit. A database named lock allows only one calibration computation across concurrent scheduled runs; row locking and leases support recovery after worker exit. IBM documents [minute-granularity cron schedules](https://cloud.ibm.com/docs/codeengine?topic=codeengine-subscribe-cron) and a configurable [maximum job execution time](https://cloud.ibm.com/docs/codeengine?topic=codeengine-cli). The worker receives the same database and application encryption secrets already used by the backend jobs.

## Failures and calibration status

Worker input is passed through stdin, not a temporary file or process argument. Worker output is bounded JSON; standard error is discarded to avoid recording response data in deployment logs. Logs identify only run IDs and terminal status. Leases are renewed every 15 seconds while the Python child is running. The worker allows at most one hour per fit; a timed out or abandoned run remains retryable until its three attempts are exhausted.

Numerical convergence and item eligibility are separate. The current worker stores ordinary fitted items as `provisional` and boundary estimates as `flagged`; it does not mark items production eligible solely because the optimizer converged. Item fit fields include standardized residual summaries, Rasch infit/outfit mean squares, and exploratory local-dependence summaries where enough joint observations exist. They are diagnostic evidence, not automated significance results or proof of assumptions. Model fit review and explicit lifecycle approval are required before CAT can use items.

The one hour lease and three attempt limit are operational safeguards, not statistical thresholds. Calibration sample requirements are configured independently and documented as operational gates in the model methodology.

## Review, activation, and rollback

Calibration output begins as provisional item data. A teacher or administrator reviews each item's parameter diagnostics and uncertainty. The database applies an additional operational gate when an item is marked eligible: the run must have converged; each model must meet its configured minimum valid response count; required parameters must be finite and inside the model bounds; and parameter uncertainty fields must be present. The current safeguards are 200 valid responses for Rasch, 500 for 2PL, and 1,000 for 3PL. These are conservative deployment defaults, not universal psychometric sample-size laws, and passing them does not establish model fit or validity.

After at least one item is approved, a teacher or administrator can activate the run for future CAT publications. Activation updates the construct's active pointer transactionally and stores the former pointer for rollback. Published adaptive exams retain their calibration snapshot, so changing the active pointer does not alter sessions already published or completed. Rollback restores the immediately previous run only when it remains converged and has eligible items. Review, activation, and rollback events preserve the actor, action, revision or run IDs, timestamp, and optional note. A retired item should not be put back into production without a new content revision and calibration.

Migrations `app_026_psychometric_calibration_lifecycle.sql`, `app_027_psychometric_lifecycle_read_models.sql`, and `app_028_psychometric_retired_item_guard.sql` add the review audit tables, previous-run pointer, owner-scoped lifecycle procedures, read-model fields, and the terminal retired-revision guard. The Analytics service owns these tables and routines; Assessment reads approved calibration snapshots through its existing internal contract.
