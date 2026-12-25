<?php

declare(strict_types=1);

namespace ExamHub\Analytics\Modules\Psychometrics\Domain;

final class CalibrationRun
{
    private const TRANSITIONS = [
        'queued' => ['running', 'cancelled'],
        'running' => ['converged', 'failed', 'cancelled'],
        'converged' => ['rolled_back'],
        'failed' => [],
        'cancelled' => [],
        'rolled_back' => [],
    ];

    public function __construct(
        public readonly string $id,
        public readonly string $constructId,
        public readonly string $requestedBy,
        public readonly string $model,
        public readonly string $datasetSha256,
        public readonly array $configuration,
        private string $status = 'queued',
        private int $version = 0,
    ) {
        if ($id === '' || $constructId === '' || $requestedBy === '' || !in_array($model, ['rasch', '2pl', '3pl'], true)
            || preg_match('/^[a-f0-9]{64}$/', $datasetSha256) !== 1) {
            throw new \InvalidArgumentException('Calibration run identity or provenance is invalid.');
        }
    }

    public function status(): string
    {
        return $this->status;
    }

    public function version(): int
    {
        return $this->version;
    }

    public function transition(string $nextStatus): void
    {
        if (!in_array($nextStatus, self::TRANSITIONS[$this->status] ?? [], true)) {
            throw new \DomainException(sprintf('Calibration run cannot transition from %s to %s.', $this->status, $nextStatus));
        }
        $this->status = $nextStatus;
        $this->version++;
    }
}
