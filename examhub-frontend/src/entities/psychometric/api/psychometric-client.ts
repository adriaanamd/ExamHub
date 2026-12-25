import { request } from '@/shared/api/request';

export interface PsychometricConstruct {
  id: string;
  constructKey: string;
  displayName: string;
  subject: string;
  description?: string | null;
  status: string;
  activeCalibrationRunId?: string | null;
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
  failureCode?: string | null;
  failureDetail?: string | null;
}

export const psychometricApi = {
  listConstructs: () => request<PsychometricConstruct[]>('GET', '/psychometrics/constructs', undefined, true),

  createConstruct: (input: Pick<PsychometricConstruct, 'constructKey' | 'displayName' | 'subject' | 'description'>) =>
    request<PsychometricConstruct>('POST', '/psychometrics/constructs', input, true),

  enqueueCalibration: (constructId: string, examId: string, model: 'rasch' = 'rasch') =>
    request<CalibrationRun>('POST', `/psychometrics/constructs/${encodeURIComponent(constructId)}/calibrations`, { examId, model }, true),

  getCalibration: (runId: string) =>
    request<{ run: CalibrationRun; items: unknown[] }>('GET', `/psychometrics/calibrations/${encodeURIComponent(runId)}`, undefined, true),

  getAdaptiveConfiguration: (examId: string) =>
    request<AdaptiveConfiguration>('GET', `/exams/${encodeURIComponent(examId)}/adaptive-config`, undefined, true),

  saveAdaptiveConfiguration: (examId: string, input: Record<string, unknown>) =>
    request<AdaptiveConfiguration>('PUT', `/exams/${encodeURIComponent(examId)}/adaptive-config`, input, true),

  publishAdaptiveConfiguration: (examId: string) =>
    request<AdaptiveConfiguration & { feasibility: NonNullable<AdaptiveConfiguration['feasibilityReport']> }>(
      'POST', `/exams/${encodeURIComponent(examId)}/adaptive-config/publish`, {}, true,
    ),
};
