<?php

declare(strict_types=1);

require_once __DIR__ . '/../bootstrap/autoload.php';

use ExamHub\Identity\Application\AuthService;
use ExamHub\Identity\Application\TokenSettings;
use ExamHub\Identity\Application\UserPayloadMapper;
use ExamHub\Identity\Application\UserService;
use ExamHub\Identity\Domain\AuthRepository;
use ExamHub\Identity\Domain\UserRepository;
use ExamHub\SharedKernel\Events\DomainEventDispatcher;
use ExamHub\SharedKernel\Security\AesGcmCrypto;
use ExamHub\SharedKernel\Security\JwtService;
use ExamHub\SharedKernel\Security\PasswordHasher;
use ExamHub\SharedKernel\Support\ApiException;
use ExamHub\SharedKernel\Support\ValueNormalizer;

$failures = [];

$crypto = new AesGcmCrypto('0123456789abcdef0123456789abcdef');
$hasher = new PasswordHasher();
$jwt = new JwtService('identity-unit-secret');
$normalizer = new ValueNormalizer();
$events = new DomainEventDispatcher();

$mapper = new class implements UserPayloadMapper {
    public function mapUserRow(array $row): array
    {
        return [
            'id' => (string) ($row['id'] ?? ''),
            'name' => (string) ($row['name'] ?? ''),
            'email' => (string) ($row['email'] ?? ''),
            'role' => (string) ($row['role'] ?? 'student'),
            'joinedAt' => (string) ($row['joinedAt'] ?? '2026-01-01'),
            'department' => $row['department'] ?? null,
            'phone' => null,
            'bio' => null,
        ];
    }
};

$sessions = [];
$usersById = [];
$authRepo = new class($sessions, $usersById, $hasher) implements AuthRepository {
    public array $sessions;
    public array $usersById;

    public function __construct(array &$sessions, array &$usersById, private PasswordHasher $hasher)
    {
        $this->sessions = &$sessions;
        $this->usersById = &$usersById;
    }

    public function findUserBySessionHash(string $tokenHash): ?array
    {
        $uid = $this->sessions[$tokenHash] ?? null;
        return $uid !== null ? ($this->usersById[$uid] ?? null) : null;
    }

    public function findUserByEmail(string $email): ?array
    {
        foreach ($this->usersById as $u) {
            if ($u['email'] === $email) {
                return $u;
            }
        }
        return null;
    }

    public function findUserById(string $userId): ?array { return $this->usersById[$userId] ?? null; }

    public function register(array $parameters): ?array
    {
        $row = [
            'id' => $parameters[0],
            'name' => $parameters[1],
            'email' => $parameters[2],
            'passwordHash' => $parameters[3],
            'role' => $parameters[4],
            'joinedAt' => $parameters[9],
        ];
        $this->usersById[$parameters[0]] = $row;
        return $row;
    }

    public function updateProfile(array $parameters): ?array { return $this->usersById[$parameters[0]] ?? null; }
    public function createSession(array $parameters): void { $this->sessions[$parameters[2]] = $parameters[1]; }
    public function revokeSession(string $tokenHash): void { unset($this->sessions[$tokenHash]); }
};

$authService = new AuthService(
    new TokenSettings(3600, 1200),
    $authRepo,
    $crypto,
    $hasher,
    $jwt,
    $mapper,
    $normalizer,
    $events,
);

$reg = $authService->register([
    'name' => 'Test Student',
    'email' => 'student@example.com',
    'password' => 'Pass1234!',
    'role' => 'student',
    'department' => 'CS',
]);
$token = $reg['token'] ?? '';
if ($token === '' || ($reg['user']['email'] ?? '') !== 'student@example.com') {
    $failures[] = 'Registration did not issue token and user.';
}

$authenticated = $authService->authenticateFromToken($token);
if (!is_array($authenticated) || ($authenticated['id'] ?? '') !== $reg['user']['id']) {
    $failures[] = 'Token authentication failed before logout.';
}

$authService->logout($token);
if ($authService->authenticateFromToken($token) !== null) {
    $failures[] = 'Revoked session token must not authenticate after logout.';
}

try {
    $authService->login(['email' => 'student@example.com', 'password' => 'WrongPass']);
    $failures[] = 'Invalid password must throw 401.';
} catch (ApiException $e) {
    if ($e->status !== 401) {
        $failures[] = 'Invalid password should return 401.';
    }
}

$userRepo = new class implements UserRepository {
    public function findAll(): array { return []; }
    public function findById(string $userId): ?array { return null; }
    public function create(array $parameters): array { return []; }
    public function update(array $parameters): array { return []; }
    public function delete(string $userId): void {}
};
$userService = new UserService($userRepo, $crypto, $hasher, $mapper, $normalizer);
try {
    $userService->createUser(['name' => '', 'email' => 'bad-email']);
    $failures[] = 'Invalid user payload should raise 422.';
} catch (ApiException $e) {
    if ($e->status !== 422) {
        $failures[] = 'Invalid user payload should return 422.';
    }
}

if ($failures !== []) {
    fwrite(STDERR, implode("\n", $failures) . "\n");
    exit(1);
}

fwrite(STDOUT, "Identity use-case tests passed.\n");
