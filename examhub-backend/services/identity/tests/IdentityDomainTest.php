<?php

declare(strict_types=1);

require_once __DIR__ . '/../bootstrap/autoload.php';

use ExamHub\Identity\Domain\AuthUser;
use ExamHub\Identity\Domain\UserRole;
use ExamHub\SharedKernel\Support\ApiException;

$failures = [];

$student = UserRole::fromString('student');
$student->assertAllowedForPublicRegistration();

$admin = UserRole::fromString('admin');
try {
    $admin->assertAllowedForPublicRegistration();
    $failures[] = 'Admin role must not be allowed for public registration.';
} catch (ApiException $e) {
    if ($e->status !== 403) {
        $failures[] = 'Public admin registration should fail with 403.';
    }
}

try {
    UserRole::fromString('superuser');
    $failures[] = 'Unknown role should fail validation.';
} catch (ApiException $e) {
    if ($e->status !== 422) {
        $failures[] = 'Unknown role should return 422.';
    }
}

$entity = AuthUser::fromArray([
    'id' => 'u-1',
    'name' => 'Jane',
    'email' => 'jane@example.com',
    'role' => 'teacher',
    'department' => '  Math  ',
    'phone' => '',
]);
$arr = $entity->toArray();
if (($arr['department'] ?? null) !== 'Math' || !array_key_exists('phone', $arr) || $arr['phone'] !== null) {
    $failures[] = 'AuthUser normalization failed.';
}

if ($failures !== []) {
    fwrite(STDERR, implode("\n", $failures) . "\n");
    exit(1);
}

fwrite(STDOUT, "Identity domain tests passed.\n");
