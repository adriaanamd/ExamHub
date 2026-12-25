<?php

declare(strict_types=1);

namespace ExamHub\Analytics\Modules\Psychometrics\Domain;

final class CalibratedItem
{
    private const STATES = ['uncalibrated', 'provisional', 'calibrated', 'flagged', 'retired'];

    public function __construct(
        public readonly string $itemId,
        private string $revisionSha256,
        private string $status = 'uncalibrated',
        private ?string $calibrationRunId = null,
    ) {
        if ($itemId === '' || preg_match('/^[a-f0-9]{64}$/', $revisionSha256) !== 1
            || !in_array($status, self::STATES, true)) {
            throw new \InvalidArgumentException('Calibrated item identity or lifecycle state is invalid.');
        }
    }

    public function status(): string
    {
        return $this->status;
    }

    public function revisionSha256(): string
    {
        return $this->revisionSha256;
    }

    public function calibrationRunId(): ?string
    {
        return $this->calibrationRunId;
    }

    public function applyCalibration(string $runId, string $revisionSha256, bool $diagnosticsPass): void
    {
        if ($this->status === 'retired' || $runId === '' || !hash_equals($this->revisionSha256, $revisionSha256)) {
            throw new \DomainException('Calibration does not match the active item revision.');
        }
        $this->calibrationRunId = $runId;
        $this->status = $diagnosticsPass ? 'calibrated' : 'flagged';
    }

    public function recordProvisional(string $runId, string $revisionSha256): void
    {
        if ($this->status === 'retired' || $runId === '' || !hash_equals($this->revisionSha256, $revisionSha256)) {
            throw new \DomainException('Provisional calibration does not match the active item revision.');
        }
        $this->calibrationRunId = $runId;
        $this->status = 'provisional';
    }

    public function reviseContent(string $newRevisionSha256): void
    {
        if (preg_match('/^[a-f0-9]{64}$/', $newRevisionSha256) !== 1) {
            throw new \InvalidArgumentException('Revision hash must be a SHA-256 hex digest.');
        }
        if (!hash_equals($this->revisionSha256, $newRevisionSha256)) {
            $this->revisionSha256 = $newRevisionSha256;
            $this->calibrationRunId = null;
            $this->status = 'retired';
        }
    }
}
