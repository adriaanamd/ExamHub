# Performance Comparison Report (Monolith vs. 4-Microservice Architecture)

## Test Environment

- **Host OS:** Windows (XAMPP PHP `8.5.14` built-in server + MariaDB `10.11.20`)
- **Methodology:** 10 sequential HTTP requests per representative endpoint against identical disposable MariaDB schemas (`app_001..008`, `logs_001..005`), measured via `hrtime(true)`.
- **Note on Local Gateway:** Benchmarks below ran through `examhub-backend/gateway/local-router.php` (single-threaded PHP built-in server with cURL proxy + REST `AUTH_SESSION_MODE=rest` + fail-open HTTP telemetry to Integrity). Production Docker uses compiled Nginx with `keepalive 16` upstreams and Apache multi-worker containers.

## Measured Latency Comparison

| Operation | Monolith Avg (ms) | Monolith p95 (ms) | Microservices + Gateway Avg (ms) | Microservices + Gateway p95 (ms) | Notes |
| --- | --- | --- | --- | --- | --- |
| `GET /api/health` | 36.69 | 50.01 | 6.21 | 15.79 | Gateway short-circuits health; avoids DB connect + hot-path seeding |
| `GET /api/users/profile` | 37.31 | 57.64 | 61.48 | 83.63 | +24 ms from local PHP gateway hop + fail-open telemetry POST |
| `GET /api/exams` | 47.76 | 60.54 | 73.04 | 99.38 | +25 ms from gateway hop + REST `/internal/auth/introspect` + telemetry |
| `GET /api/data/summary` | 38.67 | 54.93 | 75.23 | 93.63 | +36 ms from gateway hop + REST `/internal/auth/introspect` + telemetry |

## Key Performance Improvements & Trade-Offs

1. **Hot-Path Seeding & Retention Removed:** The monolith called `sp_users_get_all` (`SeedService::bootstrap()`) and `LogRetentionService::maybeRun()` inside normal HTTP requests. Both are now moved out of normal HTTP paths into CLI scripts (`bootstrap_database.php`, `purge_log_retention.php`).
2. **Fast-Fail Local JWT Verification:** Invalid or expired JWTs are rejected locally in `< 1 ms` without calling Identity or MySQL.
3. **Coarse-Grained Assessment Context:** Attempt start, accommodation merging, answer grading, and telemetry persistence remain inside Assessment Management with zero distributed transactions.
4. **Honest Distributed Hop Overhead:** Synchronous REST session introspection (`AUTH_SESSION_MODE=rest`) + PHP gateway hop adds ~24–36 ms on unpooled local Windows PHP built-in servers; when deployed behind Nginx `keepalive` or using `AUTH_SESSION_MODE=auto` with local session reads, that overhead shrinks substantially.
