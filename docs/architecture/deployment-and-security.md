# Deployment and Security Architecture

## Deployment Topology

```mermaid
flowchart TB
    User["Browser / Student / Teacher / Admin"] --> FE["Frontend Container\n(Nginx + React SPA :8080)"]
    FE -- "/api/*" --> GW["Nginx API Gateway (:8081)"]
    User -- "Direct API / Postman" --> GW

    subgraph InternalNetwork["examhub_internal (No public service ports)"]
        GW --> ID["Identity Service (:80)"]
        GW --> AS["Assessment Service (:80)"]
        GW --> AN["Analytics Service (:80)"]
        GW --> IN["Integrity Service (:80)"]
        ID --> DB[("MySQL 8.4 / MariaDB\nexamhub + examhub_logs")]
        AS --> DB
        AN --> DB
        IN --> DB
    end
```

## Security Controls Preserved & Hardened

1. **AES-256-GCM Field Encryption:**
   - Preserved in `ExamHub\SharedKernel\Security\AesGcmCrypto` + `EncryptedFieldDecoder`.
   - Split columns (`ciphertext`, `iv`, `tag`) and legacy `gcmv1:...` fallback compatibility remain intact.
   - `APP_ENCRYPTION_KEY` is never exposed to `examhub-frontend/` or gateway responses.
2. **Authentication & Session Revocation:**
   - HS256 JWTs signed with `APP_JWT_SECRET` are verified locally first (`0ms` fast-fail for invalid/expired tokens).
   - Active sessions in `sessions` (including logout revocation and idle timeout refresh) are verified via `HybridTokenSessionVerifier` calling Identity's `POST /internal/auth/introspect`.
3. **Internal Endpoint Protection:**
   - Nginx gateway explicitly blocks `/internal/*` and `/api/internal/*` with HTTP `403`.
   - Internal endpoints require `X-Internal-Service-Token` validated with constant-time `hash_equals()`.
   - Services never trust arbitrary client-supplied `X-User-Id` or `X-User-Role` headers.
4. **RBAC & Object-Level Authorization:**
   - Enforced at each microservice's `Router` (`roles` allowlist) and `Application` use cases (e.g., teachers can only modify their own classes/exams/accommodations; students only access their own attempts/results).
5. **Runtime & Transport Hardening:**
   - Pinned PHP `^8.5.12` (`RuntimePolicy::assertSupported`), UTC timezone enforcement, prepared stored-procedure statements (`RoutineGateway`), `CorsPolicy`, and `client_max_body_size 10m` at the Nginx gateway.
