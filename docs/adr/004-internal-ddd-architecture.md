# ADR-004: Internal Modular-Monolith & Domain-Driven Layered Architecture

- **Status:** Accepted
- **Date:** 2026-12-22

## Context

In the prior modular monolith, some modules mixed `RoutineGateway`, `AesGcmCrypto`, and `ApiException` directly inside application services or controllers, and shared code included domain-specific mappers (`ExamMapper`) and observability services (`ExamViolationService`, `AdminLogReadService`). Additionally, inside each coarse-grained microservice, flattening all bounded submodules into single top-level `Domain/`, `Application/`, `Infrastructure/`, and `Presentation/` folders blurs domain cohesive boundaries.

## Decision

Each of the four microservices is organized internally as a **domain-driven modular monolith**, with every domain module owning its own strict inward-pointing four-layer DDD slice:

```text
services/<service>/src/
├── Bootstrap/                  # Composition root: *ApplicationFactory, ModuleRegistry, HealthController/HealthRoutes
├── Shared/                     # Intra-service framework-agnostic mappers/ports/VOs shared across modules (no HTTP/PDO)
└── Modules/
    └── <ModuleName>/
        ├── Domain/             # Entities, value objects, domain policies/calculators, repository interfaces, events
        ├── Application/        # Use cases / services, DTOs, validators
        ├── Infrastructure/     # Routine*Repository stored-procedure persistence adapters
        └── Presentation/       # Controllers and *Routes definitions
```

### Module Inventory per Service

1. **Identity (`services/identity/src/Modules/`):** `Auth`, `Users`, `Seed` (plus `Shared/{UserRole,AuthUser,UserPayloadMapper,IdentityRowMapper}`).
2. **Assessment (`services/assessment/src/Modules/`):** `Classes`, `Exams`, `Accommodations`, `Results` (plus `Shared/{AssessmentRowMapperInterface,AssessmentRowMapper}`).
3. **Analytics (`services/analytics/src/Modules/`):** `Reports`, `Data`, `Docs` (plus `Shared/AnalyticsRowMapper`).
4. **Integrity (`services/integrity/src/Modules/`):** `Violations`, `Logging`, `AdminAudit`.

### Dependency Rules (Enforced Automatedly)

1. **`Modules/<M>/Domain/`:** Must NOT depend on `Application`, `Infrastructure`, `Presentation`, `Bootstrap`, `PDO`, MySQL, `RoutineGateway`, `Config`, or HTTP.
2. **`Modules/<M>/Application/`:** May depend on its module's `Domain` (or another module's `Domain` interface / `Application` service port), `Shared/`, `contracts/`, and `shared-kernel` non-HTTP/non-DB-connection helpers. Must NOT import any `Infrastructure` or `Presentation` namespace.
3. **`Modules/<M>/Infrastructure/`:** Implements `Domain` repository interfaces using `RoutineGateway`; must NOT import any other module's `Infrastructure`, `Application`, or `Presentation`.
4. **`Modules/<M>/Presentation/`:** HTTP controllers and route registrars (`*Routes.php`); must NOT import `Infrastructure` or `Bootstrap`.
5. **`examhub-backend/packages/shared-kernel/`:** Restricted strictly to technical primitives (`Env`, `ServiceConfig`, `RoutineGateway`, AES-GCM crypto, JWT, password hashing, HTTP `Request`/`Response`/`Router`, CORS, HTTP client, value normalizer, UUID/grade helpers, domain event bus). Business logic and domain mappers live inside each microservice.

## Consequences

- **Positive:** Each domain module is independently cohesive and cleanly encapsulated inside its microservice; domain invariants (exam window/attempt limits, violation severity/outcomes, question analytics, role/password rules) are unit-testable without MySQL or HTTP; [MicroserviceDddBoundaryTest.php](../../examhub-backend/tests/architecture/MicroserviceDddBoundaryTest.php) automatically verifies both intra-module inward direction and zero cross-module `Infrastructure` coupling.
