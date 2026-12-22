<?php

declare(strict_types=1);

require_once __DIR__ . '/../packages/shared-kernel/src/Runtime/RuntimePolicy.php';
\ExamHub\SharedKernel\Runtime\RuntimePolicy::assertSupported(PHP_VERSION);

$autoload = dirname(__DIR__) . '/packages/shared-kernel/vendor/autoload.php';
if (!is_file($autoload)) {
    throw new RuntimeException(
        'SharedKernel Composer autoload not found. Run "composer install" in examhub-backend/packages/shared-kernel first.'
    );
}

require_once $autoload;
