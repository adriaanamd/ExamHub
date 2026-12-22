# Bounded Context Map and Service Dependency Diagrams

## Bounded Context Map

```mermaid
flowchart LR
    GW["Nginx API Gateway\n(/api/* public entry)"]
    ID["Identity & Access Management\n(Auth, Sessions, Users, Profiles, Reseed)"]
    AS["Assessment Management\n(Classes, Enrollments, Exams, Accommodations, Attempts, Grading)"]
    AN["Analytics & Reporting\n(Reports, Admin Overviews, Data Read Models, Docs Verify)"]
    IN["Integrity & Audit\n(Violations, Violation Cases, Request/Audit Logs, Retention)"]
    DB[("Shared MySQL/MariaDB\nexamhub + examhub_logs")]

    GW --> ID
    GW --> AS
    GW --> AN
    GW --> IN

    AS -- "POST /internal/auth/introspect\nGET /internal/users/{id}" --> ID
    AN -- "POST /internal/auth/introspect" --> ID
    IN -- "POST /internal/auth/introspect" --> ID

    ID -. "fail-open POST /internal/logs/*" .-> IN
    AS -. "fail-open POST /internal/logs/*" .-> IN
    AN -. "fail-open POST /internal/logs/*" .-> IN

    ID --- DB
    AS --- DB
    AN --- DB
    IN --- DB
```

## Inter-Service Communication Flow (Request Lifecycle)

```mermaid
sequenceDiagram
    participant FE as ExamHub Frontend
    participant GW as Nginx API Gateway
    participant AS as Assessment Service
    participant ID as Identity Service
    participant IN as Integrity Service
    participant DB as MySQL/MariaDB

    FE->>GW: POST /api/results/start (Bearer JWT)
    GW->>GW: Generate X-Correlation-Id
    GW->>AS: Proxy /api/results/start + X-Correlation-Id + Authorization
    AS->>AS: Verify JWT signature & exp locally
    AS->>ID: POST /internal/auth/introspect (X-Internal-Service-Token, X-Correlation-Id)
    ID->>DB: CALL sp_auth_get_user_by_session & refresh idle TTL
    DB-->>ID: Active user row
    ID-->>AS: 200 { id, role, email, ... }
    AS->>DB: CALL sp_results_start_attempt(...)
    DB-->>AS: In-progress attempt row
    AS--)IN: Fail-open POST /internal/logs/audit + /internal/logs/request
    AS-->>GW: 201 Attempt JSON + X-Request-Id
    GW-->>FE: 201 Attempt JSON
```

## Dependency Direction Rules (No Cycles)

- **Identity**: Depends on no other business service at runtime (emits fail-open logs to Integrity).
- **Assessment**: Depends on Identity (token introspection, student role check) + fail-open logs to Integrity.
- **Analytics**: Depends on Identity (token introspection) + fail-open logs to Integrity.
- **Integrity**: Depends on Identity (token introspection).
- Notice there are **zero circular dependencies** in critical request paths.
