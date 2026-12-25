<?php

declare(strict_types=1);

namespace ExamHub\Analytics\Modules\Psychometrics\Application;

use ExamHub\Analytics\Modules\Psychometrics\Domain\HistoricalResponseMatrixBuilder;
use ExamHub\Analytics\Modules\Psychometrics\Domain\PsychometricRepository;
use ExamHub\SharedKernel\Support\ApiException;

final class PsychometricService
{
    public function __construct(
        private PsychometricRepository $repository,
        private HistoricalResponseMatrixBuilder $matrixBuilder,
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

    public function enqueueCalibration(array $user, string $constructId, array $input): array
    {
        $role = (string) ($user['role'] ?? '');
        $userId = (string) ($user['id'] ?? '');
        $examId = trim((string) ($input['examId'] ?? ''));
        $model = (string) ($input['model'] ?? 'rasch');
        if (!in_array($role, ['teacher', 'admin'], true) || $constructId === '' || $examId === '') {
            throw new ApiException(422, 'Calibration request identity is invalid.');
        }
        if ($model !== 'rasch') {
            throw new ApiException(422, 'The production calibration queue currently accepts the fixed-discrimination Rasch model.');
        }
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
        $matrix = $this->matrixBuilder->build([$exam], $historical['attempts']);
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
        if ($items === [] || count($responseRows) < 200) {
            throw new ApiException(422, 'Calibration requires at least 200 completed attempts with scorable responses; this is an operational safeguard for the current worker.');
        }
        $revisionByItem = [];
        foreach ($items as $item) {
            $revisionByItem[$item['itemId']] = $item['revision'];
        }
        $dataset = ['itemIds' => array_column($items, 'itemId'), 'revisionByItem' => $revisionByItem, 'responses' => $responseRows];
        $datasetSha256 = hash('sha256', json_encode($dataset, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        $configuration = [
            'examId' => $examId,
            'itemIds' => array_column($items, 'itemId'),
            'revisionByItem' => $revisionByItem,
            'quadratureOrder' => 21,
            'minimumSampleSize' => 200,
            'latentPrior' => ['distribution' => 'normal', 'mean' => 0.0, 'standardDeviation' => 1.0],
        ];
        $run = $this->repository->enqueueCalibration([
            'id' => self::uuid(), 'constructId' => $constructId, 'requestedBy' => $userId,
            'role' => $role, 'model' => $model, 'datasetSha256' => $datasetSha256,
            'configurationJson' => json_encode($configuration, JSON_THROW_ON_ERROR), 'sampleSize' => count($responseRows),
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

    private static function uuid(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);
        $hex = bin2hex($bytes);
        return sprintf('%s-%s-%s-%s-%s', substr($hex, 0, 8), substr($hex, 8, 4), substr($hex, 12, 4), substr($hex, 16, 4), substr($hex, 20));
    }
}
