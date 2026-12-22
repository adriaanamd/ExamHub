# IBM Cloud Code Engine + Netlify Deployment Guide

This guide documents the prepared deployment setup for hosting ExamHub's backend on **IBM Cloud Code Engine** and the frontend SPA on **Netlify**, paired with a managed MySQL/MariaDB database (IBM Cloud Databases for MySQL, Aiven for MySQL, etc.).

## Architecture Overview

- **Frontend (Netlify):** Static SPA built from `examhub-frontend/` (`dist/client`), configured via [netlify.toml](../../netlify.toml), [examhub-frontend/netlify.toml](../../examhub-frontend/netlify.toml), and [examhub-frontend/public/_redirects](../../examhub-frontend/public/_redirects).
- **Public API Gateway (`examhub-gateway`):** Public Code Engine app (`--visibility public`) running Nginx with dynamic upstream routing via [docker-entrypoint.sh](../../examhub-backend/gateway/docker-entrypoint.sh).
- **Private Microservices (4 Code Engine Apps, `--visibility project`):**
  - `examhub-identity` (`0.5` vCPU / `1G` RAM)
  - `examhub-assessment` (`1` vCPU / `2G` RAM)
  - `examhub-analytics` (`0.5` vCPU / `1G` RAM)
  - `examhub-integrity` (`0.5` vCPU / `1G` RAM)
- **Batch & Scheduled Jobs ([docker/jobs/Dockerfile](../../docker/jobs/Dockerfile)):**
  - `examhub-db-bootstrap` (`scripts/bootstrap_database.php`)
  - `examhub-db-seed` (`scripts/seed_core_accounts.php`)
  - `examhub-log-retention` (`scripts/purge_log_retention.php`, triggered daily at `00:00 UTC` via Code Engine cron subscription)

## 1. Local CLI Prerequisites (Already Installed)

- **IBM Cloud CLI (`ibmcloud`)** with plugins:
  - `code-engine` (`ce`)
  - `container-registry` (`cr`)
- **Netlify CLI (`netlify`)**

*(No local Docker daemon is required when deploying with `IBMCLOUD_IMAGE_MODE=ce-build`, because Code Engine builds all 6 backend/gateway/jobs images remotely in IBM Cloud.)*

## 2. Prepare IBM Cloud Environment Configuration

Once your IBM Cloud account and managed MySQL instance are ready:

1. Copy the template environment file:

   ```powershell
   Copy-Item examhub-backend\infrastructure\ibm-cloud\ibmcloud.env.example examhub-backend\infrastructure\ibm-cloud\ibmcloud.env
   ```

2. Edit `examhub-backend/infrastructure/ibm-cloud/ibmcloud.env` and set:
   - `IBMCLOUD_REGION`, `IBMCLOUD_RESOURCE_GROUP`, `IBMCLOUD_CE_PROJECT`
   - `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, `DB_PASS`, `DB_SSL_MODE=verify-ca`, `DB_SSL_CA=/etc/secrets/db-ca.pem`
   - `DB_SSL_CA_LOCAL_PATH` pointing to your downloaded MySQL CA `.pem` certificate (the deploy script uploads it as secret `examhub-db-ca` and mounts it at `/etc/secrets`)
   - Strong random secrets for `APP_JWT_SECRET`, `APP_ENCRYPTION_KEY` (`base64:...`), and `INTERNAL_SERVICE_TOKEN`
   - Seed credentials (`SEED_ADMIN_*`, `SEED_TEACHER_*`, `SEED_STUDENT_*`)

## 3. Deploy Backend to IBM Cloud Code Engine

1. Log in to IBM Cloud (standard or SSO):

   ```powershell
   ibmcloud login
   ```

2. Run the deployment script (including first-time database bootstrap and seed):

   ```powershell
   .\examhub-backend\infrastructure\ibm-cloud\deploy-code-engine.ps1 -BootstrapDb -SeedAccounts
   ```

3. Note the printed **Public Gateway URL**, for example:

   ```text
   https://examhub-gateway.<project-subdomain>.us-south.codeengine.appdomain.cloud
   ```

   Verify it responds at `<gateway-url>/api/health`.

## 4. Deploy Frontend to Netlify

### Option A: Netlify Git Integration (Recommended)

1. Connect the GitHub repository in Netlify.
   - If importing at the repo root, root [netlify.toml](../../netlify.toml) sets `base = "examhub-frontend"`, `command = "npm ci && npm run build"`, `publish = "dist/client"`.
   - If setting Base directory manually to `examhub-frontend`, [examhub-frontend/netlify.toml](../../examhub-frontend/netlify.toml) applies automatically.
2. In Netlify **Site configuration -> Environment variables**, set:

   ```env
   VITE_PHP_BASE_URL=https://examhub-gateway.<project-subdomain>.us-south.codeengine.appdomain.cloud/api
   ```

3. Trigger a deploy and note your Netlify site URL (e.g. `https://examhub-app.netlify.app`).

### Option B: Netlify CLI Deploy

```powershell
cd examhub-frontend
netlify login
netlify init
netlify env:set VITE_PHP_BASE_URL "https://examhub-gateway.<project-subdomain>.us-south.codeengine.appdomain.cloud/api"
npm ci
npm run build
netlify deploy --prod --dir=dist/client
```

## 5. Lock Down CORS on IBM Cloud

Once you have your live Netlify URL, update `CORS_ALLOWED_ORIGINS` in `examhub-backend/infrastructure/ibm-cloud/ibmcloud.env`:

```env
CORS_ALLOW_ALL=false
CORS_ALLOWED_ORIGINS=https://your-examhub-site.netlify.app
```

Then re-run the deployment script (or update the ConfigMap directly) so the 4 private services accept requests from your Netlify origin:

```powershell
.\examhub-backend\infrastructure\ibm-cloud\deploy-code-engine.ps1
```
