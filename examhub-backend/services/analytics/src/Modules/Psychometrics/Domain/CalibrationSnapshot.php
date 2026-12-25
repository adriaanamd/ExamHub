<?php

declare(strict_types=1);

namespace ExamHub\Analytics\Modules\Psychometrics\Domain;

final class CalibrationSnapshot
{
    /** @param array<string, float|null> $parameters
     *  @param array<string, float|int|bool|string|null> $fitStatistics
     */
    public function __construct(
        public readonly string $itemId,
        public readonly string $revisionSha256,
        public readonly string $calibrationRunId,
        public readonly string $model,
        public readonly int $sampleSize,
        public readonly array $parameters,
        public readonly ?float $difficultyStandardError,
        public readonly array $fitStatistics,
        public readonly string $status,
    ) {
        if ($itemId === '' || $calibrationRunId === ''
            || preg_match('/^[a-f0-9]{64}$/', $revisionSha256) !== 1
            || !in_array($model, ['rasch', '2pl', '3pl'], true)
            || !in_array($status, ['provisional', 'calibrated', 'flagged', 'retired'], true)
            || $sampleSize < 0) {
            throw new \InvalidArgumentException('Calibration snapshot metadata is invalid.');
        }
        foreach ($parameters as $value) {
            if ($value !== null && !is_finite($value)) {
                throw new \InvalidArgumentException('Snapshot parameters must be finite or null.');
            }
        }
        if ($difficultyStandardError !== null
            && (!is_finite($difficultyStandardError) || $difficultyStandardError < 0.0)) {
            throw new \InvalidArgumentException('Snapshot uncertainty must be finite and nonnegative.');
        }
    }

    public function eligibleForProduction(int $minimumSampleSize, float $maximumDifficultyStandardError): bool
    {
        if ($minimumSampleSize < 1 || !is_finite($maximumDifficultyStandardError)
            || $maximumDifficultyStandardError < 0.0 || $this->status !== 'calibrated'
            || $this->sampleSize < $minimumSampleSize || $this->difficultyStandardError === null
            || $this->difficultyStandardError > $maximumDifficultyStandardError
            || !isset($this->parameters['difficulty'])) {
            return false;
        }
        if ($this->model !== 'rasch'
            && (!isset($this->parameters['discrimination']) || $this->parameters['discrimination'] <= 0.0)) {
            return false;
        }
        if ($this->model === '3pl'
            && (!isset($this->parameters['guessing']) || $this->parameters['guessing'] < 0.0
                || $this->parameters['guessing'] >= 1.0)) {
            return false;
        }
        return ($this->fitStatistics['diagnosticsPass'] ?? false) === true;
    }

    public function eligibleForPilot(): bool
    {
        return in_array($this->status, ['provisional', 'calibrated'], true)
            && isset($this->parameters['difficulty']);
    }
}
