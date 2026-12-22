# ADR-002: Shared-Database Preservation and Logical Ownership

- **Status:** Accepted
- **Date:** 2026-12-22

## Context

ExamHub relies heavily on MySQL/MariaDB schemas (`examhub` and `examhub_logs`, or a single shared hosted database via `LOG_DB_NAME`), AES-256-GCM split-column encryption (`ciphertext`, `iv`, `tag` + legacy envelopes), and 40+ stored procedures implementing role-scoped queries, joins across `users`/`classes`/`exams`/`submissions`, and cross-schema read models in `examhub_logs`.

Splitting physical databases immediately would break existing stored routines, foreign keys, hosted Aiven deployments, and existing encrypted records.

## Decision

1. **Preserve the physical database architecture intact:**
   - Keep `examhub-backend/database/app_*.sql` and `logs_*.sql` unmodified.
   - Keep all tables, columns, foreign keys, indexes, constraints, encryption formats, and stored procedures untouched.
   - Continue using PDO + `RoutineGateway` (no ORM, no database-per-service split).
2. **Establish strict logical ownership at the application/service boundary:**
   - Each table and stored routine is assigned a single logical owning microservice (documented in `docs/architecture/database-ownership-matrix.md`).
   - Services must not mutate tables owned by another service except through documented legacy cross-domain stored routines (`sp_data_reset`, `sp_admin_*`, `sp_data_for_user`, `sp_admin_violation_dashboard`).
3. **Document as an intentional architectural trade-off:**
   - This refactor achieves independent deployability, clear DDD layering, and runtime isolation at the compute/service layer while intentionally deferring physical database decomposition to a future phase.

## Consequences

- **Positive:** 100% backward compatibility with existing XAMPP, Docker MySQL, and Aiven hosted deployments; zero data migration risk; preserves optimized SQL joins and stored routines.
- **Negative:** Services share a database failure domain and schema deployment lifecycle; future schema changes must be coordinated via `examhub-backend/database/` migrations.
