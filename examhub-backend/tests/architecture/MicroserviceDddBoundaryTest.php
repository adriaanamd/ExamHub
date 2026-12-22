<?php

declare(strict_types=1);

/**
 * Enforces strict inward DDD dependency rules and zero cross-service source imports
 * across all four ExamHub microservices.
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
        $layer = null;
        if (str_contains($normalizedPath, '/src/Domain/')) {
            $layer = 'Domain';
        } elseif (str_contains($normalizedPath, '/src/Application/')) {
            $layer = 'Application';
        } elseif (str_contains($normalizedPath, '/src/Infrastructure/')) {
            $layer = 'Infrastructure';
        } elseif (str_contains($normalizedPath, '/src/Presentation/')) {
            $layer = 'Presentation';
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
                    $import === 'PDO' ||
                    $import === 'PDOException' ||
                    $import === 'PDOStatement' ||
                    str_starts_with($import, 'ExamHub\\SharedKernel\\Database\\') ||
                    str_starts_with($import, 'ExamHub\\SharedKernel\\Http\\') ||
                    str_starts_with($import, 'ExamHub\\SharedKernel\\Config\\')
                ) {
                    $violations[] = "{$path}: Domain layer violation ({$import})";
                }
            }

            if ($layer === 'Application') {
                if (
                    str_contains($import, '\\Infrastructure\\') ||
                    str_contains($import, '\\Presentation\\') ||
                    $import === 'PDO' ||
                    str_starts_with($import, 'ExamHub\\SharedKernel\\Http\\') ||
                    str_starts_with($import, 'ExamHub\\SharedKernel\\Database\\DbConnection') ||
                    str_starts_with($import, 'ExamHub\\SharedKernel\\Database\\LogDbConnection')
                ) {
                    $violations[] = "{$path}: Application layer violation ({$import})";
                }
            }

            if ($layer === 'Presentation') {
                if (str_contains($import, '\\Infrastructure\\')) {
                    $violations[] = "{$path}: Presentation layer must not import Infrastructure ({$import})";
                }
            }
        }
    }
}

if ($violations !== []) {
    fwrite(STDERR, "Microservice DDD boundary violations:\n" . implode("\n", $violations) . "\n");
    exit(1);
}

fwrite(STDOUT, "Microservice DDD boundary check passed.\n");
