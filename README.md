# ExamHub

ExamHub is a containerized online examination platform refactored into a **domain-driven, coarse-grained four-microservice backend** behind an Nginx API gateway, paired with a React/TypeScript frontend and preserved MySQL/MariaDB database architecture.

## Repository Layout

- `examhub-frontend/` — React + TanStack Router + Vite + TypeScript SPA (Feature-Sliced Design)
- `examhub-backend/`
  - `gateway/` — Nginx API gateway (`nginx.conf`, `Dockerfile`, and local PHP multi-service router `local-router.php`)
  - `services/identity/` — Identity & Access Management (auth, JWT/sessions, profiles, user CRUD, reseed)
  - `services/assessment/` — Assessment Management (classes, enrollments, exams, accommodations, attempts, grading)
  - `services/analytics/` — Analytics & Reporting (reports, question analytics, admin overviews, scoped data, docs verify)
  - `services/integrity/` — Integrity & Audit (violations, violation cases, fail-open request/audit logs, retention)
  - `packages/shared-kernel/` — Shared technical primitives (`Config`, `Database`, `Security`, `Http`, `Events`, `Runtime`)
  - `packages/contracts/` — Canonical route catalog (`GatewayRouteCatalog`) and inter-service client adapters
  - `database/` — Preserved MySQL/MariaDB schemas, migrations (`app_001..008`, `logs_001..005`), and stored routines
  - `scripts/` — Database bootstrap, log retention, seed, and encryption repair CLI scripts
  - `infrastructure/` — Environment templates, IBM Cloud blueprint, and XAMPP local stack launcher
  - `tests/` — Architecture boundary, gateway parity, security, resilience, MariaDB compatibility, and live E2E suites
- `docs/` — ADRs (`docs/adr/`), bounded context map, database ownership matrix, routing matrix, runbooks, and benchmarks

## Local Docker

```bash
docker compose up --build -d
```

Local URLs:

- Frontend: `http://localhost:8080`
- API Gateway health: `http://localhost:8081/api/health`

## Local XAMPP & Verification

See [docs/architecture/local-development-and-testing.md](docs/architecture/local-development-and-testing.md) for XAMPP setup and running the full test suite:

```powershell
C:\xampp\php\php.exe examhub-backend/tests/run_all.php --with-db
npm --prefix examhub-frontend run test:architecture
```

## Documentation

- Architecture Decision Records: [docs/adr/001-four-service-decomposition.md](docs/adr/001-four-service-decomposition.md)
- Bounded Context & Dependencies: [docs/architecture/bounded-context-map.md](docs/architecture/bounded-context-map.md)
- Database Ownership Matrix: [docs/architecture/database-ownership-matrix.md](docs/architecture/database-ownership-matrix.md)
- API Routing Matrix: [docs/architecture/api-routing-matrix.md](docs/architecture/api-routing-matrix.md)
- Performance Comparison: [docs/architecture/performance-comparison.md](docs/architecture/performance-comparison.md)
- Backend & Security Guide: [examhub-backend/README.md](examhub-backend/README.md)
