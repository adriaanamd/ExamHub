# ExamHub PHP Microservices Backend

This backend is a coarse-grained, domain-driven microservices architecture running on **PHP 8.5.12+** (patched against CVE-2026-109618 / CVE-2026-109619), behind an Nginx API gateway (`examhub-backend/gateway/`), while preserving the existing MySQL/MariaDB database schemas, stored routines, and AES-256-GCM split-column encryption.

## Four Business Microservices (Modular DDD Layout)

Each microservice is organized internally into cohesive domain modules (`src/Modules/<ModuleName>/{Domain,Application,Infrastructure,Presentation}/`), plus `src/Shared/` (intra-service mappers/value objects) and `src/Bootstrap/` (composition root), verified by [MicroserviceDddBoundaryTest.php](tests/architecture/MicroserviceDddBoundaryTest.php):

1. **Identity & Access Management (`services/identity/`)** — Modules: `Auth`, `Users`, `Seed`. Registration, login, logout, JWT + persisted sessions, `/internal/auth/introspect`, `/internal/users/{id}`, profiles, admin user CRUD, and `/data/reseed`.
2. **Assessment Management (`services/assessment/`)** — Modules: `Classes`, `Exams`, `Accommodations`, `Results`. Classes, enrollments, exams, student accommodations, exam attempt start/submit, idempotency, grading, and question telemetry.
3. **Analytics & Reporting (`services/analytics/`)** — Modules: `Reports`, `Data`, `Docs`. Admin exams/results overviews, exam performance, pass/fail, question analytics (`/reports/question-analytics`), scoped data reads (`/data/summary`, `/data/all`), and `/docs/verify`.
4. **Integrity & Audit (`services/integrity/`)** — Modules: `Violations`, `Logging`, `AdminAudit`. Exam violations, violation cases, fail-open HTTP request/audit log ingestion (`/internal/logs/*`), log retention purge, and admin `/admin/logs` + `/admin/violations`.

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
