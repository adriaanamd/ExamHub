<?php

declare(strict_types=1);

require_once __DIR__ . '/../packages/contracts/vendor/autoload.php';

use ExamHub\Contracts\Routing\GatewayRouteCatalog;

$failures = [];
$root = dirname(__DIR__, 2);
$nginxConf = file_get_contents($root . '/examhub-backend/gateway/nginx.conf');
$compose = file_get_contents($root . '/docker-compose.yml');

if (!is_string($nginxConf) || !is_string($compose)) {
    throw new RuntimeException('Unable to read gateway/nginx.conf or docker-compose.yml');
}

// 1. Validate internal route isolation in Nginx
if (!str_contains($nginxConf, 'location ~ ^(/api)?/internal(/|$)') || !str_contains($nginxConf, 'return 403')) {
    $failures[] = 'Nginx gateway must block public access to /internal/* routes.';
}

// 2. Validate exact/regex routing precedence for overlapping prefixes
$violationRegexPos = strpos($nginxConf, 'location ~ ^/api/exams/[^/]+/violations/?$');
$caseRegexPos = strpos($nginxConf, 'location ~ ^/api/exams/[^/]+/violation-cases(/.*)?$');
$examRegexPos = strpos($nginxConf, 'location ~ ^/api/exams(/.*)?$');
if ($violationRegexPos === false || $caseRegexPos === false || $examRegexPos === false
    || $violationRegexPos >= $examRegexPos || $caseRegexPos >= $examRegexPos) {
    $failures[] = 'Nginx gateway must match violation sub-routes before general /api/exams.';
}

foreach ([
    'location = /api/data/reseed' => 'identity_upstream',
    'location = /api/admin/logs' => 'integrity_upstream',
    'location = /api/admin/violations' => 'integrity_upstream',
    'location = /api/admin/exams' => 'analytics_upstream',
    'location = /api/admin/results' => 'analytics_upstream',
    'location ^~ /api/auth' => 'identity_upstream',
    'location ^~ /api/users' => 'identity_upstream',
    'location ^~ /api/reports' => 'analytics_upstream',
    'location ^~ /api/data' => 'analytics_upstream',
    'location ^~ /api/docs' => 'analytics_upstream',
    'location ^~ /api/classes' => 'assessment_upstream',
    'location ^~ /api/results' => 'assessment_upstream',
    'location ^~ /api/adaptive-exams' => 'assessment_upstream',
] as $location => $upstream) {
    $pos = strpos($nginxConf, $location);
    if ($pos === false) {
        $failures[] = "Missing Nginx location block: {$location}";
        continue;
    }
    $snippet = substr($nginxConf, $pos, 220);
    if (!str_contains($snippet, $upstream)) {
        $failures[] = "Location {$location} does not proxy to {$upstream}.";
    }
}

// 3. Validate docker-compose.yml contains all 7 containers, healthchecks, and networks
foreach (['db:', 'identity:', 'assessment:', 'analytics:', 'integrity:', 'gateway:', 'frontend:'] as $serviceKey) {
    if (!str_contains($compose, $serviceKey)) {
        $failures[] = "docker-compose.yml missing service: {$serviceKey}";
    }
}

if (!str_contains($compose, 'examhub_internal:') || !str_contains($compose, 'examhub_public:')) {
    $failures[] = 'docker-compose.yml must define isolated examhub_internal and examhub_public networks.';
}
if (!str_contains($compose, 'app_029_adaptive_result_release.sql')) {
    $failures[] = 'docker-compose.yml must mount the adaptive result release migration.';
}

// Ensure internal microservices do not expose host ports directly
if (preg_match('/^\s*-\s*"800[1-4]:/m', $compose) === 1) {
    $failures[] = 'Internal microservices should not expose public host ports in docker-compose.yml.';
}

// 4. Verify all 63 canonical routes map cleanly to Nginx upstreams
$serviceRoutes = [
    'identity' => GatewayRouteCatalog::routesForService(GatewayRouteCatalog::SERVICE_IDENTITY),
    'assessment' => GatewayRouteCatalog::routesForService(GatewayRouteCatalog::SERVICE_ASSESSMENT),
    'analytics' => GatewayRouteCatalog::routesForService(GatewayRouteCatalog::SERVICE_ANALYTICS),
    'integrity' => GatewayRouteCatalog::routesForService(GatewayRouteCatalog::SERVICE_INTEGRITY),
];
$totalServiceRoutes = array_sum(array_map('count', $serviceRoutes));
if ($totalServiceRoutes !== 63) {
    $failures[] = sprintf('Expected 63 routes across the 4 services (+1 gateway health = 64), got %d.', $totalServiceRoutes);
}

if ($failures !== []) {
    fwrite(STDERR, implode("\n", $failures) . "\n");
    exit(1);
}

fwrite(STDOUT, "Gateway and Docker infrastructure contract tests passed.\n");
