# ADR-004: Internal Domain-Driven Layered Architecture

- **Status:** Accepted
- **Date:** 2026-12-22

## Context

In the prior modular monolith, some modules mixed `RoutineGateway`, `AesGcmCrypto`, and `ApiException` directly inside application services or controllers, and shared code included domain-specific mappers (`ExamMapper`) and observability services (`ExamViolationService`, `AdminLogReadService`).

## Decision

Each of the four microservices implements a strict inward-pointing four-layer DDD architecture:

1. **Domain (`src/Domain/`):**
   - Entities, aggregates, value objects, domain policies/services, repository interfaces, and domain events.
   - **Strict purity constraint:** Must NOT depend on HTTP (`Request`/`Response`), `PDO`, MySQL, `RoutineGateway`, `AppConfig`, `Env`, or external HTTP clients.
2. **Application (`src/Application/`):**
   - Use cases (commands/queries), application services, DTOs/mappers, validation, and output ports.
   - Depends only on Domain and `shared-kernel` / `contracts` ports/exceptions. Must NOT import `Infrastructure\` or `Presentation\`.
3. **Infrastructure (`src/Infrastructure/`):**
   - Stored-procedure `Routine*Repository` adapters, `RoutineGateway` persistence, encryption/decryption row adapters, and internal REST client adapters.
4. **Presentation (`src/Presentation/`):**
   - HTTP controllers, route registrars, request parsing, and response serialization. Must NOT import `Infrastructure\` directly.

`examhub-backend/packages/shared-kernel/` is restricted strictly to technical primitives (runtime check, env/config, PDO/RoutineGateway, AES-GCM crypto, JWT, password hashing, HTTP Request/Response/Router/CORS, HTTP client, value normalizer, UUID/grade helpers, domain event bus). Business logic and domain mappers live inside each microservice.

## Consequences

- **Positive:** Domain invariants (exam window/attempt limits, violation severity/outcomes, role/password rules) are unit-testable in isolation without MySQL or HTTP; automated architecture tests enforce inward dependency direction across all four services.
