import { request } from '@/shared/api/request';

export interface ExamPerformanceReport {
  examId: string;
  examTitle: string;
  classId: string;
  className: string;
  totalSubmissions: number;
  averageScore: number;
  highestScore: number;
  lowestScore: number;
  passCount: number;
  failCount: number;
}

export interface PassFailReport {
  overall: { total: number; passed: number; failed: number; passRate: number };
  byExam: { examId: string; examTitle: string; passed: number; failed: number; passRate: number }[];
  byClass: { classId: string; className: string; passed: number; failed: number; passRate: number }[];
}

export interface QuestionAnalyticsCoverage {
  totalSubmissions: number;
  telemetryEnabledSubmissions: number;
  totalQuestions: number;
  topicTaggedQuestions: number;
}

export interface QuestionAnalyticsQuestion {
  examId: string;
  examTitle: string;
  classId: string;
  className: string;
  questionId: string;
  questionText: string;
  questionType: 'mcq' | 'short_answer' | 'essay' | string;
  topic?: string | null;
  attemptCount: number;
  gradedCount: number;
  averageScorePct?: number | null;
  correctRatePct?: number | null;
  averageTimeSpentSeconds?: number | null;
  telemetryCount: number;
}

export interface CommonWrongAnswerReport {
  examId: string;
  examTitle: string;
  classId: string;
  className: string;
  questionId: string;
  questionText: string;
  topic?: string | null;
  option: string;
  count: number;
  shareOfIncorrectPct: number;
}

export interface WeakTopicByClassReport {
  classId: string;
  className: string;
  topic: string;
  questionCount: number;
  gradedResponseCount: number;
  averageScorePct: number;
  averageTimeSpentSeconds?: number | null;
  telemetryCount: number;
}

export interface QuestionAnalyticsReport {
  generatedAt: string;
  coverage: QuestionAnalyticsCoverage;
  questions: QuestionAnalyticsQuestion[];
  hardestQuestions: QuestionAnalyticsQuestion[];
  slowestQuestions: QuestionAnalyticsQuestion[];
  commonWrongAnswers: CommonWrongAnswerReport[];
  weakTopicsByClass: WeakTopicByClassReport[];
}

export interface ClassicalTestItemReport {
  itemId: string;
  questionText: string;
  questionType: string;
  topic?: string | null;
  validN: number;
  difficulty: number | null;
  difficultyConfidenceInterval95: { lower: number; upper: number } | null;
  discrimination: number | null;
  groupSize: number;
  correctedPointBiserial: number | null;
  omittedN: number;
  omissionRate: number | null;
  distractors: { option: string; count: number; frequency: number | null }[];
  warning: string | null;
}

export interface ClassicalTestReport {
  examId: string;
  attemptCount: number;
  usableAttemptCount: number;
  excludedInvalidatedAttemptCount: number;
  test: {
    attemptN: number;
    itemN: number;
    mean: number | null;
    median: number | null;
    variance: number | null;
    standardDeviation: number | null;
    kr20: number | null;
    cronbachAlpha: number | null;
    sem: number | null;
    missingPolicy: 'exclude_attempt' | 'incorrect';
    warning: string | null;
  };
  items: ClassicalTestItemReport[];
  warnings: string[];
}

export const reportApi = {
  getExamPerformance: () =>
    request<ExamPerformanceReport[]>('GET', '/reports/exam-performance', undefined, true),

  getPassFail: () =>
    request<PassFailReport>('GET', '/reports/pass-fail', undefined, true),

  getQuestionAnalytics: () =>
    request<QuestionAnalyticsReport>('GET', '/reports/question-analytics', undefined, true),

  getClassicalTestReport: (examId: string, missingPolicy: 'exclude_attempt' | 'incorrect' = 'exclude_attempt') =>
    request<ClassicalTestReport>(
      'GET',
      `/psychometrics/exams/${encodeURIComponent(examId)}/classical?missingPolicy=${missingPolicy}`,
      undefined,
      true,
    ),
};
