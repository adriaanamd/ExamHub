<?php

declare(strict_types=1);

namespace ExamHub\Analytics\Modules\Psychometrics\Application;

use ExamHub\Analytics\Modules\Psychometrics\Domain\HistoricalResponseMatrixBuilder;
use ExamHub\Analytics\Modules\Psychometrics\Domain\PsychometricRepository;
use ExamHub\SharedKernel\Security\AesGcmCrypto;
use ExamHub\SharedKernel\Support\ApiException;

final class PsychometricService
{
    /** Operational guards only; they are not universal statistical sufficiency thresholds. */
    private const MODEL_MINIMUM_SAMPLE_SIZE = ['rasch' => 200, '2pl' => 500, '3pl' => 1000];

    public function __construct(
        private PsychometricRepository $repository,
        private HistoricalResponseMatrixBuilder $matrixBuilder,
        private AesGcmCrypto $crypto,
    ) {
    }

    /** @return array<int, array<string, mixed>> */
    public function listConstructs(array $user): array
    {
        return $this->repository->listConstructs((string) ($user['role'] ?? ''), (string) ($user['id'] ?? ''));
    }

    public function createConstruct(array $user, array $input): array
    {
        $constructKey = trim((string) ($input['constructKey'] ?? ''));
        $displayName = trim((string) ($input['displayName'] ?? ''));
        $subject = trim((string) ($input['subject'] ?? ''));
        if (!in_array((string) ($user['role'] ?? ''), ['teacher', 'admin'], true)
            || $constructKey === '' || strlen($constructKey) > 96
            || $displayName === '' || strlen($displayName) > 191
            || $subject === '' || strlen($subject) > 191) {
            throw new ApiException(422, 'Construct identity or owner role is invalid.');
        }
        $row = $this->repository->createConstruct([
            'id' => self::uuid(),
            'ownerUserId' => (string) $user['id'],
            'constructKey' => $constructKey,
            'displayName' => $displayName,
            'subject' => $subject,
            'description' => trim((string) ($input['description'] ?? '')),
        ]);
        return $row ?? throw new \RuntimeException('Psychometric construct could not be created.');
    }

    public function enqueueCalibration(
        array $user,
        string $constructId,
        array $input,
        array $invalidatedStudentIds = [],
    ): array
    {
        $role = (string) ($user['role'] ?? '');
        $userId = (string) ($user['id'] ?? '');
        $examId = trim((string) ($input['examId'] ?? ''));
        $model = (string) ($input['model'] ?? 'rasch');
        if (!in_array($role, ['teacher', 'admin'], true) || $constructId === '' || $examId === '') {
            throw new ApiException(422, 'Calibration request identity is invalid.');
        }
        if (!in_array($model, ['rasch', '2pl', '3pl'], true)) {
            throw new ApiException(422, 'Calibration model must be rasch, 2pl, or 3pl.');
        }
        $minimumSampleSize = self::MODEL_MINIMUM_SAMPLE_SIZE[$model];
        $construct = $this->repository->findConstruct($constructId, $role, $userId);
        if ($construct === null) {
            throw new ApiException(404, 'Psychometric construct was not found for this owner.');
        }
        $historical = $this->repository->getHistoricalExam($examId, $role, $userId);
        $exam = $historical['exam'];
        if (!is_array($exam)) {
            throw new ApiException(404, 'Historical examination was not found for this owner.');
        }
        if (strcasecmp(trim((string) ($construct['subject'] ?? '')), trim((string) ($exam['subject'] ?? ''))) !== 0) {
            throw new ApiException(422, 'Calibration cannot pool a construct with an exam from a different subject.');
        }
        $invalidatedSet = array_fill_keys(array_filter(array_map('strval', $invalidatedStudentIds)), true);
        $excludedInvalidatedAttemptCount = 0;
        $attempts = $historical['attempts'];
        foreach ($attempts as &$attempt) {
            $studentId = trim((string) ($attempt['studentId'] ?? ''));
            if ($studentId === '') {
                throw new ApiException(422, 'Calibration requires student-linked historical attempts so integrity invalidations can be excluded.');
            }
            if (isset($invalidatedSet[$studentId])) {
                $attempt['invalidated'] = true;
                $excludedInvalidatedAttemptCount++;
            }
        }
        unset($attempt);
        $matrix = $this->matrixBuilder->build([$exam], $attempts);
        $items = [];
        foreach ($matrix['items'] as $item) {
            $items[] = $item;
        }
        $responseRows = [];
        foreach ($matrix['attempts'] as $attempt) {
            $row = [];
            $observed = false;
            foreach ($items as $item) {
                $key = hash('sha256', $item['examId'] . "\0" . $item['itemId']);
                $state = $attempt['states'][$key]['state'] ?? 'missing';
                $score = match ($state) {
                    'observed_correct' => 1,
                    'observed_incorrect' => 0,
                    default => null,
                };
                $row[$item['itemId']] = $score;
                $observed = $observed || $score !== null;
            }
            if ($observed) {
                $responseRows[] = $row;
            }
        }
        if ($items === [] || count($responseRows) < $minimumSampleSize) {
            throw new ApiException(422, sprintf(
                'Calibration model %s requires at least %d completed attempts with scorable responses under the current operational safeguard.',
                $model,
                $minimumSampleSize,
            ));
        }
        if (count($items) > 5000 || count($responseRows) > 100000
            || count($items) * count($responseRows) > 5000000) {
            throw new ApiException(422, 'Calibration response matrix exceeds the worker resource limits.');
        }
        $revisionByItem = [];
        foreach ($items as $item) {
            $revisionByItem[$item['itemId']] = $item['revision'];
        }
        $dataset = ['itemIds' => array_column($items, 'itemId'), 'revisionByItem' => $revisionByItem, 'responses' => $responseRows];
        $datasetJson = json_encode($dataset, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (strlen($datasetJson) > 11 * 1024 * 1024) {
            throw new ApiException(422, 'Calibration response matrix exceeds the encrypted dataset storage limit.');
        }
        $encryptedDataset = $this->crypto->encrypt($datasetJson);
        if ($encryptedDataset === null) {
            throw new \RuntimeException('Calibration response matrix could not be encrypted.');
        }
        $datasetSha256 = hash('sha256', $datasetJson);
        $configuration = [
            'examId' => $examId,
            'itemIds' => array_column($items, 'itemId'),
            'revisionByItem' => $revisionByItem,
            'quadratureOrder' => 21,
            'minimumSampleSize' => $minimumSampleSize,
            'latentPrior' => ['distribution' => 'normal', 'mean' => 0.0, 'standardDeviation' => 1.0],
            'excludedInvalidatedAttemptCount' => $excludedInvalidatedAttemptCount,
        ];
        $run = $this->repository->enqueueCalibration([
            'id' => self::uuid(), 'constructId' => $constructId, 'requestedBy' => $userId,
            'role' => $role, 'model' => $model, 'datasetSha256' => $datasetSha256,
            'configurationJson' => json_encode($configuration, JSON_THROW_ON_ERROR), 'sampleSize' => count($responseRows),
            'payloadCiphertext' => $encryptedDataset['ciphertext'],
            'payloadIv' => $encryptedDataset['iv'],
            'payloadTag' => $encryptedDataset['tag'],
        ]);
        return $run ?? throw new \RuntimeException('Calibration run was not queued.');
    }

    public function getCalibration(array $user, string $runId): array
    {
        $result = $this->repository->getCalibration($runId, (string) ($user['role'] ?? ''), (string) ($user['id'] ?? ''));
        return $result['run'] === null ? throw new ApiException(404, 'Calibration run was not found for this owner.') : $result;
    }

    public function listItems(array $user, string $constructId): array
    {
        $items = $this->repository->listItems($constructId, (string) ($user['role'] ?? ''), (string) ($user['id'] ?? ''));
        if ($items === []) {
            $construct = $this->repository->findConstruct($constructId, (string) ($user['role'] ?? ''), (string) ($user['id'] ?? ''));
            if ($construct === null) {
                throw new ApiException(404, 'Psychometric construct was not found for this owner.');
            }
        }
        return $items;
    }

    /** @param array<string, mixed> $user @param array<string, mixed> $input @return array<string, mixed> */
    public function reviewCalibrationItem(array $user, string $runId, string $itemId, array $input): array
    {
        [$role, $userId] = self::lifecycleActor($user);
        $revisionSha256 = strtolower(trim((string) ($input['revisionSha256'] ?? '')));
        $status = (string) ($input['status'] ?? '');
        $reviewNotes = trim((string) ($input['reviewNotes'] ?? ''));
        if ($runId === '' || $itemId === '' || preg_match('/^[a-f0-9]{64}$/', $revisionSha256) !== 1
            || !in_array($status, ['eligible', 'flagged', 'retired'], true) || strlen($reviewNotes) > 1000) {
            throw new ApiException(422, 'Calibration item review input is invalid.');
        }
        $result = $this->repository->reviewCalibrationItem([
            'runId' => $runId,
            'itemId' => $itemId,
            'revisionSha256' => $revisionSha256,
            'status' => $status,
            'reviewNotes' => $reviewNotes,
            'role' => $role,
            'userId' => $userId,
        ]);
        return self::requireLifecycleOutcome($result, ['reviewed'], [
            'run_not_converged' => [409, 'Only converged calibration runs can be reviewed.'],
            'item_not_eligible' => [422, 'This item does not meet the calibration review safeguards.'],
            'retired_item' => [409, 'A retired item revision cannot return to the production calibrated bank.'],
            'invalid_request' => [422, 'Calibration item review input is invalid.'],
        ], 'Calibration item was not found for this owner.');
    }

    /** @param array<string, mixed> $user @return array<string, mixed> */
    public function activateCalibration(array $user, string $runId, array $input = []): array
    {
        [$role, $userId] = self::lifecycleActor($user);
        $reviewNotes = trim((string) ($input['reviewNotes'] ?? ''));
        if ($runId === '' || strlen($reviewNotes) > 1000) {
            throw new ApiException(422, 'Calibration activation input is invalid.');
        }
        $result = $this->repository->activateCalibration($runId, $reviewNotes, $role, $userId);
        return self::requireLifecycleOutcome($result, ['activated', 'already_active'], [
            'run_not_converged' => [409, 'Only converged calibration runs can be activated.'],
            'no_eligible_items' => [422, 'Review at least one sufficiently calibrated item before activation.'],
            'invalid_request' => [422, 'Calibration activation input is invalid.'],
        ], 'Calibration run was not found for this owner.');
    }

    /** @param array<string, mixed> $user @return array<string, mixed> */
    public function rollbackCalibration(array $user, string $constructId, array $input = []): array
    {
        [$role, $userId] = self::lifecycleActor($user);
        $reviewNotes = trim((string) ($input['reviewNotes'] ?? ''));
        if ($constructId === '' || strlen($reviewNotes) > 1000) {
            throw new ApiException(422, 'Calibration rollback input is invalid.');
        }
        $result = $this->repository->rollbackCalibration($constructId, $reviewNotes, $role, $userId);
        return self::requireLifecycleOutcome($result, ['rolled_back'], [
            'no_previous_calibration' => [409, 'No previous calibration is available to restore.'],
            'previous_calibration_unavailable' => [409, 'The previous calibration is no longer eligible for production.'],
            'invalid_request' => [422, 'Calibration rollback input is invalid.'],
        ], 'Psychometric construct was not found for this owner.');
    }

    /** @param array<string, mixed> $user @return array{string, string} */
    private static function lifecycleActor(array $user): array
    {
        $role = (string) ($user['role'] ?? '');
        $userId = trim((string) ($user['id'] ?? ''));
        if (!in_array($role, ['teacher', 'admin'], true) || $userId === '') {
            throw new ApiException(403, 'Calibration lifecycle changes require an authorized teacher or administrator.');
        }
        return [$role, $userId];
    }

    /**
     * @param array<string, mixed>|null $result
     * @param array<int, string> $successOutcomes
     * @param array<string, array{int, string}> $failureOutcomes
     * @return array<string, mixed>
     */
    private static function requireLifecycleOutcome(
        ?array $result,
        array $successOutcomes,
        array $failureOutcomes,
        string $notFoundMessage,
    ): array {
        $outcome = (string) ($result['outcome'] ?? '');
        if ($outcome === 'not_found' || $result === null) {
            throw new ApiException(404, $notFoundMessage);
        }
        if (in_array($outcome, $successOutcomes, true)) {
            return $result;
        }
        if (isset($failureOutcomes[$outcome])) {
            [$status, $message] = $failureOutcomes[$outcome];
            throw new ApiException($status, $message);
        }
        throw new \RuntimeException('Calibration lifecycle operation returned an unknown outcome.');
    }

    private static function uuid(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);
        $hex = bin2hex($bytes);
        return sprintf('%s-%s-%s-%s-%s', substr($hex, 0, 8), substr($hex, 8, 4), substr($hex, 12, 4), substr($hex, 16, 4), substr($hex, 20));
    }
}
