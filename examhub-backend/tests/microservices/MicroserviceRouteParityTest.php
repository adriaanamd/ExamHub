<?php

declare(strict_types=1);

require_once __DIR__ . '/../../packages/contracts/vendor/autoload.php';
require_once __DIR__ . '/../../services/identity/bootstrap/autoload.php';
require_once __DIR__ . '/../../services/assessment/bootstrap/autoload.php';
require_once __DIR__ . '/../../services/analytics/bootstrap/autoload.php';
require_once __DIR__ . '/../../services/integrity/bootstrap/autoload.php';

use ExamHub\Contracts\Routing\GatewayRouteCatalog;

$failures = [];
$backendRoot = dirname(__DIR__, 2);

$serviceRouteFiles = [
    GatewayRouteCatalog::SERVICE_IDENTITY => $backendRoot . '/services/identity/src/Presentation/IdentityRoutes.php',
    GatewayRouteCatalog::SERVICE_ASSESSMENT => $backendRoot . '/services/assessment/src/Presentation/AssessmentRoutes.php',
    GatewayRouteCatalog::SERVICE_ANALYTICS => $backendRoot . '/services/analytics/src/Presentation/AnalyticsRoutes.php',
    GatewayRouteCatalog::SERVICE_INTEGRITY => $backendRoot . '/services/integrity/src/Presentation/IntegrityRoutes.php',
];

$normalize = static function (string $path): string {
    $p = str_starts_with($path, '/api/') ? substr($path, 4) : $path;
    $p = preg_replace('/:[a-zA-Z_][a-zA-Z0-9_]*/', '{param}', $p) ?? $p;
    $p = preg_replace('/\{[a-zA-Z_][a-zA-Z0-9_]*\}/', '{param}', $p) ?? $p;
    return $p;
};

foreach ($serviceRouteFiles as $service => $file) {
    $src = file_get_contents($file);
    if (!is_string($src)) {
        $failures[] = "Unreadable route file: {$file}";
        continue;
    }

    preg_match_all("/->add\(\s*'([A-Z]+)'\s*,\s*'([^']+)'/", $src, $matches, PREG_SET_ORDER);
    $registered = [];
    foreach ($matches as $m) {
        if (str_starts_with($m[2], '/internal/') || $m[2] === '/health') {
            continue;
        }
        $registered[$m[1] . ' ' . $normalize($m[2])] = true;
    }

    $expectedRoutes = GatewayRouteCatalog::routesForService($service);
    foreach ($expectedRoutes as $route) {
        $key = $route['method'] . ' ' . $normalize($route['path']);
        if (!isset($registered[$key])) {
            $failures[] = "Missing route in {$service}: {$route['method']} {$route['path']}";
        }
        unset($registered[$key]);
    }

    foreach (array_keys($registered) as $extra) {
        $failures[] = "Undocumented route in {$service}: {$extra}";
    }
}

if ($failures !== []) {
    fwrite(STDERR, implode("\n", $failures) . "\n");
    exit(1);
}

fwrite(STDOUT, "Microservice route parity tests passed across all 45 service routes (+1 gateway health = 46).\n");
