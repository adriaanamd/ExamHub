<?php

declare(strict_types=1);

namespace ExamHub\Analytics\Modules\Psychometrics\Application;

use ExamHub\Analytics\Modules\Psychometrics\Domain\CalibrationRunner;
use ExamHub\SharedKernel\Database\RoutineGateway;
use ExamHub\SharedKernel\Security\AesGcmCrypto;
use JsonException;
use RuntimeException;
use Throwable;

final class CalibrationJobProcessor
{
    public function __construct(
        private RoutineGateway $gateway,
        private AesGcmCrypto $crypto,
        private CalibrationRunner $process,
    ) {
    }

    /** @return array{claimed: bool, runId?: string, status?: string, itemCount?: int} */
    public function processNext(): array
    {
        $job = $this->gateway->call('sp_psychometric_calibration_claim')[0] ?? null;
        if (!is_array($job)) {
            return ['claimed' => false];
        }
        $runId = (string) ($job['id'] ?? '');
        if ($runId === '') {
            throw new RuntimeException('Calibration claim returned no run identifier.');
        }

        try {
            $result = $this->fitClaimedJob($job);
            $items = $result['items'];
            $configuration = $result['configuration'];
            foreach ($items as $item) {
                $itemId = (string) $item['itemId'];
                $standardErrors = [
                    'difficulty' => $item['difficultyStandardError'] ?? null,
                    'discrimination' => $item['discriminationStandardError'] ?? null,
                    'guessing' => $item['guessingStandardError'] ?? null,
                ];
                $itemStatus = (string) ($item['status'] ?? 'provisional');
                $eligibility = $itemStatus === 'boundary_estimate' ? 'flagged' : 'provisional';
                $fitStatistics = array_merge([
                    'calibrationStatus' => $itemStatus,
                    'model' => (string) $job['model'],
                ], is_array($item['fitStatistics'] ?? null) ? $item['fitStatistics'] : []);
                $this->gateway->call('sp_psychometric_calibration_item_upsert', [
                    $runId,
                    $itemId,
                    (string) $configuration['revisionByItem'][$itemId],
                    $item['difficulty'],
                    $item['discrimination'],
                    $item['guessing'],
                    $item['difficultyStandardError'] ?? null,
                    $item['discriminationStandardError'] ?? null,
                    $item['guessingStandardError'] ?? null,
                    (int) $item['validResponseCount'],
                    json_encode($standardErrors, JSON_THROW_ON_ERROR),
                    json_encode($fitStatistics, JSON_THROW_ON_ERROR),
                    $eligibility,
                ]);
            }

            $diagnostics = $result['diagnostics'];
            $converged = $diagnostics['converged'] === true;
            $status = $converged ? 'converged' : 'failed';
            $failureCode = $converged ? null : 'maximum_iterations_reached';
            $this->gateway->call('sp_psychometric_calibration_complete', [
                $runId,
                $status,
                json_encode($diagnostics, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                (int) ($diagnostics['iterations'] ?? 0),
                self::nullableFinite($diagnostics['logLikelihood'] ?? null),
                self::nullableFinite($diagnostics['convergenceDelta'] ?? null),
                'examhub-psychometrics-worker/1',
                $failureCode,
            ]);
            return ['claimed' => true, 'runId' => $runId, 'status' => $status, 'itemCount' => count($items)];
        } catch (Throwable $error) {
            $failureCode = self::failureCode($error);
            $this->gateway->call('sp_psychometric_calibration_fail', [$runId, $failureCode]);
            return ['claimed' => true, 'runId' => $runId, 'status' => 'failed', 'itemCount' => 0];
        }
    }

    /** @param array<string, mixed> $job @return array{items: array<int, array<string, mixed>>, configuration: array<string, mixed>, diagnostics: array<string, mixed>} */
    private function fitClaimedJob(array $job): array
    {
        $encrypted = [$job['payloadCiphertext'] ?? null, $job['payloadIv'] ?? null, $job['payloadTag'] ?? null];
        if (!is_string($encrypted[0]) || !is_string($encrypted[1]) || !is_string($encrypted[2])) {
            throw new RuntimeException('calibration_payload_missing');
        }
        $datasetJson = $this->crypto->decryptFromParts($encrypted[0], $encrypted[1], $encrypted[2]);
        if (!is_string($datasetJson) || !hash_equals((string) ($job['datasetSha256'] ?? ''), hash('sha256', $datasetJson))) {
            throw new RuntimeException('calibration_dataset_hash_mismatch');
        }
        try {
            $dataset = json_decode($datasetJson, true, 512, JSON_THROW_ON_ERROR);
            $configuration = json_decode((string) ($job['configuration'] ?? ''), true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new RuntimeException('calibration_dataset_invalid_json');
        }
        if (!is_array($dataset) || !is_array($configuration)
            || !is_array($dataset['itemIds'] ?? null) || !is_array($dataset['responses'] ?? null)
            || !is_array($dataset['revisionByItem'] ?? null)
            || count($dataset['itemIds']) !== count($dataset['revisionByItem'])) {
            throw new RuntimeException('calibration_dataset_invalid_shape');
        }
        foreach ($dataset['itemIds'] as $itemId) {
            if (!is_string($itemId) || !isset($dataset['revisionByItem'][$itemId])) {
                throw new RuntimeException('calibration_dataset_revision_missing');
            }
        }
        $minimumSampleSize = (int) ($configuration['minimumSampleSize'] ?? 200);
        $quadratureOrder = (int) ($configuration['quadratureOrder'] ?? 21);
        $input = $dataset + [
            'model' => (string) ($job['model'] ?? 'rasch'),
            'limits' => [
                'min_calibration_n' => $minimumSampleSize,
                'quadrature_order' => $quadratureOrder,
            ],
        ];
        $runId = (string) $job['id'];
        $result = $this->process->fit($input, function () use ($runId): bool {
            $row = $this->gateway->call('sp_psychometric_calibration_renew_lease', [$runId])[0] ?? null;
            return (int) ($row['renewed'] ?? 0) === 1;
        });
        if (($result['model'] ?? null) !== ($job['model'] ?? null)
            || !is_array($result['items'] ?? null) || !is_bool($result['converged'] ?? null)) {
            throw new RuntimeException('calibration_worker_result_shape_invalid');
        }

        $expected = array_fill_keys($dataset['itemIds'], true);
        $seen = [];
        foreach ($result['items'] as $item) {
            if (!is_array($item) || !is_string($item['itemId'] ?? null)
                || !isset($expected[$item['itemId']]) || isset($seen[$item['itemId']])) {
                throw new RuntimeException('calibration_worker_item_set_invalid');
            }
            $seen[$item['itemId']] = true;
            foreach (['difficulty', 'discrimination', 'guessing'] as $parameter) {
                if (!is_numeric($item[$parameter] ?? null) || !is_finite((float) $item[$parameter])) {
                    throw new RuntimeException('calibration_worker_parameter_invalid');
                }
            }
            if ((int) ($item['validResponseCount'] ?? -1) < 0) {
                throw new RuntimeException('calibration_worker_response_count_invalid');
            }
        }
        if (count($seen) !== count($expected)) {
            throw new RuntimeException('calibration_worker_item_set_incomplete');
        }
        $diagnostics = $result;
        unset($diagnostics['items']);
        return ['items' => $result['items'], 'configuration' => $configuration, 'diagnostics' => $diagnostics];
    }

    private static function nullableFinite(mixed $value): ?float
    {
        return is_numeric($value) && is_finite((float) $value) ? (float) $value : null;
    }

    private static function failureCode(Throwable $error): string
    {
        $code = $error->getMessage();
        return preg_match('/^[a-z0-9_]{1,64}$/', $code) === 1 ? $code : 'calibration_worker_failed';
    }
}
