# CI/CD Pipeline

ExamHub uses GitHub Actions workflows under `.github/workflows/` to verify frontend quality, backend microservices and stored procedures, the full 7-container Docker Compose stack, and continuous deployment.

## Workflows

| Workflow | File | Triggers | Purpose |
| --- | --- | --- | --- |
| Frontend CI | [frontend-ci.yml](../../.github/workflows/frontend-ci.yml) | `push` / `pull_request` on `master`, `main` | Runs `typecheck`, `test:architecture` (FSD boundaries & source-size checks), `build`, and all Playwright E2E specs (`test:e2e`). |
| Backend CI | [backend-ci.yml](../../.github/workflows/backend-ci.yml) | `push` / `pull_request` on `master`, `main` | Installs Composer dependencies across root, `packages/*`, and `services/*`, lints PHP files, and runs `php examhub-backend/tests/run_all.php --with-db` against MariaDB 11.4. |
| Dependency Audit | [dependency-audit.yml](../../.github/workflows/dependency-audit.yml) | `push` / `pull_request` on `master`, `main` | Runs blocking Composer lock-file audits, npm high-severity audits, and pip-audit for the numerical worker dependencies. |
| Docker Stack CI | [docker-ci.yml](../../.github/workflows/docker-ci.yml) | `push` / `pull_request` on `master`, `main` | Validates `docker-compose.yml`, builds all 7 containers, boots the stack, verifies gateway/frontend health, checks `/api/internal/*` 403 isolation, and smoke-tests login + `/api/data/summary`. |
| CD Publish & Deploy | [cd-deploy.yml](../../.github/workflows/cd-deploy.yml) | `push` on `master`, `main`, `v*` tags, `workflow_dispatch` | Publishes all 7 service/gateway/jobs/frontend images to GHCR (`ghcr.io/<owner>/examhub-<component>`) and optionally deploys to Render, IBM Cloud Code Engine, Vercel, and Netlify. |

## Optional Deployment Secrets

The CD workflow publishes images to GHCR using `GITHUB_TOKEN` with `packages: write`. External platform triggers are guarded and skipped when secrets are not set:

- **IBM Cloud Code Engine ([deploy-code-engine.ps1](../../examhub-backend/infrastructure/ibm-cloud/deploy-code-engine.ps1)):**
  - Secrets: `IBMCLOUD_API_KEY`, `IBMCLOUD_CE_PROJECT`
  - Variables: `IBMCLOUD_REGION` (default `us-south`), `IBMCLOUD_RESOURCE_GROUP` (default `Default`)
- **Netlify ([netlify.toml](../../netlify.toml)):**
  - Secrets: `NETLIFY_AUTH_TOKEN`, `NETLIFY_SITE_ID`
  - Variables: `VITE_PHP_BASE_URL`
- **Render (`render.yaml` services):**
  - `RENDER_DEPLOY_HOOK_GATEWAY`
  - `RENDER_DEPLOY_HOOK_IDENTITY`
  - `RENDER_DEPLOY_HOOK_ASSESSMENT`
  - `RENDER_DEPLOY_HOOK_ANALYTICS`
  - `RENDER_DEPLOY_HOOK_INTEGRITY`
- **Vercel (`examhub-frontend/vercel.json`):**
  - `VERCEL_TOKEN`
  - `VERCEL_ORG_ID`
  - `VERCEL_PROJECT_ID`

## Local Parity Commands

```bash
# Frontend
npm --prefix examhub-frontend run typecheck
npm --prefix examhub-frontend run test:architecture
npm --prefix examhub-frontend run build
npm --prefix examhub-frontend run test:e2e

# Backend (requires local MySQL/MariaDB on 127.0.0.1:3306)
php examhub-backend/tests/run_all.php --with-db

# Full Docker stack
docker compose up --build -d
```
