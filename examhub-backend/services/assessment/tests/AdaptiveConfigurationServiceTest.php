<?php

declare(strict_types=1);

require_once __DIR__ . '/../bootstrap/autoload.php';

use ExamHub\Assessment\Modules\Adaptive\Application\AdaptiveConfigurationService;
use ExamHub\Assessment\Modules\Adaptive\Domain\AdaptiveExamConfigurationRepository;
use ExamHub\Assessment\Modules\Adaptive\Domain\ContentQuotaFeasibility;
use ExamHub\Assessment\Modules\Exams\Domain\ExamRepository;
use ExamHub\SharedKernel\Support\ApiException;

$question = ['id' => 'q1', 'text' => '2 + 2?', 'type' => 'mcq', 'marks' => 1, 'topic' => 'Algebra', 'options' => ['3', '4'], 'correctAnswer' => '4'];
$revision = hash('sha256', json_encode($question, JSON_THROW_ON_ERROR));
$configRepository = new class($question, $revision) implements AdaptiveExamConfigurationRepository {
    public array $saved = [];
    public array $published = [];
    public function __construct(private array $question, private string $revision) {}
    public function saveDraft(string $examId, string $role, string $userId, string $constructId, string $calibrationRunId, array $configuration): ?array
    {
        $this->saved = compact('examId', 'role', 'userId', 'constructId', 'calibrationRunId', 'configuration');
        return ['examId' => $examId, 'constructId' => $constructId, 'calibrationRunId' => $calibrationRunId, 'status' => 'draft', 'configuration' => json_encode($configuration)];
    }
    public function findForUser(string $examId, string $role, string $userId): ?array
    {
        return ['examId' => $examId, 'constructId' => 'construct-1', 'calibrationRunId' => 'run-1', 'status' => 'draft', 'configuration' => json_encode([
            'minimumLength' => 1, 'maximumLength' => 2, 'topicQuotas' => ['Algebra' => ['minimum' => 1, 'maximum' => 2]],
            'mandatoryItemIds' => [], 'excludedItemIds' => [], 'pilotMode' => false,
        ])];
    }
    public function listCalibrationItems(string $examId, string $role, string $userId): array
    {
        return [
            ['itemId' => 'q1', 'revisionSha256' => $this->revision, 'eligibility' => 'eligible'],
            ['itemId' => 'q1', 'revisionSha256' => str_repeat('0', 64), 'eligibility' => 'retired'],
        ];
    }
    public function publish(string $examId, string $role, string $userId, string $itemBankRevisionSha256, array $feasibility): ?array
    {
        $this->published = compact('examId', 'role', 'userId', 'itemBankRevisionSha256', 'feasibility');
        return ['examId' => $examId, 'constructId' => 'construct-1', 'calibrationRunId' => 'run-1', 'status' => 'published', 'configuration' => '{}'];
    }
};
$examRepository = new class($question) implements ExamRepository {
    public function __construct(private array $question) {}
    public function findForUser(string $role, string $userId): array { return []; }
    public function findByIdForUser(string $examId, string $role, string $userId): ?array { return ['id' => $examId, 'questions' => json_encode([$this->question], JSON_THROW_ON_ERROR)]; }
    public function findById(string $examId): ?array { return null; }
    public function create(array $parameters): ?array { return null; }
    public function update(array $parameters): ?array { return null; }
    public function delete(string $examId): void {}
};
$service = new AdaptiveConfigurationService($configRepository, $examRepository, new ContentQuotaFeasibility());
$user = ['id' => 'teacher-1', 'role' => 'teacher'];
$draft = $service->saveDraft($user, 'exam-1', [
    'constructId' => 'construct-1', 'calibrationRunId' => 'run-1',
    'minimumLength' => 1, 'maximumLength' => 2, 'durationSeconds' => 120,
    'topicQuotas' => ['Algebra' => ['minimum' => 1, 'maximum' => 2]],
]);
if ($draft['status'] !== 'draft' || ($configRepository->saved['configuration']['abilityEstimator'] ?? '') !== 'eap'
    || ($configRepository->saved['configuration']['resultReleasePolicy'] ?? '') !== 'teacher_approval') {
    fwrite(STDERR, "Adaptive exam draft did not retain its default estimator and validated configuration.\n");
    exit(1);
}
$service->saveDraft($user, 'exam-1', [
    'constructId' => 'construct-1', 'calibrationRunId' => 'run-1',
    'minimumLength' => 1, 'maximumLength' => 2, 'resultReleasePolicy' => 'immediate',
]);
if (($configRepository->saved['configuration']['resultReleasePolicy'] ?? '') !== 'immediate') {
    fwrite(STDERR, "Adaptive result release policy was not saved.\n");
    exit(1);
}
$published = $service->publish($user, 'exam-1');
if ($published['status'] !== 'published' || ($published['feasibility']['availableItemCount'] ?? 0) !== 1
    || preg_match('/^[a-f0-9]{64}$/', (string) ($configRepository->published['itemBankRevisionSha256'] ?? '')) !== 1) {
    fwrite(STDERR, "Adaptive publication did not verify calibrated revisions and topic coverage.\n");
    exit(1);
}
try {
    $service->saveDraft(['id' => 'student-1', 'role' => 'student'], 'exam-1', []);
    fwrite(STDERR, "Student was allowed to author an adaptive examination.\n");
    exit(1);
} catch (ApiException $exception) {
    if ($exception->status !== 422) { throw $exception; }
}

fwrite(STDOUT, "Adaptive exam configuration service tests passed.\n");
