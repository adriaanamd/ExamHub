<?php

declare(strict_types=1);

namespace ExamHub\Assessment\Modules\Adaptive\Application;

final class ExactAnswerScorer
{
    /** @param array<string, mixed> $item */
    public function isCorrect(mixed $response, array $item): bool
    {
        if (!array_key_exists('answerKey', $item)) {
            throw new \InvalidArgumentException('Active adaptive item has no server-side answer key.');
        }
        return $this->canonical($response) === $this->canonical($item['answerKey']);
    }

    private function canonical(mixed $value): string
    {
        if (is_array($value)) {
            if (!array_is_list($value)) {
                ksort($value, SORT_STRING);
            }
            foreach ($value as $key => $part) {
                $value[$key] = $this->canonical($part);
            }
        } elseif (is_object($value) || is_resource($value)) {
            throw new \InvalidArgumentException('Adaptive responses must contain JSON-compatible values.');
        }
        return json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}
