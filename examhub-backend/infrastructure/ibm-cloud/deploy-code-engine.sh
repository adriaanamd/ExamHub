#!/usr/bin/env bash
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
REPO_ROOT="$(cd "$SCRIPT_DIR/../../.." && pwd)"
ENV_FILE="${1:-$SCRIPT_DIR/ibmcloud.env}"
BOOTSTRAP_DB="${BOOTSTRAP_DB:-false}"
SEED_ACCOUNTS="${SEED_ACCOUNTS:-false}"

if [ -f "$ENV_FILE" ]; then
  set -a
  # shellcheck disable=SC1090
  source "$ENV_FILE"
  set +a
fi

command -v ibmcloud >/dev/null 2>&1 || { echo "ibmcloud CLI is required" >&2; exit 1; }
ibmcloud account show >/dev/null 2>&1 || { echo "Not logged in to IBM Cloud. Run 'ibmcloud login' first." >&2; exit 1; }

REGION="${IBMCLOUD_REGION:-us-south}"
RESOURCE_GROUP="${IBMCLOUD_RESOURCE_GROUP:-Default}"
PROJECT="${IBMCLOUD_CE_PROJECT:-examhub}"
IMAGE_MODE="${IBMCLOUD_IMAGE_MODE:-ce-build}"
CR_SERVER="${IBMCLOUD_CR_SERVER:-us.icr.io}"
CR_NAMESPACE="${IBMCLOUD_CR_NAMESPACE:-examhub}"
REGISTRY_SECRET="${IBMCLOUD_REGISTRY_SECRET:-examhub-icr-secret}"
IMAGE_TAG="${IBMCLOUD_IMAGE_TAG:-latest}"
GHCR_OWNER="$(echo "${GHCR_OWNER:-}" | tr '[:upper:]' '[:lower:]')"
MIN_SCALE="${CE_MIN_SCALE:-0}"
MAX_SCALE="${CE_MAX_SCALE:-3}"

ibmcloud target -r "$REGION" -g "$RESOURCE_GROUP"

if ! ibmcloud ce project get --name "$PROJECT" >/dev/null 2>&1; then
  ibmcloud ce project create --name "$PROJECT"
else
  ibmcloud ce project select --name "$PROJECT"
fi

CE_NAMESPACE="$(ibmcloud ce project get --name "$PROJECT" --output json | node -e 'const fs=require("fs");const d=JSON.parse(fs.readFileSync(0,"utf8"));console.log(d.namespace||"");')"
[ -n "$CE_NAMESPACE" ] || { echo "Unable to resolve Code Engine project namespace" >&2; exit 1; }

resolve_image() {
  local component="$1"
  if [ "$IMAGE_MODE" = "ghcr" ]; then
    [ -n "$GHCR_OWNER" ] || { echo "GHCR_OWNER is required when IBMCLOUD_IMAGE_MODE=ghcr" >&2; exit 1; }
    echo "ghcr.io/${GHCR_OWNER}/examhub-${component}:${IMAGE_TAG}"
  else
    echo "${CR_SERVER}/${CR_NAMESPACE}/examhub-${component}:${IMAGE_TAG}"
  fi
}

REGISTRY_ARGS=()
if [ "$IMAGE_MODE" = "ce-build" ]; then
  ibmcloud cr region-set "$REGION" >/dev/null
  if ! ibmcloud cr namespaces --output json | node -e 'const fs=require("fs");const n=JSON.parse(fs.readFileSync(0,"utf8"));process.exit(n.includes(process.argv[1])?0:1);' "$CR_NAMESPACE"; then
    ibmcloud cr namespace-add "$CR_NAMESPACE"
  fi
  if ! ibmcloud ce registry get --name "$REGISTRY_SECRET" >/dev/null 2>&1; then
    APIKEY="$(ibmcloud iam api-key-create "examhub-ce-icr-$(date +%s)" -d "Code Engine ICR pull/push" --output json | node -e 'const fs=require("fs");console.log(JSON.parse(fs.readFileSync(0,"utf8")).apikey);')"
    ibmcloud ce registry create --name "$REGISTRY_SECRET" --server "$CR_SERVER" --username iamapikey --password "$APIKEY"
  fi
  REGISTRY_ARGS=(--registry-secret "$REGISTRY_SECRET")

  build_and_run() {
    local name="$1" dockerfile="$2"
    local img; img="$(resolve_image "$name")"
    if ! ibmcloud ce build get --name "build-examhub-${name}" >/dev/null 2>&1; then
      ibmcloud ce build create --name "build-examhub-${name}" --build-type local --image "$img" --registry-secret "$REGISTRY_SECRET" --dockerfile "$dockerfile"
    else
      ibmcloud ce build update --name "build-examhub-${name}" --build-type local --image "$img" --registry-secret "$REGISTRY_SECRET" --dockerfile "$dockerfile"
    fi
    ibmcloud ce buildrun submit --build "build-examhub-${name}" --source "$REPO_ROOT" --wait
  }

  build_and_run jobs "docker/jobs/Dockerfile"
  build_and_run identity "examhub-backend/services/identity/Dockerfile"
  build_and_run assessment "examhub-backend/services/assessment/Dockerfile"
  build_and_run analytics "examhub-backend/services/analytics/Dockerfile"
  build_and_run integrity "examhub-backend/services/integrity/Dockerfile"
  build_and_run gateway "examhub-backend/gateway/Dockerfile"
fi

IDENTITY_URL="http://examhub-identity.${CE_NAMESPACE}.svc.cluster.local"
ASSESSMENT_URL="http://examhub-assessment.${CE_NAMESPACE}.svc.cluster.local"
ANALYTICS_URL="http://examhub-analytics.${CE_NAMESPACE}.svc.cluster.local"
INTEGRITY_URL="http://examhub-integrity.${CE_NAMESPACE}.svc.cluster.local"

CM_ARGS=(
  --from-literal "DB_HOST=${DB_HOST:?}"
  --from-literal "DB_PORT=${DB_PORT:-3306}"
  --from-literal "DB_NAME=${DB_NAME:-examhub}"
  --from-literal "DB_SSL_MODE=${DB_SSL_MODE:-}"
  --from-literal "DB_SSL_CA=${DB_SSL_CA:-}"
  --from-literal "LOG_DB_HOST=${LOG_DB_HOST:-$DB_HOST}"
  --from-literal "LOG_DB_PORT=${LOG_DB_PORT:-${DB_PORT:-3306}}"
  --from-literal "LOG_DB_NAME=${LOG_DB_NAME:-examhub_logs}"
  --from-literal "LOG_DB_SSL_MODE=${LOG_DB_SSL_MODE:-${DB_SSL_MODE:-}}"
  --from-literal "LOG_DB_SSL_CA=${LOG_DB_SSL_CA:-${DB_SSL_CA:-}}"
  --from-literal "LOG_RETENTION_DAYS=${LOG_RETENTION_DAYS:-90}"
  --from-literal "AUTH_TOKEN_TTL_SECONDS=${AUTH_TOKEN_TTL_SECONDS:-28800}"
  --from-literal "AUTH_SESSION_IDLE_TTL_SECONDS=${AUTH_SESSION_IDLE_TTL_SECONDS:-1200}"
  --from-literal "AUTH_SESSION_MODE=${AUTH_SESSION_MODE:-rest}"
  --from-literal "CORS_ALLOW_ALL=${CORS_ALLOW_ALL:-false}"
  --from-literal "CORS_ALLOWED_ORIGINS=${CORS_ALLOWED_ORIGINS:-}"
  --from-literal "IDENTITY_SERVICE_URL=$IDENTITY_URL"
  --from-literal "ASSESSMENT_SERVICE_URL=$ASSESSMENT_URL"
  --from-literal "ANALYTICS_SERVICE_URL=$ANALYTICS_URL"
  --from-literal "INTEGRITY_SERVICE_URL=$INTEGRITY_URL"
)
if ibmcloud ce configmap get --name examhub-runtime-config >/dev/null 2>&1; then
  ibmcloud ce configmap update --name examhub-runtime-config "${CM_ARGS[@]}"
else
  ibmcloud ce configmap create --name examhub-runtime-config "${CM_ARGS[@]}"
fi

SEC_ARGS=(
  --from-literal "DB_USER=${DB_USER:?}"
  --from-literal "DB_PASS=${DB_PASS:-}"
  --from-literal "LOG_DB_USER=${LOG_DB_USER:-$DB_USER}"
  --from-literal "LOG_DB_PASS=${LOG_DB_PASS:-${DB_PASS:-}}"
  --from-literal "APP_JWT_SECRET=${APP_JWT_SECRET:?}"
  --from-literal "APP_ENCRYPTION_KEY=${APP_ENCRYPTION_KEY:?}"
  --from-literal "INTERNAL_SERVICE_TOKEN=${INTERNAL_SERVICE_TOKEN:?}"
  --from-literal "SEED_ADMIN_NAME=${SEED_ADMIN_NAME:-System Administrator}"
  --from-literal "SEED_ADMIN_EMAIL=${SEED_ADMIN_EMAIL:-}"
  --from-literal "SEED_ADMIN_PASSWORD=${SEED_ADMIN_PASSWORD:-}"
  --from-literal "SEED_ADMIN_DEPARTMENT=${SEED_ADMIN_DEPARTMENT:-Administration}"
  --from-literal "SEED_TEACHER_NAME=${SEED_TEACHER_NAME:-Seed Teacher}"
  --from-literal "SEED_TEACHER_EMAIL=${SEED_TEACHER_EMAIL:-}"
  --from-literal "SEED_TEACHER_PASSWORD=${SEED_TEACHER_PASSWORD:-}"
  --from-literal "SEED_TEACHER_DEPARTMENT=${SEED_TEACHER_DEPARTMENT:-Education}"
  --from-literal "SEED_STUDENT_NAME=${SEED_STUDENT_NAME:-Seed Student}"
  --from-literal "SEED_STUDENT_EMAIL=${SEED_STUDENT_EMAIL:-}"
  --from-literal "SEED_STUDENT_PASSWORD=${SEED_STUDENT_PASSWORD:-}"
  --from-literal "SEED_STUDENT_DEPARTMENT=${SEED_STUDENT_DEPARTMENT:-General Studies}"
)
if ibmcloud ce secret get --name examhub-runtime-secrets >/dev/null 2>&1; then
  ibmcloud ce secret update --name examhub-runtime-secrets "${SEC_ARGS[@]}"
else
  ibmcloud ce secret create --name examhub-runtime-secrets "${SEC_ARGS[@]}"
fi

MOUNT_CA_ARGS=()
if [ -n "${DB_SSL_CA_LOCAL_PATH:-}" ]; then
  CA_FILE="$(basename "${DB_SSL_CA:-/etc/secrets/db-ca.pem}")"
  if ibmcloud ce secret get --name examhub-db-ca >/dev/null 2>&1; then
    ibmcloud ce secret update --name examhub-db-ca --from-file "${CA_FILE}=${DB_SSL_CA_LOCAL_PATH}"
  else
    ibmcloud ce secret create --name examhub-db-ca --from-file "${CA_FILE}=${DB_SSL_CA_LOCAL_PATH}"
  fi
  MOUNT_CA_ARGS=(--mount-secret "/etc/secrets=examhub-db-ca")
fi

upsert_job() {
  local name="$1" script="$2" max_jobs="${3:-}" img; img="$(resolve_image jobs)"
  local cpu="0.25" memory="0.5G"
  if [ -n "$max_jobs" ]; then
    cpu="1" memory="1G"
  fi
  local args=(--image "$img" --cpu "$cpu" --memory "$memory" --command php --argument "$script" --env-from-configmap examhub-runtime-config --env-from-secret examhub-runtime-secrets "${REGISTRY_ARGS[@]}" "${MOUNT_CA_ARGS[@]}")
  if [ -n "$max_jobs" ]; then args+=(--argument "$max_jobs" --maxexecutiontime 4200); fi
  if ibmcloud ce job get --name "$name" >/dev/null 2>&1; then
    ibmcloud ce job update --name "$name" "${args[@]}"
  else
    ibmcloud ce job create --name "$name" "${args[@]}"
  fi
}

upsert_job "examhub-db-bootstrap" "/var/www/html/scripts/bootstrap_database.php"
upsert_job "examhub-db-seed" "/var/www/html/scripts/seed_core_accounts.php"
upsert_job "examhub-log-retention" "/var/www/html/scripts/purge_log_retention.php"
upsert_job "examhub-psychometric-calibration" "/var/www/html/scripts/process_psychometric_calibrations.php" "5"

if ibmcloud ce sub cron get --name examhub-log-retention-daily >/dev/null 2>&1; then
  ibmcloud ce sub cron update --name examhub-log-retention-daily --destination examhub-log-retention --destination-type job --schedule "0 0 * * *" --time-zone UTC
else
  ibmcloud ce sub cron create --name examhub-log-retention-daily --destination examhub-log-retention --destination-type job --schedule "0 0 * * *" --time-zone UTC
fi

if ibmcloud ce sub cron get --name examhub-psychometric-calibration-every-minute >/dev/null 2>&1; then
  ibmcloud ce sub cron update --name examhub-psychometric-calibration-every-minute --destination examhub-psychometric-calibration --destination-type job --schedule "* * * * *" --time-zone UTC
else
  ibmcloud ce sub cron create --name examhub-psychometric-calibration-every-minute --destination examhub-psychometric-calibration --destination-type job --schedule "* * * * *" --time-zone UTC
fi

[ "$BOOTSTRAP_DB" = "true" ] && ibmcloud ce jobrun submit --job examhub-db-bootstrap --wait
[ "$SEED_ACCOUNTS" = "true" ] && ibmcloud ce jobrun submit --job examhub-db-seed --wait

upsert_app() {
  local name="$1" img="$2" cpu="$3" mem="$4" vis="$5" health="$6"; shift 6
  local args=(--image "$img" --port 80 --cpu "$cpu" --memory "$mem" --min-scale "$MIN_SCALE" --max-scale "$MAX_SCALE" --visibility "$vis" --probe-ready "type=http,path=${health},port=80,initial-delay=5,interval=10,timeout=3,failure-threshold=5" "${REGISTRY_ARGS[@]}" "$@")
  if ibmcloud ce app get --name "$name" >/dev/null 2>&1; then
    ibmcloud ce app update --name "$name" "${args[@]}"
  else
    ibmcloud ce app create --name "$name" "${args[@]}"
  fi
}

upsert_app "examhub-identity"   "$(resolve_image identity)"   "0.5" "1G" "project" "/health" --env "SERVICE_NAME=identity-service"   --env-from-configmap examhub-runtime-config --env-from-secret examhub-runtime-secrets "${MOUNT_CA_ARGS[@]}"
upsert_app "examhub-assessment" "$(resolve_image assessment)" "1"   "2G" "project" "/health" --env "SERVICE_NAME=assessment-service" --env-from-configmap examhub-runtime-config --env-from-secret examhub-runtime-secrets "${MOUNT_CA_ARGS[@]}"
upsert_app "examhub-analytics"  "$(resolve_image analytics)"  "0.5" "1G" "project" "/health" --env "SERVICE_NAME=analytics-service"  --env-from-configmap examhub-runtime-config --env-from-secret examhub-runtime-secrets "${MOUNT_CA_ARGS[@]}"
upsert_app "examhub-integrity"  "$(resolve_image integrity)"  "0.5" "1G" "project" "/health" --env "SERVICE_NAME=integrity-service"  --env-from-configmap examhub-runtime-config --env-from-secret examhub-runtime-secrets "${MOUNT_CA_ARGS[@]}"

upsert_app "examhub-gateway" "$(resolve_image gateway)" "0.25" "0.5G" "public" "/api/health" \
  --env "PORT=80" \
  --env "IDENTITY_SERVICE_URL=$IDENTITY_URL" \
  --env "ASSESSMENT_SERVICE_URL=$ASSESSMENT_URL" \
  --env "ANALYTICS_SERVICE_URL=$ANALYTICS_URL" \
  --env "INTEGRITY_SERVICE_URL=$INTEGRITY_URL"

GATEWAY_URL="$(ibmcloud ce app get --name examhub-gateway --output json | node -e 'const fs=require("fs");const d=JSON.parse(fs.readFileSync(0,"utf8"));console.log((d.status&&d.status.url)||"");')"
echo "Public Gateway URL: $GATEWAY_URL"
