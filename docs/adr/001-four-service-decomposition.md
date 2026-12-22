# ADR-001: Coarse-Grained Four-Service Microservices Decomposition

- **Status:** Accepted
- **Date:** 2026-12-22

## Context

ExamHub is currently a vanilla PHP 8.5 modular monolith with 10 feature modules (`Auth`, `Users`, `Classes`, `Exams`, `Results`, `Reports`, `Data`, `Docs`, `Violations`, `Health`). Splitting each module into 10 tiny services would introduce excessive network chatter, distributed transactions inside tightly coupled exam attempt/grading flows, and operational overhead.

## Decision

Decompose the backend into **exactly four coarse-grained, domain-driven business microservices**:

1. **Identity and Access Management (`examhub-backend/services/identity`)**
   - Absorbs `Auth`, `Users` (user CRUD & profile), and core account seeding/reseed orchestration (`POST /api/data/reseed`).
   - Owns authentication, JWT issuance/validation, session lifecycle, RBAC, and profile management.
2. **Assessment Management (`examhub-backend/services/assessment`)**
   - Absorbs `Classes`, `Exams` (including `StudentExamAccommodationService`), and `Results` (attempts, submissions, grading, question telemetry).
   - Keeps attempt start, deadline enforcement, submission grading, and accommodation resolution inside one transactional bounded context.
3. **Analytics and Reporting (`examhub-backend/services/analytics`)**
   - Absorbs `Reports` (excluding `admin/logs` and `admin/violations`), `Data` read models (`/data/all`, `/data/summary`), and `Docs` (`/docs/verify`).
   - Preserves role-scoped stored routines and read-model aggregations without duplicating authoritative assessment data.
4. **Integrity and Audit (`examhub-backend/services/integrity`)**
   - Absorbs `Violations`, `AdminLogReadService` (`/admin/logs`, `/admin/violations`), `RequestLogService`, `AuditLogService`, and `LogRetentionService`.
   - Owns anti-cheating violations, case reviews, HTTP/audit trail ingestion, and log retention purging.

## Consequences

- **Positive:** Zero distributed transactions for exam attempt start/submit/grading; minimal inter-service calls; clear bounded contexts aligned with team ownership and scaling profiles (Assessment scales for exam spikes; Integrity isolates log/violation writes).
- **Negative:** Internal service-to-service boundaries (e.g., token session validation, student existence check for accommodations, centralized audit ingestion) must be explicitly governed by versioned contracts in `examhub-backend/packages/contracts`.
