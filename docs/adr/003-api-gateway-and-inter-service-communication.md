# ADR-003: Nginx API Gateway and Synchronous REST Inter-Service Communication

- **Status:** Accepted
- **Date:** 2026-12-22

## Context

The frontend (`examhub-frontend`) expects a single backend origin (`VITE_PHP_BASE_URL=/api`) with 45+ existing endpoints across `/api/auth`, `/api/users`, `/api/classes`, `/api/exams`, `/api/results`, `/api/reports`, `/api/admin`, `/api/data`, `/api/docs`, and `/api/health`. Several sub-paths share prefixes across different bounded contexts (e.g., `/api/exams/{id}/violations` belongs to Integrity while `/api/exams/{id}` belongs to Assessment; `/api/admin/logs` belongs to Integrity while `/api/admin/exams` belongs to Analytics; `POST /api/data/reseed` belongs to Identity while `GET /api/data/all` belongs to Analytics).

## Decision

1. **Nginx API Gateway (`examhub-backend/gateway/`):**
   - Expose a single public HTTP entry point routing `/api/*` using explicit path-aware and method-aware Nginx `location` rules.
   - Generate/propagate `X-Correlation-Id` / `X-Request-Id` headers, apply consistent CORS headers, enforce request size limits (`client_max_body_size`) and bounded upstream timeouts, and block external access to `/internal/*` endpoints.
   - Serve or aggregate `/api/health` and preserve all response payloads and HTTP status codes without modifying `examhub-frontend`.
2. **Inter-service REST contracts (`examhub-backend/packages/contracts`):**
   - **Authentication:** Services verify JWT signatures and expiration locally using `JwtService` (`0ms` fast-fail for invalid/expired tokens), then validate active session status via Identity's `POST /internal/auth/introspect` (authenticated with `X-Internal-Service-Token`, bounded timeouts, and configurable `AUTH_SESSION_MODE=rest|db` for standalone/single-DB testing).
   - **User lookup for Accommodations:** Assessment validates student role via Identity `GET /internal/users/{id}` (with local routine fallback when `IDENTITY_SERVICE_URL` is unset).
   - **Telemetry / Audit Logging:** Services emit noncritical request and audit logs via fail-open bounded-timeout REST to Integrity `POST /internal/logs/request` and `POST /internal/logs/audit` (or direct fail-open `LogDbConnection` fallback when `INTEGRITY_SERVICE_URL` is unset), preventing noncritical logging failures from breaking business requests.
   - **No external message broker:** In-process `DomainEventDispatcher` handles domain events without introducing Kafka, RabbitMQ, or Redis.

## Consequences

- **Positive:** Frontend remains unchanged; zero circular dependencies (Assessment -> Identity, Analytics -> Identity, Integrity -> Identity; all -> Integrity fail-open telemetry); internal endpoints cannot be spoofed by external clients.
- **Negative:** Adds one lightweight Nginx proxy hop; mitigated by keepalive upstreams and local JWT pre-verification.
