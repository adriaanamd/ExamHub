# ExamHub Microservices Refactor — Preliminary Monolith Baseline

## 1. Repository & Runtime Overview

- **Frontend:** `examhub-frontend/` (React + TanStack Router + Vite + TypeScript, Feature-Sliced Design)
- **Backend (Legacy Modular Monolith):** `api/index.php` + `examhub-backend/src/` (Vanilla PHP 8.5+, zero external Composer runtime packages, custom PSR-4 autoloader)
- **Database:** MySQL 8.4 / MariaDB 10.11 (`examhub` primary schema + `examhub_logs` logging schema, with single-DB hosted compatibility via `LOG_DB_NAME`)
- **Pinned PHP Runtime:** `^8.5.12` (verified locally on XAMPP PHP `8.5.14` and MariaDB `10.11.20`)

## 2. Current Modular Monolith Composition

`api/index.php` acts as the single HTTP composition root:

1. Enforces `RuntimePolicy::assertSupported(PHP_VERSION)`.
2. Loads `Env` and `AppConfig` from `examhub-backend/.env`.
3. Applies `CorsPolicy` and handles `OPTIONS` preflight requests.
4. Opens `DbConnection` PDO and `RoutineGateway`, then constructs `BackendApplicationFactory::create()`.
5. **Hot-path anti-pattern identified:** Runs `SeedService::bootstrap()` (`sp_users_get_all`) and `LogRetentionService::maybeRun()` (`sp_log_retention_purge`) on every HTTP request lifecycle.
6. Dispatches the request through `Router::dispatch()`, authenticating bearer JWT + `sessions` table via `AuthService::authenticateFromToken()`.
7. Writes fail-open `request_logs` and `audit_logs` records to `LogDbConnection` (`examhub_logs`).

### Current Monolith Modules (10 Modules, 12 Route Registrars, 45 Routes)

| Module | Route File | Route Count | Primary Concerns |
| --- | --- | --- | --- |
| Health | `HealthRoutes.php` | 1 | `/health` liveness check |
| Auth | `AuthRoutes.php` | 3 | Register, login, logout |
| Users | `ProfileRoutes.php`, `UserRoutes.php` | 6 | Self profile + admin user CRUD |
| Classes | `ClassRoutes.php` | 8 | Classroom CRUD, join/leave, student enrollment |
| Exams | `ExamRoutes.php` | 9 | Exam CRUD + per-student accommodations |
| Violations | `ExamViolationRoutes.php` | 4 | Student violation logging, teacher/admin case review |
| Results | `ResultRoutes.php` | 4 | Attempt start, submit, student results, grading |
| Reports | `AdminRoutes.php`, `ReportRoutes.php` | 6 | Admin overviews, admin logs/violations, performance & pass/fail reports |
| Data | `DataRoutes.php` | 3 | Role-scoped aggregate data, summary, admin reseed |
| Docs | `DocsRoutes.php` | 1 | Admin endpoint verification (`/docs/verify`) |

## 3. Inter-Module & Cross-Domain Dependencies Identified

1. **`Users\ProfileService` -> `Auth\AuthService`:** `ProfileService` delegates directly to `AuthService::getProfile()` and `AuthService::updateProfile()` (both belong in Identity & Access Management).
2. **`Results\ResultService` -> `Exams\StudentExamAccommodationService`:** `ResultService::startAttempt()` calls `resolveExamPolicy()` and queries exam accessibility and attempt counts (both belong in Assessment Management).
3. **`Exams\StudentExamAccommodationService` -> `Users` & `Classes` routines:** Calls `sp_auth_get_user_by_id` to verify the student exists and has role `student`, and `sp_classes_get_by_id` to verify class enrollment.
4. **`Reports\AdminController` -> `Shared\Observability\AdminLogReadService`:** `/api/admin/logs` and `/api/admin/violations` live under `Reports` presentation while querying `examhub_logs` routines (`sp_admin_log_activity_read`, `sp_admin_violation_dashboard`). These belong in **Integrity and Audit**.
5. **`Reports\ReportService` -> `Data\DataService`:** `getQuestionAnalyticsReport()` depends on `DataService::getAllData()` plus `sp_submission_question_metrics_get_for_user`.
6. **Missing Route Parity with Frontend:** `examhub-frontend/src/entities/report/api/report-client.ts` calls `GET /reports/question-analytics`, and `ReportsController::getQuestionAnalytics()` exists, but `ReportRoutes.php` omitted registering `/reports/question-analytics`.
7. **Every authenticated route** depends on JWT verification + `sessions` table lookup (`sp_auth_get_user_by_session`) and **every HTTP request** emits `request_logs` and `audit_logs`.

## 4. Transactional Boundaries

- `sp_results_start_attempt`, `sp_results_submit_started_attempt`, `sp_results_grade_update`, `sp_submission_question_metrics_upsert` execute inside Assessment Management's boundary against `submissions` and `submission_question_metrics`.
- `sp_auth_register`, `sp_session_create`, `sp_session_revoke`, `sp_users_create`, `sp_users_update_admin`, `sp_users_update_profile` execute inside Identity's boundary against `users` and `sessions`.
- `sp_violation_create` and `sp_violation_case_upsert` execute inside Integrity & Audit's boundary against `examhub_logs`.

## 5. Regression Testing Baseline

Executed on PHP `8.5.14` (XAMPP) before refactoring:

- **Frontend Architecture Check (`npm --prefix examhub-frontend run test:architecture`):** PASSED (5/5 node tests, 0 FSD violations).
- **Backend Production Architecture Check (`ProductionArchitectureTest.php`):** PASSED.
- **Stateless PHP Unit/Contract Tests:** PASSED (41 test files passed when run cleanly with `< NUL` for stdin-reading CLI tests).
- **Pre-existing Failures (documented separately from refactor):**
  1. `RouteParityTest.php`: Expected `44` routes, found `45` (caused by earlier addition of `/data/summary` without updating the count).
  2. `TransportSecretBoundaryTest.php`: Referenced legacy `frontend/src/app/services/http/request.ts` moved during prior frontend FSD migration (`examhub-frontend/src/shared/api/request.ts`).
  3. `RequestAuthorizationHeaderTest.php` / `RequestInvalidJsonTest.php`: `Request::readRawBody()` reads `php://stdin` in CLI SAPI, which blocks if stdin is an open pipe rather than EOF (`< NUL`).
- **Environment-Dependent DB Tests (require `.env` + initialized MySQL/MariaDB):**
  - `AuthSessionIdleTimeoutTest.php`, `ResultAttemptFlowTest.php`, `ResultSubmissionValidationTest.php`, `StudentExamAccommodationServiceTest.php`, `UserServiceValidationTest.php`.
