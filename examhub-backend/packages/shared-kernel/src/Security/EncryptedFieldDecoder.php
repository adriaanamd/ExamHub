<?php

declare(strict_types=1);

namespace ExamHub\SharedKernel\Security;

use ExamHub\SharedKernel\Support\ValueNormalizer;

final class EncryptedFieldDecoder
{
    public function __construct(
        private AesGcmCrypto $crypto,
        private ValueNormalizer $normalizer,
    ) {
    }

    /**
     * @param array<string, mixed> $row
     */
    public function decryptField(
        array $row,
        string $ciphertextKey,
        string $ivKey,
        string $tagKey,
        string $legacyKey,
    ): ?string {
        return $this->crypto->decryptValue(
            $this->normalizer->nullableString($row[$ciphertextKey] ?? null),
            $this->normalizer->nullableString($row[$ivKey] ?? null),
            $this->normalizer->nullableString($row[$tagKey] ?? null),
            $this->normalizer->nullableString($row[$legacyKey] ?? null),
        );
    }

    /**
     * @param array<string, mixed> $answer
     */
    public function decryptAnswer(array $answer): string
    {
        $ciphertext = $this->normalizer->nullableString($answer['answerCiphertext'] ?? null);
        $iv = $this->normalizer->nullableString($answer['answerIv'] ?? null);
        $tag = $this->normalizer->nullableString($answer['answerTag'] ?? null);
        $legacyAnswer = array_key_exists('answer', $answer) ? (string) ($answer['answer'] ?? '') : null;

        if ($ciphertext !== null || $iv !== null || $tag !== null) {
            $resolved = $this->crypto->decryptFromParts($ciphertext, $iv, $tag);
            return $resolved ?? '[decryption_failed]';
        }

        if ($legacyAnswer === null || $legacyAnswer === '') {
            return '';
        }

        $resolved = $this->crypto->decryptLegacy($legacyAnswer);
        return $resolved ?? $legacyAnswer;
    }
}
