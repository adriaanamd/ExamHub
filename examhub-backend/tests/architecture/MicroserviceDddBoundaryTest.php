<?php

declare(strict_types=1);

/**
 * Enforces per-module inward DDD dependency rules, cross-module isolation,
 * and zero cross-service source imports across all four ExamHub microservices.
 */

$servicesRoot = dirname(__DIR__, 2) . '/services';
$serviceDirs = glob($servicesRoot . '/*', GLOB_ONLYDIR);
if (!is_array($serviceDirs)) {
    fwrite(STDERR, "Unable to locate microservices under examhub-backend/services.\n");
    exit(1);
}

$violations = [];
$serviceNamespaces = ['Identity', 'Assessment', 'Analytics', 'Integrity'];

foreach ($serviceDirs as $serviceDir) {
    $srcDir = $serviceDir . '/src';
    if (!is_dir($srcDir)) {
        continue;
    }

    $serviceFolder = basename($serviceDir);
    $expectedNamespace = ucfirst($serviceFolder);

    foreach (['Domain', 'Application', 'Infrastructure', 'Presentation'] as $legacyFlatLayer) {
        if (is_dir($srcDir . '/' . $legacyFlatLayer)) {
            $violations[] = "{$srcDir}/{$legacyFlatLayer}: legacy flat layer directory must not exist; use Modules/<Module>/<Layer>/";
        }
    }

    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($srcDir, FilesystemIterator::SKIP_DOTS),
    );

    foreach ($iterator as $file) {
        if (!$file instanceof SplFileInfo || !$file->isFile() || $file->getExtension() !== 'php') {
            continue;
        }

        $path = $file->getPathname();
        $source = file_get_contents($path);
        if (!is_string($source)) {
            $violations[] = "{$path}: unreadable file";
            continue;
        }

        preg_match_all('/^\s*use\s+([^;]+);/mi', $source, $matches);
        $imports = array_map('trim', $matches[1] ?? []);

        $normalizedPath = str_replace('\\', '/', $path);
        $currentModule = null;
        $layer = null;

        if (preg_match('~/src/Modules/([^/]+)/(Domain|Application|Infrastructure|Presentation)/~', $normalizedPath, $m) === 1) {
            $currentModule = $m[1];
            $layer = $m[2];
        } elseif (str_contains($normalizedPath, '/src/Shared/')) {
            $layer = 'Shared';
        } elseif (str_contains($normalizedPath, '/src/Bootstrap/')) {
            $layer = 'Bootstrap';
        } else {
            $violations[] = "{$path}: file outside Modules/<Module>/<Layer>/, Shared/, or Bootstrap/";
            continue;
        }

        foreach ($imports as $import) {
            foreach ($serviceNamespaces as $otherService) {
                if ($otherService !== $expectedNamespace && str_starts_with($import, "ExamHub\\{$otherService}\\")) {
                    $violations[] = "{$path}: cross-service import {$import}";
                }
            }

            if ($layer === 'Domain') {
                if (
                    str_contains($import, '\\Application\\') ||
                    str_contains($import, '\\Infrastructure\\') ||
                    str_contains($import, '\\Presentation\\') ||
                    str_contains($import, '\\Bootstrap\\') ||
                    $import === 'PDO' ||
                    $import === 'PDOException' ||
                    $import === 'PDOStatement' ||
                    str_starts_with($import, 'ExamHub\\SharedKernel\\Database\\') ||
                    str_starts_with($import, 'ExamHub\\SharedKernel\\Http\\') ||
                    str_starts_with($import, 'ExamHub\\SharedKernel\\Config\\')
                ) {
                    $violations[] = "{$path}: Module Domain layer violation ({$import})";
                }
            }

            if ($layer === 'Application') {
                if (
                    str_contains($import, '\\Infrastructure\\') ||
                    str_contains($import, '\\Presentation\\') ||
                    str_contains($import, '\\Bootstrap\\') ||
                    $import === 'PDO' ||
                    str_starts_with($import, 'ExamHub\\SharedKernel\\Http\\') ||
                    str_starts_with($import, 'ExamHub\\SharedKernel\\Database\\DbConnection') ||
                    str_starts_with($import, 'ExamHub\\SharedKernel\\Database\\LogDbConnection')
                ) {
                    $violations[] = "{$path}: Module Application layer violation ({$import})";
                }
            }

            if ($layer === 'Infrastructure' && $currentModule !== null) {
                if (
                    str_contains($import, '\\Application\\') ||
                    str_contains($import, '\\Presentation\\') ||
                    str_contains($import, '\\Bootstrap\\')
                ) {
                    $violations[] = "{$path}: Module Infrastructure layer violation ({$import})";
                }

                if (preg_match('/^ExamHub\\\\' . preg_quote($expectedNamespace, '/') . '\\\\Modules\\\\([^\\\\]+)\\\\Infrastructure\\\\/', $import, $otherModMatch) === 1) {
                    if ($otherModMatch[1] !== $currentModule) {
                        $violations[] = "{$path}: Cross-module Infrastructure import forbidden ({$import})";
                    }
                }
            }

            if ($layer === 'Presentation') {
                if (
                    str_contains($import, '\\Infrastructure\\') ||
                    str_contains($import, '\\Bootstrap\\')
                ) {
                    $violations[] = "{$path}: Presentation layer must not import Infrastructure or Bootstrap ({$import})";
                }
            }

            if ($layer === 'Shared') {
                if (
                    str_contains($import, '\\Modules\\') ||
                    str_contains($import, '\\Bootstrap\\') ||
                    $import === 'PDO' ||
                    str_starts_with($import, 'ExamHub\\SharedKernel\\Http\\') ||
                    str_starts_with($import, 'ExamHub\\SharedKernel\\Database\\')
                ) {
                    $violations[] = "{$path}: Service Shared layer must stay framework-agnostic ({$import})";
                }
            }
        }
    }
}

if ($violations !== []) {
    fwrite(STDERR, "Microservice DDD boundary violations:\n" . implode("\n", $violations) . "\n");
    exit(1);
}

fwrite(STDOUT, "Microservice modular DDD boundary check passed.\n");
