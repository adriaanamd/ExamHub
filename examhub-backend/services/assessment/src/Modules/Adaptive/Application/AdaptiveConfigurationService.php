<?php

declare(strict_types=1);

namespace ExamHub\Assessment\Modules\Adaptive\Application;

use ExamHub\Assessment\Modules\Adaptive\Domain\AdaptiveExamConfiguration;
use ExamHub\Assessment\Modules\Adaptive\Domain\AdaptiveExamConfigurationRepository;
use ExamHub\Assessment\Modules\Adaptive\Domain\ContentQuotaFeasibility;
use ExamHub\Assessment\Modules\Exams\Domain\ExamRepository;
use ExamHub\SharedKernel\Support\ApiException;

final class AdaptiveConfigurationService
{
    public function __construct(
        private AdaptiveExamConfigurationRepository $repository,
        private ExamRepository $exams,
        private ContentQuotaFeasibility $feasibilityChecker,
    ) {
    }

    /** @param array<string, mixed> $user @param array<string, mixed> $input @return array<string, mixed> */
    public function saveDraft(array $user, string $examId, array $input): array
    {
        $role = (string) ($user['role'] ?? '');
        $userId = (string) ($user['id'] ?? '');
        $constructId = trim((string) ($input['constructId'] ?? ''));
        $calibrationRunId = trim((string) ($input['calibrationRunId'] ?? ''));
        if (!in_array($role, ['teacher', 'admin'], true) || $userId === '' || $examId === '' || $constructId === '' || $calibrationRunId === '') {
            throw new ApiException(422, 'Adaptive examination identity is invalid.');
        }
        $topicQuotas = is_array($input['topicQuotas'] ?? null) ? $input['topicQuotas'] : [];
        $mandatoryItemIds = $this->stringList($input['mandatoryItemIds'] ?? []);
        $excludedItemIds = $this->stringList($input['excludedItemIds'] ?? []);
        try {
            $configuration = new AdaptiveExamConfiguration(
            examId: $examId,
            constructId: $constructId,
            selectionStrategy: (string) ($input['selectionStrategy'] ?? 'max_information'),
            abilityEstimator: (string) ($input['abilityEstimator'] ?? 'eap'),
            minimumLength: (int) ($input['minimumLength'] ?? 10),
            maximumLength: (int) ($input['maximumLength'] ?? 30),
            precisionTarget: (float) ($input['precisionTarget'] ?? 0.3),
            durationSeconds: (int) ($input['durationSeconds'] ?? 3600),
            topicQuotas: $topicQuotas,
            mandatoryItemIds: $mandatoryItemIds,
            excludedItemIds: $excludedItemIds,
            maximumExposure: (int) ($input['maximumExposure'] ?? 100),
            priorMean: (float) ($input['priorMean'] ?? 0.0),
            priorStandardDeviation: (float) ($input['priorStandardDeviation'] ?? 1.0),
            scaleSlope: (float) ($input['scaleSlope'] ?? 1.0),
            scaleIntercept: (float) ($input['scaleIntercept'] ?? 0.0),
            pilotMode: ($input['pilotMode'] ?? false) === true,
            resultReleasePolicy: (string) ($input['resultReleasePolicy'] ?? 'teacher_approval'),
            );
        } catch (\InvalidArgumentException $exception) {
            throw new ApiException(422, $exception->getMessage());
        }
        $exhaustionPolicy = (string) ($input['exhaustionPolicy'] ?? 'invalidate');
        if (!in_array($exhaustionPolicy, ['complete', 'invalidate'], true)) {
            throw new ApiException(422, 'Adaptive item exhaustion policy is invalid.');
        }
        $storedConfiguration = [
            'selectionStrategy' => $configuration->selectionStrategy,
            'abilityEstimator' => $configuration->abilityEstimator,
            'minimumLength' => $configuration->minimumLength,
            'maximumLength' => $configuration->maximumLength,
            'precisionTarget' => $configuration->precisionTarget,
            'durationSeconds' => $configuration->durationSeconds,
            'topicQuotas' => $configuration->topicQuotas,
            'mandatoryItemIds' => $configuration->mandatoryItemIds,
            'excludedItemIds' => $configuration->excludedItemIds,
            'maximumExposure' => $configuration->maximumExposure,
            'priorMean' => $configuration->priorMean,
            'priorStandardDeviation' => $configuration->priorStandardDeviation,
            'scaleSlope' => $configuration->scaleSlope,
            'scaleIntercept' => $configuration->scaleIntercept,
            'pilotMode' => $configuration->pilotMode,
            'resultReleasePolicy' => $configuration->resultReleasePolicy,
            'exhaustionPolicy' => $exhaustionPolicy,
            'randomesqueTopK' => max(1, min(20, (int) ($input['randomesqueTopK'] ?? 5))),
        ];
        $row = $this->repository->saveDraft($examId, $role, $userId, $constructId, $calibrationRunId, $storedConfiguration);
        if ($row === null) {
            throw new ApiException(404, 'Exam, construct, or calibration run was not found for this owner.');
        }
        return $this->mapConfiguration($row);
    }

    /** @param array<string, mixed> $user @return array<string, mixed> */
    public function getForUser(array $user, string $examId): array
    {
        $row = $this->repository->findForUser($examId, (string) ($user['role'] ?? ''), (string) ($user['id'] ?? ''));
        return $row === null ? throw new ApiException(404, 'Adaptive exam configuration was not found.') : $this->mapConfiguration($row);
    }

    /** @param array<string, mixed> $user @return array<string, mixed> */
    public function publish(array $user, string $examId): array
    {
        $role = (string) ($user['role'] ?? '');
        $userId = (string) ($user['id'] ?? '');
        $row = $this->repository->findForUser($examId, $role, $userId);
        if ($row === null) {
            throw new ApiException(404, 'Adaptive exam configuration was not found.');
        }
        $configuration = $this->decode($row['configuration'] ?? []);
        $examRow = $this->exams->findByIdForUser($examId, $role, $userId);
        if ($examRow === null) {
            throw new ApiException(404, 'Exam was not found for this owner.');
        }
        $questions = $this->decode($examRow['questions'] ?? []);
        $calibrations = $this->repository->listCalibrationItems($examId, $role, $userId);
        $byRevision = [];
        foreach ($calibrations as $item) {
            $itemId = (string) ($item['itemId'] ?? '');
            $revision = (string) ($item['revisionSha256'] ?? '');
            if ($itemId !== '' && $revision !== '') {
                $byRevision[$itemId][$revision] = $item;
            }
        }
        $feasibilityItems = [];
        $revisionRows = [];
        foreach ($questions as $question) {
            if (!is_array($question)) {
                continue;
            }
            $itemId = trim((string) ($question['id'] ?? ''));
            if ($itemId === '') {
                continue;
            }
            $revisionSource = $question['revision'] ?? $question['updatedAt'] ?? json_encode($question, JSON_THROW_ON_ERROR);
            $revision = hash('sha256', (string) $revisionSource);
            $calibration = $byRevision[$itemId][$revision] ?? null;
            $status = (string) ($calibration['eligibility'] ?? 'uncalibrated');
            $eligible = is_array($calibration) && ($status === 'eligible' || (($configuration['pilotMode'] ?? false) === true && $status === 'provisional'));
            $feasibilityItems[] = ['itemId' => $itemId, 'topic' => $question['topic'] ?? null, 'eligible' => $eligible];
            if ($eligible) {
                $revisionRows[] = [$itemId, $revision];
            }
        }
        $report = $this->feasibilityChecker->check(
            $feasibilityItems,
            is_array($configuration['topicQuotas'] ?? null) ? $configuration['topicQuotas'] : [],
            is_array($configuration['mandatoryItemIds'] ?? null) ? $configuration['mandatoryItemIds'] : [],
            is_array($configuration['excludedItemIds'] ?? null) ? $configuration['excludedItemIds'] : [],
            (int) ($configuration['minimumLength'] ?? 0),
            (int) ($configuration['maximumLength'] ?? 0),
        );
        $report['itemBankRevisionSha256'] = hash('sha256', json_encode([
            'calibrationRunId' => $row['calibrationRunId'] ?? '',
            'items' => $revisionRows,
        ], JSON_THROW_ON_ERROR));
        if (!$report['feasible']) {
            throw new ApiException(422, 'Adaptive exam publication is infeasible: ' . implode(', ', $report['reasons']));
        }
        $published = $this->repository->publish($examId, $role, $userId, $report['itemBankRevisionSha256'], $report);
        if ($published === null) {
            throw new ApiException(409, 'Calibration has not converged or the adaptive configuration changed.');
        }
        return $this->mapConfiguration($published) + ['feasibility' => $report];
    }

    /** @return array<string, mixed> */
    private function mapConfiguration(array $row): array
    {
        return [
            'examId' => (string) ($row['examId'] ?? ''),
            'constructId' => (string) ($row['constructId'] ?? ''),
            'calibrationRunId' => (string) ($row['calibrationRunId'] ?? ''),
            'status' => (string) ($row['status'] ?? 'draft'),
            'configuration' => $this->decode($row['configuration'] ?? []),
            'itemBankRevisionSha256' => $row['itemBankRevisionSha256'] ?? null,
            'feasibilityReport' => $this->decode($row['feasibilityReport'] ?? []),
        ];
    }

    private function decode(mixed $value): array
    {
        if (is_string($value)) {
            $value = json_decode($value, true);
        }
        return is_array($value) ? $value : [];
    }

    /** @return array<int, string> */
    private function stringList(mixed $value): array
    {
        if (!is_array($value)) {
            return [];
        }
        $normalized = array_map(static fn (mixed $item): string => trim((string) $item), array_values($value));
        return array_values(array_filter($normalized, static fn (string $item): bool => $item !== ''));
    }
}
