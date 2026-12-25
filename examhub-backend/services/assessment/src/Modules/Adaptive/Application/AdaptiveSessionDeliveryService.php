<?php

declare(strict_types=1);

namespace ExamHub\Assessment\Modules\Adaptive\Application;

use ExamHub\Assessment\Modules\Adaptive\Domain\AdaptiveSessionRepository;

final class AdaptiveSessionDeliveryService
{
    public function __construct(private AdaptiveSessionRepository $repository)
    {
    }

    /** @return array{sessionId: string, item: array<string, mixed>, administeredCount: int} */
    public function deliver(
        string $studentId,
        string $sessionId,
        string $selectedItemId,
        string $itemRevisionSha256,
        string $exposureWindow,
        int $maximumExposure,
    ): array {
        if ($selectedItemId === '' || strlen($itemRevisionSha256) !== 64 || $exposureWindow === '' || $maximumExposure < 1) {
            throw new \InvalidArgumentException('Adaptive item reservation inputs are invalid.');
        }
        $session = $this->repository->findForStudent($sessionId, $studentId);
        if ($session === null) {
            throw new \RuntimeException('Adaptive session was not found for this student.');
        }
        if (($session['state'] ?? '') !== 'active') {
            throw new \RuntimeException('Adaptive session is not active.');
        }
        if (($session['activeItemId'] ?? null) === null) {
            $claim = $this->repository->claimNextItem(
                $sessionId,
                $studentId,
                (int) ($session['version'] ?? -1),
                $selectedItemId,
                $itemRevisionSha256,
                $exposureWindow,
                $maximumExposure,
            );
            if (!in_array($claim['status'] ?? '', ['claimed', 'resumed'], true)) {
                throw new \RuntimeException('Adaptive item could not be reserved under current session constraints.');
            }
            $session = $this->repository->findForStudent($sessionId, $studentId);
        }
        $activeItem = $session['activeItem'] ?? null;
        if (!is_array($activeItem) || (string) ($activeItem['itemId'] ?? '') !== (string) ($session['activeItemId'] ?? '')) {
            throw new \RuntimeException('The active adaptive item snapshot is unavailable.');
        }
        return [
            'sessionId' => $sessionId,
            'item' => $this->studentSafeItem($activeItem),
            'administeredCount' => count(is_array($session['history'] ?? null) ? $session['history'] : []),
        ];
    }

    /** @param array<string, mixed> $item @return array<string, mixed> */
    private function studentSafeItem(array $item): array
    {
        $safe = [
            'id' => (string) $item['itemId'],
            'text' => (string) ($item['text'] ?? ''),
            'type' => (string) ($item['type'] ?? ''),
        ];
        foreach (['options', 'topic', 'learningObjective'] as $field) {
            if (array_key_exists($field, $item)) {
                $safe[$field] = $item[$field];
            }
        }
        return $safe;
    }
}
