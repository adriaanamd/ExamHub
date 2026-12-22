# Strangler-Style Microservices Migration Plan

## Phases

1. **Repository Rename & Baseline Verification:** Rename `frontend/` -> `examhub-frontend/` and `backend/` -> `examhub-backend/`, create `refactor/microservices`, establish baseline test report.
2. **Architecture Documentation & ADRs:** Document decomposition, shared-DB trade-off, gateway/REST contracts, DDD rules, ownership matrix, and API routing matrix.
3. **Shared Kernel & Contracts (`examhub-backend/packages/`):** Extract technical primitives (`shared-kernel`) and service contracts/ports/gateway catalog (`contracts`), plus DDD layer scanner.
4. **Integrity and Audit Service (`examhub-backend/services/integrity`):** Extract violations, violation cases, request/audit logs, retention, and admin log/violation read endpoints.
5. **Analytics and Reporting Service (`examhub-backend/services/analytics`):** Extract reports, question analytics, admin exams/results overviews, scoped data read models, and docs verification.
6. **Identity and Access Management Service (`examhub-backend/services/identity`):** Extract auth, sessions, profiles, admin users CRUD, core seed/reseed, and internal introspection/user endpoints.
7. **Assessment Management Service (`examhub-backend/services/assessment`):** Extract classes, enrollments, exams, accommodations, attempts, submissions, grading, and question telemetry.
8. **Nginx API Gateway (`examhub-backend/gateway`):** Implement prefix + regex + method-aware routing, CORS, correlation IDs, size limits, and internal route isolation.
9. **Docker & Local Orchestration:** Wire 4 PHP service images, Nginx gateway, MySQL, and frontend container in `docker-compose.yml` + XAMPP multi-service runner.
10. **Regression, Security, Resilience & Performance Testing:** Run unit, DDD architecture, contract, parity, compatibility, security, idempotency, failure isolation, and benchmark suites.
11. **Strangler Cutover & Cleanup:** Remove legacy `api/` and `examhub-backend/src/` once all parity and regression checks pass.
12. **Final Documentation:** Complete operational runbooks, rollback guide, diagrams, and technical debt register.
