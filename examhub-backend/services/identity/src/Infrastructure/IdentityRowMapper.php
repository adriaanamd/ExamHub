<?php

declare(strict_types=1);

namespace ExamHub\Identity\Infrastructure;

use ExamHub\Identity\Application\UserPayloadMapper;
use ExamHub\SharedKernel\Security\EncryptedFieldDecoder;

final class IdentityRowMapper implements UserPayloadMapper
{
    public function __construct(private EncryptedFieldDecoder $decoder)
    {
    }

    public function mapUserRow(array $row): array
    {
        return [
            'id' => (string) ($row['id'] ?? ''),
            'name' => (string) ($row['name'] ?? ''),
            'email' => (string) ($row['email'] ?? ''),
            'role' => (string) ($row['role'] ?? 'student'),
            'joinedAt' => (string) ($row['joinedAt'] ?? date('Y-m-d')),
            'department' => $this->decoder->decryptField($row, 'departmentCiphertext', 'departmentIv', 'departmentTag', 'departmentEnc'),
            'phone' => $this->decoder->decryptField($row, 'phoneCiphertext', 'phoneIv', 'phoneTag', 'phoneEnc'),
            'bio' => $this->decoder->decryptField($row, 'bioCiphertext', 'bioIv', 'bioTag', 'bioEnc'),
        ];
    }
}
