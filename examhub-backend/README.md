# ExamHub PHP Microservices Backend

This backend is a coarse-grained, domain-driven microservices architecture running on **PHP 8.5.12+** (patched against CVE-2026-109618 / CVE-2026-109619), behind an Nginx API gateway (`examhub-backend/gateway/`), while preserving the existing MySQL/MariaDB database schemas, stored routines, and AES-256-GCM split-column encryption.

## Four Business Microservices

Each microservice implements strict inward-pointing DDD layers (`Domain`, `Application`, `Infrastructure`, `Presentation`), verified by [MicroserviceDddBoundaryTest.php](tests/architecture/MicroserviceDddBoundaryTest.php):

1. **Identity & Access Management (`services/identity/`)** — Registration, login, logout, JWT + persisted sessions, `/internal/auth/introspect`, `/internal/users/{id}`, profiles, admin user CRUD, and `/data/reseed`.
2. **Assessment Management (`services/assessment/`)** — Classes, enrollments, exams, student accommodations, exam attempt start/submit, idempotency, grading, and question telemetry.
3. **Analytics & Reporting (`services/analytics/`)** — Admin exams/results overviews, exam performance, pass/fail, question analytics (`/reports/question-analytics`), scoped data reads (`/data/summary`, `/data/all`), and `/docs/verify`.
4. **Integrity & Audit (`services/integrity/`)** — Exam violations, violation cases, fail-open HTTP request/audit log ingestion (`/internal/logs/*`), log retention purge, and admin `/admin/logs` + `/admin/violations`.

## Database Preservation

- All existing tables, foreign keys, indexes, encryption formats, and stored procedures in `examhub-backend/database/` remain untouched.
- Logical ownership is documented in [docs/architecture/database-ownership-matrix.md](../docs/architecture/database-ownership-matrix.md).
- Hot-path auto-seeding and retention purging have been removed from HTTP requests and placed in CLI scripts (`scripts/bootstrap_database.php`, `scripts/purge_log_retention.php`).

## Verification

Run stateless unit, DDD boundary, gateway contract, parity, security, and failure-isolation tests:

```powershell
C:\xampp\php\php.exe examhub-backend/tests/run_all.php
```

Run everything including disposable MariaDB stored-procedure compatibility and live 4-service + gateway integration benchmarks:

```powershell
C:\xampp\php\php.exe examhub-backend/tests/run_all.php --with-db
```
