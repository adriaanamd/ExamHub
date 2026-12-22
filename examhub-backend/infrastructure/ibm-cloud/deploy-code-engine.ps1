param(
    [string]$EnvFile = (Join-Path $PSScriptRoot "ibmcloud.env"),
    [switch]$BootstrapDb,
    [switch]$SeedAccounts
)

$ErrorActionPreference = "Stop"

$repoRoot = (Resolve-Path (Join-Path $PSScriptRoot "..\..\..")).Path

function Import-EnvFile {
    param([string]$Path)
    if (-not (Test-Path $Path)) {
        throw "Env file not found: $Path. Copy ibmcloud.env.example to ibmcloud.env and fill in your values."
    }
    $vars = @{}
    foreach ($line in Get-Content -Path $Path) {
        $trimmed = $line.Trim()
        if ($trimmed -eq "" -or $trimmed.StartsWith("#")) { continue }
        $idx = $trimmed.IndexOf("=")
        if ($idx -lt 1) { continue }
        $key = $trimmed.Substring(0, $idx).Trim()
        $val = $trimmed.Substring($idx + 1).Trim().Trim('"').Trim("'")
        $vars[$key] = $val
    }
    return $vars
}

function Get-EnvValue {
    param([hashtable]$Vars, [string]$Key, [string]$Default = "")
    if ($Vars.ContainsKey($Key) -and $Vars[$Key] -ne "") {
        return $Vars[$Key]
    }
    return $Default
}

function Require-Tool {
    param([string]$Name)
    if (-not (Get-Command $Name -ErrorAction SilentlyContinue)) {
        throw "Required CLI '$Name' was not found in PATH."
    }
}

Require-Tool "ibmcloud"
$envVars = Import-EnvFile -Path $EnvFile

# Ensure IBM Cloud plugins and active session
$plugins = (& ibmcloud plugin list --output json | ConvertFrom-Json)
$pluginNames = @($plugins | ForEach-Object { $_.Name })
foreach ($req in @("code-engine", "container-registry")) {
    if ($pluginNames -notcontains $req) {
        throw "IBM Cloud plugin '$req' is not installed. Run: ibmcloud plugin install $req"
    }
}

& ibmcloud account show | Out-Null
if ($LASTEXITCODE -ne 0) {
    throw "Not logged in to IBM Cloud. Run 'ibmcloud login' (or 'ibmcloud login --sso') first."
}

$region = Get-EnvValue $envVars "IBMCLOUD_REGION" "us-south"
$resourceGroup = Get-EnvValue $envVars "IBMCLOUD_RESOURCE_GROUP" "Default"
$project = Get-EnvValue $envVars "IBMCLOUD_CE_PROJECT" "examhub"
$imageMode = Get-EnvValue $envVars "IBMCLOUD_IMAGE_MODE" "ce-build"
$crServer = Get-EnvValue $envVars "IBMCLOUD_CR_SERVER" "us.icr.io"
$crNamespace = Get-EnvValue $envVars "IBMCLOUD_CR_NAMESPACE" "examhub"
$registrySecret = Get-EnvValue $envVars "IBMCLOUD_REGISTRY_SECRET" "examhub-icr-secret"
$imageTag = Get-EnvValue $envVars "IBMCLOUD_IMAGE_TAG" "latest"
$ghcrOwner = (Get-EnvValue $envVars "GHCR_OWNER" "").ToLowerInvariant()
$minScale = Get-EnvValue $envVars "CE_MIN_SCALE" "0"
$maxScale = Get-EnvValue $envVars "CE_MAX_SCALE" "3"

Write-Host "Targeting IBM Cloud region '$region' and resource group '$resourceGroup'..."
& ibmcloud target -r $region -g $resourceGroup
if ($LASTEXITCODE -ne 0) { exit $LASTEXITCODE }

# Select or create Code Engine project
& ibmcloud ce project get --name $project 2>$null | Out-Null
if ($LASTEXITCODE -ne 0) {
    Write-Host "Creating Code Engine project '$project'..."
    & ibmcloud ce project create --name $project
    if ($LASTEXITCODE -ne 0) { exit $LASTEXITCODE }
} else {
    & ibmcloud ce project select --name $project
    if ($LASTEXITCODE -ne 0) { exit $LASTEXITCODE }
}

$projectInfo = (& ibmcloud ce project current --output json | ConvertFrom-Json)
$ceNamespace = $projectInfo.kube_config_context
if (-not $ceNamespace -and $projectInfo.guid) {
    # Fallback: derive from app endpoint after project selection
    $ceNamespace = $projectInfo.namespace
}
if (-not $ceNamespace) {
    $ceNamespace = (& ibmcloud ce project get --name $project --output json | ConvertFrom-Json).namespace
}
if (-not $ceNamespace) {
    throw "Could not resolve Code Engine Kubernetes namespace for project '$project'."
}
Write-Host "Code Engine project namespace: $ceNamespace"

# Resolve container images
function Resolve-ImageRef {
    param([string]$Component)
    if ($imageMode -eq "ghcr") {
        if (-not $ghcrOwner) { throw "GHCR_OWNER is required when IBMCLOUD_IMAGE_MODE=ghcr." }
        return "ghcr.io/$ghcrOwner/examhub-${Component}:$imageTag"
    }
    return "$crServer/$crNamespace/examhub-${Component}:$imageTag"
}

if ($imageMode -eq "ce-build") {
    & ibmcloud cr region-set $region | Out-Null
    $nsList = & ibmcloud cr namespaces --output json | ConvertFrom-Json
    if ($nsList -notcontains $crNamespace) {
        Write-Host "Creating IBM Cloud Container Registry namespace '$crNamespace'..."
        & ibmcloud cr namespace-add $crNamespace
        if ($LASTEXITCODE -ne 0) { exit $LASTEXITCODE }
    }

    & ibmcloud ce registry get --name $registrySecret 2>$null | Out-Null
    if ($LASTEXITCODE -ne 0) {
        Write-Host "Creating Code Engine registry secret '$registrySecret' for $crServer..."
        $apiKeyName = "examhub-ce-icr-$(Get-Date -Format 'yyyyMMddHHmmss')"
        $apiKeyJson = (& ibmcloud iam api-key-create $apiKeyName -d "Code Engine ICR pull/push for ExamHub" --output json | ConvertFrom-Json)
        if (-not $apiKeyJson.apikey) { throw "Failed to create IAM API key for ICR registry secret." }
        & ibmcloud ce registry create --name $registrySecret --server $crServer --username iamapikey --password $apiKeyJson.apikey
        if ($LASTEXITCODE -ne 0) { exit $LASTEXITCODE }
    }

    $builds = @(
        @{ Name = "examhub-jobs";       Dockerfile = "docker/jobs/Dockerfile" },
        @{ Name = "examhub-identity";   Dockerfile = "examhub-backend/services/identity/Dockerfile" },
        @{ Name = "examhub-assessment"; Dockerfile = "examhub-backend/services/assessment/Dockerfile" },
        @{ Name = "examhub-analytics";  Dockerfile = "examhub-backend/services/analytics/Dockerfile" },
        @{ Name = "examhub-integrity";  Dockerfile = "examhub-backend/services/integrity/Dockerfile" },
        @{ Name = "examhub-gateway";    Dockerfile = "examhub-backend/gateway/Dockerfile" }
    )

    foreach ($b in $builds) {
        $component = $b.Name.Replace("examhub-", "")
        $img = Resolve-ImageRef $component
        Write-Host "Building $img remotely in Code Engine from $($b.Dockerfile)..."
        $buildName = "build-$($b.Name)"
        & ibmcloud ce build get --name $buildName 2>$null | Out-Null
        if ($LASTEXITCODE -ne 0) {
            & ibmcloud ce build create --name $buildName --build-type local --image $img --registry-secret $registrySecret --dockerfile $b.Dockerfile
        } else {
            & ibmcloud ce build update --name $buildName --build-type local --image $img --registry-secret $registrySecret --dockerfile $b.Dockerfile
        }
        if ($LASTEXITCODE -ne 0) { exit $LASTEXITCODE }

        & ibmcloud ce buildrun submit --build $buildName --source $repoRoot --wait
        if ($LASTEXITCODE -ne 0) { exit $LASTEXITCODE }
    }
}

# Upsert ConfigMap and Secrets
$identityUrl = "http://examhub-identity.$ceNamespace.svc.cluster.local"
$assessmentUrl = "http://examhub-assessment.$ceNamespace.svc.cluster.local"
$analyticsUrl = "http://examhub-analytics.$ceNamespace.svc.cluster.local"
$integrityUrl = "http://examhub-integrity.$ceNamespace.svc.cluster.local"

$cmArgs = @(
    "--from-literal", "DB_HOST=$(Get-EnvValue $envVars 'DB_HOST')",
    "--from-literal", "DB_PORT=$(Get-EnvValue $envVars 'DB_PORT' '3306')",
    "--from-literal", "DB_NAME=$(Get-EnvValue $envVars 'DB_NAME' 'examhub')",
    "--from-literal", "DB_SSL_MODE=$(Get-EnvValue $envVars 'DB_SSL_MODE')",
    "--from-literal", "DB_SSL_CA=$(Get-EnvValue $envVars 'DB_SSL_CA')",
    "--from-literal", "LOG_DB_HOST=$(Get-EnvValue $envVars 'LOG_DB_HOST' (Get-EnvValue $envVars 'DB_HOST'))",
    "--from-literal", "LOG_DB_PORT=$(Get-EnvValue $envVars 'LOG_DB_PORT' (Get-EnvValue $envVars 'DB_PORT' '3306'))",
    "--from-literal", "LOG_DB_NAME=$(Get-EnvValue $envVars 'LOG_DB_NAME' 'examhub_logs')",
    "--from-literal", "LOG_DB_SSL_MODE=$(Get-EnvValue $envVars 'LOG_DB_SSL_MODE' (Get-EnvValue $envVars 'DB_SSL_MODE'))",
    "--from-literal", "LOG_DB_SSL_CA=$(Get-EnvValue $envVars 'LOG_DB_SSL_CA' (Get-EnvValue $envVars 'DB_SSL_CA'))",
    "--from-literal", "LOG_RETENTION_DAYS=$(Get-EnvValue $envVars 'LOG_RETENTION_DAYS' '90')",
    "--from-literal", "AUTH_TOKEN_TTL_SECONDS=$(Get-EnvValue $envVars 'AUTH_TOKEN_TTL_SECONDS' '28800')",
    "--from-literal", "AUTH_SESSION_IDLE_TTL_SECONDS=$(Get-EnvValue $envVars 'AUTH_SESSION_IDLE_TTL_SECONDS' '1200')",
    "--from-literal", "AUTH_SESSION_MODE=$(Get-EnvValue $envVars 'AUTH_SESSION_MODE' 'rest')",
    "--from-literal", "CORS_ALLOW_ALL=$(Get-EnvValue $envVars 'CORS_ALLOW_ALL' 'false')",
    "--from-literal", "CORS_ALLOWED_ORIGINS=$(Get-EnvValue $envVars 'CORS_ALLOWED_ORIGINS')",
    "--from-literal", "IDENTITY_SERVICE_URL=$identityUrl",
    "--from-literal", "ASSESSMENT_SERVICE_URL=$assessmentUrl",
    "--from-literal", "ANALYTICS_SERVICE_URL=$analyticsUrl",
    "--from-literal", "INTEGRITY_SERVICE_URL=$integrityUrl"
)

& ibmcloud ce configmap get --name examhub-runtime-config 2>$null | Out-Null
if ($LASTEXITCODE -ne 0) {
    & ibmcloud ce configmap create --name examhub-runtime-config @cmArgs
} else {
    & ibmcloud ce configmap update --name examhub-runtime-config @cmArgs
}
if ($LASTEXITCODE -ne 0) { exit $LASTEXITCODE }

$secArgs = @(
    "--from-literal", "DB_USER=$(Get-EnvValue $envVars 'DB_USER')",
    "--from-literal", "DB_PASS=$(Get-EnvValue $envVars 'DB_PASS')",
    "--from-literal", "LOG_DB_USER=$(Get-EnvValue $envVars 'LOG_DB_USER' (Get-EnvValue $envVars 'DB_USER'))",
    "--from-literal", "LOG_DB_PASS=$(Get-EnvValue $envVars 'LOG_DB_PASS' (Get-EnvValue $envVars 'DB_PASS'))",
    "--from-literal", "APP_JWT_SECRET=$(Get-EnvValue $envVars 'APP_JWT_SECRET')",
    "--from-literal", "APP_ENCRYPTION_KEY=$(Get-EnvValue $envVars 'APP_ENCRYPTION_KEY')",
    "--from-literal", "INTERNAL_SERVICE_TOKEN=$(Get-EnvValue $envVars 'INTERNAL_SERVICE_TOKEN')",
    "--from-literal", "SEED_ADMIN_NAME=$(Get-EnvValue $envVars 'SEED_ADMIN_NAME' 'System Administrator')",
    "--from-literal", "SEED_ADMIN_EMAIL=$(Get-EnvValue $envVars 'SEED_ADMIN_EMAIL')",
    "--from-literal", "SEED_ADMIN_PASSWORD=$(Get-EnvValue $envVars 'SEED_ADMIN_PASSWORD')",
    "--from-literal", "SEED_ADMIN_DEPARTMENT=$(Get-EnvValue $envVars 'SEED_ADMIN_DEPARTMENT' 'Administration')",
    "--from-literal", "SEED_TEACHER_NAME=$(Get-EnvValue $envVars 'SEED_TEACHER_NAME' 'Seed Teacher')",
    "--from-literal", "SEED_TEACHER_EMAIL=$(Get-EnvValue $envVars 'SEED_TEACHER_EMAIL')",
    "--from-literal", "SEED_TEACHER_PASSWORD=$(Get-EnvValue $envVars 'SEED_TEACHER_PASSWORD')",
    "--from-literal", "SEED_TEACHER_DEPARTMENT=$(Get-EnvValue $envVars 'SEED_TEACHER_DEPARTMENT' 'Education')",
    "--from-literal", "SEED_STUDENT_NAME=$(Get-EnvValue $envVars 'SEED_STUDENT_NAME' 'Seed Student')",
    "--from-literal", "SEED_STUDENT_EMAIL=$(Get-EnvValue $envVars 'SEED_STUDENT_EMAIL')",
    "--from-literal", "SEED_STUDENT_PASSWORD=$(Get-EnvValue $envVars 'SEED_STUDENT_PASSWORD')",
    "--from-literal", "SEED_STUDENT_DEPARTMENT=$(Get-EnvValue $envVars 'SEED_STUDENT_DEPARTMENT' 'General Studies')"
)

& ibmcloud ce secret get --name examhub-runtime-secrets 2>$null | Out-Null
if ($LASTEXITCODE -ne 0) {
    & ibmcloud ce secret create --name examhub-runtime-secrets @secArgs
} else {
    & ibmcloud ce secret update --name examhub-runtime-secrets @secArgs
}
if ($LASTEXITCODE -ne 0) { exit $LASTEXITCODE }

$mountCaArgs = @()
$caLocalPath = Get-EnvValue $envVars "DB_SSL_CA_LOCAL_PATH" ""
if ($caLocalPath -ne "") {
    if (-not (Test-Path $caLocalPath)) {
        throw "DB_SSL_CA_LOCAL_PATH does not exist: $caLocalPath"
    }
    $caFileName = Split-Path -Leaf (Get-EnvValue $envVars "DB_SSL_CA" "/etc/secrets/db-ca.pem")
    & ibmcloud ce secret get --name examhub-db-ca 2>$null | Out-Null
    if ($LASTEXITCODE -ne 0) {
        & ibmcloud ce secret create --name examhub-db-ca --from-file "${caFileName}=$caLocalPath"
    } else {
        & ibmcloud ce secret update --name examhub-db-ca --from-file "${caFileName}=$caLocalPath"
    }
    if ($LASTEXITCODE -ne 0) { exit $LASTEXITCODE }
    $mountCaArgs = @("--mount-secret", "/etc/secrets=examhub-db-ca")
}

$registryArgs = @()
if ($imageMode -eq "ce-build") {
    $registryArgs = @("--registry-secret", $registrySecret)
}

function Upsert-CeJob {
    param([string]$JobName, [string]$Image, [string]$ScriptPath)
    $commonArgs = @(
        "--image", $Image,
        "--cpu", "0.25",
        "--memory", "0.5G",
        "--command", "php",
        "--argument", $ScriptPath,
        "--env-from-configmap", "examhub-runtime-config",
        "--env-from-secret", "examhub-runtime-secrets"
    ) + $registryArgs + $mountCaArgs

    & ibmcloud ce job get --name $JobName 2>$null | Out-Null
    if ($LASTEXITCODE -ne 0) {
        & ibmcloud ce job create --name $JobName @commonArgs
    } else {
        & ibmcloud ce job update --name $JobName @commonArgs
    }
    if ($LASTEXITCODE -ne 0) { exit $LASTEXITCODE }
}

$jobsImage = Resolve-ImageRef "jobs"
Upsert-CeJob -JobName "examhub-db-bootstrap" -Image $jobsImage -ScriptPath "/var/www/html/scripts/bootstrap_database.php"
Upsert-CeJob -JobName "examhub-db-seed" -Image $jobsImage -ScriptPath "/var/www/html/scripts/seed_core_accounts.php"
Upsert-CeJob -JobName "examhub-log-retention" -Image $jobsImage -ScriptPath "/var/www/html/scripts/purge_log_retention.php"

& ibmcloud ce sub cron get --name examhub-log-retention-daily 2>$null | Out-Null
if ($LASTEXITCODE -ne 0) {
    & ibmcloud ce sub cron create --name examhub-log-retention-daily --destination examhub-log-retention --destination-type job --schedule "0 0 * * *" --time-zone UTC
} else {
    & ibmcloud ce sub cron update --name examhub-log-retention-daily --destination examhub-log-retention --destination-type job --schedule "0 0 * * *" --time-zone UTC
}
if ($LASTEXITCODE -ne 0) { exit $LASTEXITCODE }

if ($BootstrapDb) {
    Write-Host "Running database bootstrap job..."
    & ibmcloud ce jobrun submit --job examhub-db-bootstrap --wait
    if ($LASTEXITCODE -ne 0) { exit $LASTEXITCODE }
}
if ($SeedAccounts) {
    Write-Host "Running core account seed job..."
    & ibmcloud ce jobrun submit --job examhub-db-seed --wait
    if ($LASTEXITCODE -ne 0) { exit $LASTEXITCODE }
}

function Upsert-CeApp {
    param(
        [string]$AppName,
        [string]$Image,
        [string]$Cpu,
        [string]$Memory,
        [string]$Visibility,
        [string]$HealthPath,
        [string[]]$ExtraArgs
    )
    $commonArgs = @(
        "--image", $Image,
        "--port", "80",
        "--cpu", $Cpu,
        "--memory", $Memory,
        "--min-scale", $minScale,
        "--max-scale", $maxScale,
        "--visibility", $Visibility,
        "--probe-ready", "type=http,path=$HealthPath,port=80,initial-delay=5,interval=10,timeout=3,failure-threshold=5"
    ) + $registryArgs + $ExtraArgs

    & ibmcloud ce app get --name $AppName 2>$null | Out-Null
    if ($LASTEXITCODE -ne 0) {
        & ibmcloud ce app create --name $AppName @commonArgs
    } else {
        & ibmcloud ce app update --name $AppName @commonArgs
    }
    if ($LASTEXITCODE -ne 0) { exit $LASTEXITCODE }
}

$backendApps = @(
    @{ Name = "examhub-identity";   Component = "identity";   Cpu = "0.5"; Memory = "1G"; ServiceName = "identity-service" },
    @{ Name = "examhub-assessment"; Component = "assessment"; Cpu = "1";   Memory = "2G"; ServiceName = "assessment-service" },
    @{ Name = "examhub-analytics";  Component = "analytics";  Cpu = "0.5"; Memory = "1G"; ServiceName = "analytics-service" },
    @{ Name = "examhub-integrity";  Component = "integrity";  Cpu = "0.5"; Memory = "1G"; ServiceName = "integrity-service" }
)

foreach ($app in $backendApps) {
    Write-Host "Deploying private microservice $($app.Name)..."
    $extra = @(
        "--env", "SERVICE_NAME=$($app.ServiceName)",
        "--env-from-configmap", "examhub-runtime-config",
        "--env-from-secret", "examhub-runtime-secrets"
    ) + $mountCaArgs
    Upsert-CeApp -AppName $app.Name -Image (Resolve-ImageRef $app.Component) -Cpu $app.Cpu -Memory $app.Memory -Visibility "project" -HealthPath "/health" -ExtraArgs $extra
}

Write-Host "Deploying public API gateway examhub-gateway..."
$gwExtra = @(
    "--env", "PORT=80",
    "--env", "IDENTITY_SERVICE_URL=$identityUrl",
    "--env", "ASSESSMENT_SERVICE_URL=$assessmentUrl",
    "--env", "ANALYTICS_SERVICE_URL=$analyticsUrl",
    "--env", "INTEGRITY_SERVICE_URL=$integrityUrl"
)
Upsert-CeApp -AppName "examhub-gateway" -Image (Resolve-ImageRef "gateway") -Cpu "0.25" -Memory "0.5G" -Visibility "public" -HealthPath "/api/health" -ExtraArgs $gwExtra

$gatewayInfo = (& ibmcloud ce app get --name examhub-gateway --output json | ConvertFrom-Json)
$gatewayUrl = $gatewayInfo.status.url
Write-Host ""
Write-Host "IBM Cloud Code Engine deployment complete!"
Write-Host "Public Gateway URL: $gatewayUrl"
Write-Host "Health check:       $gatewayUrl/api/health"
Write-Host "Set VITE_PHP_BASE_URL=$gatewayUrl/api in Netlify environment variables."
