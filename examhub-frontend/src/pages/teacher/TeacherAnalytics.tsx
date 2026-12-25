import React from 'react';
import { ClassicalTestTheorySection } from '@/features/analytics/classical-test-theory/ClassicalTestTheorySection';
import { QuestionAnalyticsSection } from '@/features/analytics/question-analytics/QuestionAnalyticsSection';
import { AdaptiveResultsSection } from '@/features/analytics/adaptive-results/AdaptiveResultsSection';
import { IrtCalibrationSection } from '@/features/analytics/irt-calibration/IrtCalibrationSection';

export function TeacherAnalytics() {
  return (
    <div className="space-y-6">
      <div>
        <h1 className="text-2xl font-bold text-gray-900">Assessment Analytics</h1>
        <p className="mt-0.5 text-sm text-gray-500">Inspect response patterns, item statistics, and examination reliability.</p>
      </div>

      <QuestionAnalyticsSection audienceLabel="Teacher" />
      <ClassicalTestTheorySection />
      <IrtCalibrationSection />
      <AdaptiveResultsSection />
    </div>
  );
}
