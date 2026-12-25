# API Gateway Routing Matrix & Compatibility Analysis

## Complete Public Endpoint Routing Table (64 Public Routes)

| Method | Public Path | Target Service | Auth / Roles | Gateway Routing Rule |
| --- | --- | --- | --- | --- |
| `GET` | `/api/health` | **Gateway / Identity** | Public | Exact `location = /api/health` |
| `POST` | `/api/auth/register` | **Identity** | Public | Prefix `/api/auth/` |
| `POST` | `/api/auth/login` | **Identity** | Public | Prefix `/api/auth/` |
| `DELETE` | `/api/auth/logout` | **Identity** | Authenticated | Prefix `/api/auth/` |
| `GET` | `/api/users/profile` | **Identity** | Authenticated | Prefix `/api/users` |
| `PUT` | `/api/users/profile` | **Identity** | Authenticated | Prefix `/api/users` |
| `GET` | `/api/users` | **Identity** | `admin` | Prefix `/api/users` |
| `POST` | `/api/users` | **Identity** | `admin` | Prefix `/api/users` |
| `PUT` | `/api/users/{id}` | **Identity** | `admin` | Prefix `/api/users` |
| `DELETE` | `/api/users/{id}` | **Identity** | `admin` | Prefix `/api/users` |
| `POST` | `/api/data/reseed` | **Identity** | `admin` | Exact `location = /api/data/reseed` |
| `GET` | `/api/classes` | **Assessment** | Authenticated | Prefix `/api/classes` |
| `POST` | `/api/classes` | **Assessment** | `admin, teacher` | Prefix `/api/classes` |
| `PUT` | `/api/classes/{id}` | **Assessment** | `admin, teacher` | Prefix `/api/classes` |
| `DELETE` | `/api/classes/{id}` | **Assessment** | `admin, teacher` | Prefix `/api/classes` |
| `POST` | `/api/classes/join` | **Assessment** | `student` | Prefix `/api/classes` |
| `POST` | `/api/classes/{id}/leave` | **Assessment** | Authenticated | Prefix `/api/classes` |
| `POST` | `/api/classes/{id}/enroll` | **Assessment** | `admin, teacher` | Prefix `/api/classes` |
| `DELETE` | `/api/classes/{id}/students/{studentId}` | **Assessment** | `admin, teacher` | Prefix `/api/classes` |
| `GET` | `/api/exams` | **Assessment** | Authenticated | Prefix `/api/exams` (lower priority than violation regex) |
| `POST` | `/api/exams` | **Assessment** | `admin, teacher` | Prefix `/api/exams` |
| `GET` | `/api/exams/{id}` | **Assessment** | Authenticated | Prefix `/api/exams` |
| `PUT` | `/api/exams/{id}` | **Assessment** | `admin, teacher` | Prefix `/api/exams` |
| `DELETE` | `/api/exams/{id}` | **Assessment** | `admin, teacher` | Prefix `/api/exams` |
| `GET` | `/api/exams/{id}/accommodations` | **Assessment** | `admin, teacher` | Prefix `/api/exams` |
| `GET` | `/api/exams/{id}/accommodations/{studentId}` | **Assessment** | `admin, teacher` | Prefix `/api/exams` |
| `PUT` | `/api/exams/{id}/accommodations/{studentId}` | **Assessment** | `admin, teacher` | Prefix `/api/exams` |
| `DELETE` | `/api/exams/{id}/accommodations/{studentId}` | **Assessment** | `admin, teacher` | Prefix `/api/exams` |
| `POST` | `/api/results/start` | **Assessment** | `student` | Prefix `/api/results` |
| `POST` | `/api/results/submit` | **Assessment** | `student` | Prefix `/api/results` |
| `GET` | `/api/results/student/{id}` | **Assessment** | Authenticated | Prefix `/api/results` |
| `PUT` | `/api/results/{id}/grade` | **Assessment** | `admin, teacher` | Prefix `/api/results` |
| `GET` | `/api/exams/{id}/adaptive-config` | **Assessment** | `admin, teacher` | Prefix `/api/exams` |
| `PUT` | `/api/exams/{id}/adaptive-config` | **Assessment** | `admin, teacher` | Prefix `/api/exams` |
| `POST` | `/api/exams/{id}/adaptive-config/publish` | **Assessment** | `admin, teacher` | Prefix `/api/exams` |
| `GET` | `/api/adaptive-exams` | **Assessment** | `student` | Prefix `/api/adaptive-exams` |
| `POST` | `/api/adaptive-sessions/start` | **Assessment** | `student` | Prefix `/api/adaptive-sessions` |
| `GET` | `/api/adaptive-sessions/{id}/next` | **Assessment** | `student` | Prefix `/api/adaptive-sessions` |
| `POST` | `/api/adaptive-sessions/{id}/responses` | **Assessment** | `student` | Prefix `/api/adaptive-sessions` |
| `POST` | `/api/exams/{id}/adaptive-results/release` | **Assessment** | `admin, teacher` | Prefix `/api/exams` |
| `GET` | `/api/admin/exams` | **Analytics** | `admin` | Exact/prefix `/api/admin/exams` |
| `GET` | `/api/admin/results` | **Analytics** | `admin` | Exact/prefix `/api/admin/results` |
| `GET` | `/api/reports/exam-performance` | **Analytics** | `admin, teacher` | Prefix `/api/reports` |
| `GET` | `/api/reports/pass-fail` | **Analytics** | `admin, teacher` | Prefix `/api/reports` |
| `GET` | `/api/reports/question-analytics` | **Analytics** | `admin, teacher` | Prefix `/api/reports` *(restored to match frontend)* |
| `GET` | `/api/data/summary` | **Analytics** | Authenticated | Prefix `/api/data` |
| `GET` | `/api/data/all` | **Analytics** | Authenticated | Prefix `/api/data` |
| `GET` | `/api/docs/verify` | **Analytics** | `admin` | Prefix `/api/docs` |
| `GET` | `/api/psychometrics/constructs` | **Analytics** | `admin, teacher` | Prefix `/api/psychometrics` |
| `POST` | `/api/psychometrics/constructs` | **Analytics** | `admin, teacher` | Prefix `/api/psychometrics` |
| `GET` | `/api/psychometrics/constructs/{id}/items` | **Analytics** | `admin, teacher` | Prefix `/api/psychometrics` |
| `GET` | `/api/psychometrics/exams/{id}/classical` | **Analytics** | `admin, teacher` | Prefix `/api/psychometrics` |
| `GET` | `/api/psychometrics/exams/{id}/adaptive-results` | **Analytics** | `admin, teacher` | Prefix `/api/psychometrics` |
| `POST` | `/api/psychometrics/constructs/{id}/calibrations` | **Analytics** | `admin, teacher` | Prefix `/api/psychometrics` |
| `GET` | `/api/psychometrics/calibrations/{id}` | **Analytics** | `admin, teacher` | Prefix `/api/psychometrics` |
| `PATCH` | `/api/psychometrics/calibrations/{id}/items/{itemId}/lifecycle` | **Analytics** | `admin, teacher` | Prefix `/api/psychometrics` |
| `POST` | `/api/psychometrics/calibrations/{id}/activate` | **Analytics** | `admin, teacher` | Prefix `/api/psychometrics` |
| `POST` | `/api/psychometrics/constructs/{id}/calibrations/rollback` | **Analytics** | `admin, teacher` | Prefix `/api/psychometrics` |
| `POST` | `/api/exams/{id}/violations` | **Integrity** | `student` | Regex `^/api/exams/[^/]+/violations/?$` |
| `GET` | `/api/exams/{id}/violations` | **Integrity** | `teacher, admin` | Regex `^/api/exams/[^/]+/violations/?$` |
| `GET` | `/api/exams/{id}/violation-cases` | **Integrity** | `teacher, admin` | Regex `^/api/exams/[^/]+/violation-cases(/.*)?$` |
| `PUT` | `/api/exams/{id}/violation-cases/{studentId}` | **Integrity** | `teacher, admin` | Regex `^/api/exams/[^/]+/violation-cases(/.*)?$` |
| `GET` | `/api/admin/logs` | **Integrity** | `admin` | Exact `location = /api/admin/logs` |
| `GET` | `/api/admin/violations` | **Integrity** | `admin` | Exact `location = /api/admin/violations` |

## Potential Breaking Changes & Mitigations

1. **Shared Prefix Collisions (`/api/exams/*`, `/api/admin/*`, `/api/data/*`):**
   - *Mitigation:* Nginx uses exact (`=`) and high-precedence regex (`~`) locations for `/api/exams/{id}/violations`, `/api/exams/{id}/violation-cases`, `/api/admin/logs`, `/api/admin/violations`, and `/api/data/reseed` before falling back to prefix locations.
2. **Apache `Authorization` Header Stripping:**
   - *Mitigation:* Gateway explicitly forwards `Authorization`, `X-Correlation-Id`, `X-Request-Id`, and `X-Forwarded-*` headers; Apache/PHP services continue supporting `HTTP_AUTHORIZATION` and `REDIRECT_HTTP_AUTHORIZATION`.
3. **Missing `/api/reports/question-analytics` Route in Monolith:**
   - *Mitigation:* Restored in Analytics service (`ReportsController` + `ReportRoutes`) so `examhub-frontend/src/entities/report/api/report-client.ts` works end-to-end.
4. **Hot-path `SeedService::bootstrap()` Removal:**
   - *Mitigation:* Database seeding runs via `composer bootstrap-database` / container startup entrypoint / `POST /api/data/reseed` instead of running `sp_users_get_all` on every HTTP request.
5. **Internal Endpoint Spoofing:**
   - *Mitigation:* Gateway blocks `/internal/*` (returns 404/403) and services require `X-Internal-Service-Token` verified via `hash_equals()` for internal REST calls; services never trust arbitrary client `X-User-Id` / `X-User-Role` headers.
