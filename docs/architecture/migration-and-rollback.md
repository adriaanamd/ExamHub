# Migration and Rollback Procedures

## Incremental Strangler Migration Summary

1. Renamed `frontend/` -> `examhub-frontend/` and `backend/` -> `examhub-backend/` while keeping `examhub-backend/database/` and SQL routines untouched.
2. Extracted `shared-kernel` and `contracts` packages without business logic bloat.
3. Extracted the four bounded contexts in order of decreasing independence:
   - **Integrity & Audit** (`examhub-backend/services/integrity`)
   - **Analytics & Reporting** (`examhub-backend/services/analytics`)
   - **Identity & Access Management** (`examhub-backend/services/identity`)
   - **Assessment Management** (`examhub-backend/services/assessment`)
4. Placed Nginx API Gateway (`examhub-backend/gateway/nginx.conf`) in front of all four services on `/api/*`.
5. Verified full parity against disposable MariaDB databases and live multi-service HTTP orchestration before removing the legacy monolith (`api/` and `examhub-backend/src/`).

## Database Safety Guarantees

- Zero tables, columns, indexes, foreign keys, or stored procedures were altered or dropped.
- Existing `examhub` and `examhub_logs` (or single-DB Aiven deployments) remain 100% compatible.
- `SeedService::bootstrap()` and `LogRetentionService` were moved off the hot HTTP path into explicit CLI / cron / admin triggers.

## Rollback Procedure

Because the database schema and encrypted record formats are unchanged:

1. **Instant Code Rollback:** Check out the pre-cutover tag/commit before legacy monolith removal (or `master`), redeploy `docker/backend/Dockerfile` + `api/`, and point frontend `/api` back to the monolith container.
2. **Zero Data Rollback Required:** All records written by the 4 microservices use the exact same tables, columns, stored procedures, and AES-256-GCM split formats, so the monolith can immediately read and serve data created while microservices were active.
