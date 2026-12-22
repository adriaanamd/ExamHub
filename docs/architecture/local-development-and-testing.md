# Local Development and Testing Guide

## 1. Docker Compose (Full Stack)

```bash
docker compose up --build -d
```

- **Frontend:** `http://localhost:8080`
- **API Gateway:** `http://localhost:8081/api/health`
- **Database:** MySQL 8.4 initialized automatically from `examhub-backend/database/app_001..008.sql` and `logs_001..005.sql`
- Internal microservices (`identity`, `assessment`, `analytics`, `integrity`) are isolated on `examhub_internal` and not exposed directly on host ports.

## 2. XAMPP Local Development (Windows, PHP 8.5.14 + MariaDB)

1. Start MariaDB in XAMPP and bootstrap the schema:
   ```powershell
   C:\xampp\php\php.exe examhub-backend/scripts/bootstrap_database.php
   ```
2. Start all 4 microservices + local PHP gateway (`127.0.0.1:8081`):
   ```powershell
   powershell -ExecutionPolicy Bypass -File examhub-backend/infrastructure/xampp/start-local-stack.ps1
   ```
3. Run the frontend dev server (`examhub-frontend/`):
   ```powershell
   npm --prefix examhub-frontend run dev
   ```

## 3. Running Automated Tests

### Package & Microservice Suites

```powershell
C:\xampp\php\php.exe examhub-backend/packages/shared-kernel/tests/SharedKernelTest.php
C:\xampp\php\php.exe examhub-backend/packages/contracts/tests/ContractsTest.php
C:\xampp\php\php.exe examhub-backend/services/integrity/tests/run_all.php
C:\xampp\php\php.exe examhub-backend/services/analytics/tests/run_all.php
C:\xampp\php\php.exe examhub-backend/services/identity/tests/run_all.php
C:\xampp\php\php.exe examhub-backend/services/assessment/tests/run_all.php
```

### Architecture, Gateway, Security, Resilience & MariaDB Integration Suites

```powershell
C:\xampp\php\php.exe examhub-backend/tests/architecture/MicroserviceDddBoundaryTest.php
C:\xampp\php\php.exe examhub-backend/tests/GatewayAndInfraContractTest.php
C:\xampp\php\php.exe examhub-backend/tests/microservices/MicroserviceRouteParityTest.php
C:\xampp\php\php.exe examhub-backend/tests/microservices/SecurityAndAuthRegressionTest.php
C:\xampp\php\php.exe examhub-backend/tests/microservices/FailureIsolationTest.php
C:\xampp\php\php.exe examhub-backend/tests/microservices/DatabaseAndStoredProcCompatibilityTest.php
C:\xampp\php\php.exe examhub-backend/tests/microservices/LiveGatewayIntegrationAndBenchmarkTest.php
```

### Frontend Architecture & Build

```powershell
npm --prefix examhub-frontend run test:architecture
```
