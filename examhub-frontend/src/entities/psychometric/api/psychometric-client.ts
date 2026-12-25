import { request } from '@/shared/api/request';

export interface PsychometricConstruct {
  id: string;
  constructKey: string;
  displayName: string;
  subject: string;
  description?: string | null;
  status: string;
  activeCalibrationRunId?: string | null;
  previousCalibrationRunId?: string | null;
}

export interface AdaptiveConfiguration {
  examId: string;
  constructId: string;
  calibrationRunId: string;
  status: 'draft' | 'published' | 'paused' | 'retired' | string;
  configuration: Record<string, unknown>;
  itemBankRevisionSha256?: string | null;
  feasibilityReport?: {
    feasible?: boolean;
    reasons?: string[];
    availableItemCount?: number;
  };
}

export interface CalibrationRun {
  id: string;
  constructId: string;
  model: 'rasch' | '2pl' | '3pl';
  status: 'queued' | 'running' | 'converged' | 'failed' | 'cancelled' | 'rolled_back' | string;
  sampleSize: number;
  iterationCount?: number;
  logLikelihood?: number | null;
  convergenceDelta?: number | null;
  diagnostics?: {
    converged?: boolean;
    warnings?: string[];
    aic?: number;
    bic?: number;
    parameterCount?: number;
    estimationMethod?: string;
    uncertaintyMethod?: string;
    residualDiagnostics?: {
      localDependence?: {
        minimumPairSample?: number;
        pairCount?: number;
        maximumAbsoluteResidualCorrelation?: number | null;
        pairwiseItemsSampled?: boolean;
        largestPairs?: Array<{
          itemIdA: string;
          itemIdB: string;
          validPairCount: number;
          standardizedResidualCorrelation: number;
        }>;
      };
      exploratoryResidualPca?: {
        includedItemCount?: number;
        firstToSecondEigenvalueRatio?: number | null;
        isFormalUnidimensionalityTest?: boolean;
      };
      warnings?: string[];
    };
  } | null;
  failureCode?: string | null;
  failureDetail?: string | null;
}

export type CalibrationModel = 'rasch' | '2pl' | '3pl';

export interface CalibratedItemSummary {
  itemId: string;
  revisionSha256: string;
  model: CalibrationModel;
  sampleSize: number;
  difficulty: number | null;
  discrimination: number | null;
  guessing: number | null;
  difficultyStandardError: number | null;
  discriminationStandardError: number | null;
  guessingStandardError: number | null;
  validResponseCount: number;
  eligibility: 'provisional' | 'eligible' | 'flagged' | 'retired' | string;
  lifecycleStatus?: string;
  parameterUncertainty?: Record<string, number | null> | null;
  fitStatistics?: Record<string, unknown> | null;
}

export interface CalibrationResult {
  run: CalibrationRun;
  items: CalibratedItemSummary[];
}

export interface CalibrationLifecycleResult {
  outcome: 'reviewed' | 'activated' | 'already_active' | 'rolled_back' | string;
  calibrationRunId?: string;
  itemId?: string;
  eligibility?: string;
  activeCalibrationRunId?: string | null;
  previousCalibrationRunId?: string | null;
  rolledBackCalibrationRunId?: string | null;
}

export interface AdaptiveSessionStart {
  sessionId: string;
  examId: string;
  state: 'active' | 'completed' | 'invalidated' | string;
  startedAt?: string;
  deadlineAt?: string;
}

export interface AdaptiveExamSummary {
  id: string;
  title: string;
  description: string;
  classId: string;
  className: string;
  subject: string;
  durationMinutes: number;
  totalMarks: number;
  passingMarks: number;
  startDate: string | null;
  endDate: string | null;
  effectiveStartDate: string | null;
  effectiveEndDate: string | null;
  extraTimeMinutes: number;
  sessionId: string | null;
  sessionState: 'active' | 'completed' | 'invalidated' | 'expired' | string | null;
}

export interface AdaptiveResultsReport {
  exam: { id: string; title: string; className: string; subject: string };
  sessionCounts: { total: number; active: number; completed: number; invalidated: number; expired: number };
  results: {
    sampleSize: number;
    meanRawPercentage: number | null;
    meanAbility: number | null;
    medianAbility: number | null;
    sampleStandardDeviationAbility: number | null;
    meanAbilityStandardError: number | null;
    meanScaledScore: number | null;
    meanScaledStandardError: number | null;
    precisionMetCount: number;
    precisionRate: number | null;
    stoppingReasons: Record<string, number>;
    abilityDistribution: { binWidth: number; bins: Array<{ range: string; count: number }> };
  };
  interpretation: string;
  warnings: string[];
}

export interface AdaptiveStudentItem {
  id: string;
  text: string;
  type: 'mcq' | 'short_answer' | 'essay' | string;
  options?: string[];
  topic?: string | null;
  learningObjective?: string | null;
}

export interface AdaptiveNextResponse {
  status: 'item' | 'completed' | 'invalidated' | 'exhausted' | string;
  sessionId: string;
  item?: AdaptiveStudentItem;
  administeredCount?: number;
  stoppingReason?: string;
  resultReleased?: boolean;
  result?: {
    rawPercentage?: number | null;
    correctCount?: number;
    administeredCount?: number;
    ability?: number;
    abilityStandardError?: number;
    scaledScore?: number;
    scaledStandardError?: number;
    precisionMet?: boolean;
  } | null;
}

export const psychometricApi = {
  listAdaptiveExams: () => request<AdaptiveExamSummary[]>('GET', '/adaptive-exams', undefined, true),

  getAdaptiveResultsReport: (examId: string) =>
    request<AdaptiveResultsReport>('GET', `/psychometrics/exams/${encodeURIComponent(examId)}/adaptive-results`, undefined, true),

  releaseAdaptiveResults: (examId: string) =>
    request<{ releasedCount: number }>('POST', `/exams/${encodeURIComponent(examId)}/adaptive-results/release`, {}, true),

  listConstructs: () => request<PsychometricConstruct[]>('GET', '/psychometrics/constructs', undefined, true),

  createConstruct: (input: Pick<PsychometricConstruct, 'constructKey' | 'displayName' | 'subject' | 'description'>) =>
    request<PsychometricConstruct>('POST', '/psychometrics/constructs', input, true),

  enqueueCalibration: (constructId: string, examId: string, model: CalibrationModel = 'rasch') =>
    request<CalibrationRun>('POST', `/psychometrics/constructs/${encodeURIComponent(constructId)}/calibrations`, { examId, model }, true),

  getCalibration: (runId: string) =>
    request<CalibrationResult>('GET', `/psychometrics/calibrations/${encodeURIComponent(runId)}`, undefined, true),

  reviewCalibrationItem: (runId: string, itemId: string, input: { revisionSha256: string; status: 'eligible' | 'flagged' | 'retired'; reviewNotes?: string }) =>
    request<CalibrationLifecycleResult>(
      'PATCH',
      `/psychometrics/calibrations/${encodeURIComponent(runId)}/items/${encodeURIComponent(itemId)}/lifecycle`,
      input,
      true,
    ),

  activateCalibration: (runId: string, input: { reviewNotes?: string } = {}) =>
    request<CalibrationLifecycleResult>('POST', `/psychometrics/calibrations/${encodeURIComponent(runId)}/activate`, input, true),

  rollbackCalibration: (constructId: string, input: { reviewNotes?: string } = {}) =>
    request<CalibrationLifecycleResult>(
      'POST',
      `/psychometrics/constructs/${encodeURIComponent(constructId)}/calibrations/rollback`,
      input,
      true,
    ),

  getAdaptiveConfiguration: (examId: string) =>
    request<AdaptiveConfiguration>('GET', `/exams/${encodeURIComponent(examId)}/adaptive-config`, undefined, true),

  saveAdaptiveConfiguration: (examId: string, input: Record<string, unknown>) =>
    request<AdaptiveConfiguration>('PUT', `/exams/${encodeURIComponent(examId)}/adaptive-config`, input, true),

  publishAdaptiveConfiguration: (examId: string) =>
    request<AdaptiveConfiguration & { feasibility: NonNullable<AdaptiveConfiguration['feasibilityReport']> }>(
      'POST', `/exams/${encodeURIComponent(examId)}/adaptive-config/publish`, {}, true,
    ),

  startAdaptiveSession: (examId: string) =>
    request<AdaptiveSessionStart>('POST', '/adaptive-sessions/start', { examId }, true),

  getAdaptiveNext: (sessionId: string) =>
    request<AdaptiveNextResponse>('GET', `/adaptive-sessions/${encodeURIComponent(sessionId)}/next`, undefined, true),

  submitAdaptiveResponse: (sessionId: string, itemId: string, response: unknown, idempotencyKey: string) =>
    request<{ status: 'accepted' | 'duplicate'; itemId: string }>(
      'POST',
      `/adaptive-sessions/${encodeURIComponent(sessionId)}/responses`,
      { itemId, response },
      true,
      { 'Idempotency-Key': idempotencyKey },
    ),
};
