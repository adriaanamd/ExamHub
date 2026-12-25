import { expect, test } from '@playwright/test';
import { createAllData, exams, mockDataAll, seedSession, users } from '../../fixtures/mock-api';

test('teacher can inspect de-identified adaptive outcomes and construct ability distribution', async ({ page }) => {
  await seedSession(page, users.teacher);
  await mockDataAll(page, createAllData());
  await page.route('**/api/exams', route => route.fulfill({
    status: 200,
    contentType: 'application/json',
    body: JSON.stringify([exams.logicMidterm]),
  }));
  await page.route('**/api/reports/question-analytics', route => route.fulfill({
    status: 200,
    contentType: 'application/json',
    body: JSON.stringify({ generatedAt: '2026-01-01T00:00:00Z', coverage: { totalSubmissions: 0, telemetryEnabledSubmissions: 0, totalQuestions: 0, topicTaggedQuestions: 0 }, questions: [], hardestQuestions: [], slowestQuestions: [], commonWrongAnswers: [], weakTopicsByClass: [] }),
  }));
  await page.route('**/api/psychometrics/exams/exam-1/classical**', route => route.fulfill({
    status: 200,
    contentType: 'application/json',
    body: JSON.stringify({ examId: 'exam-1', attemptCount: 0, usableAttemptCount: 0, excludedInvalidatedAttemptCount: 0, test: { attemptN: 0, itemN: 0, mean: null, median: null, variance: null, standardDeviation: null, kr20: null, cronbachAlpha: null, sem: null, missingPolicy: 'exclude_attempt', warning: null }, items: [], warnings: [] }),
  }));
  await page.route('**/api/psychometrics/exams/exam-1/adaptive-results', route => route.fulfill({
    status: 200,
    contentType: 'application/json',
    body: JSON.stringify({
      exam: { id: 'exam-1', title: 'Logic Midterm', className: 'Discrete Mathematics A', subject: 'Logic' },
      sessionCounts: { total: 4, active: 1, completed: 2, invalidated: 1, expired: 0 },
      results: {
        sampleSize: 2,
        meanRawPercentage: 70,
        meanAbility: 0.5,
        medianAbility: 0.5,
        sampleStandardDeviationAbility: 0.42,
        meanAbilityStandardError: 0.3,
        meanScaledScore: 55,
        meanScaledStandardError: 3,
        precisionMetCount: 1,
        precisionRate: 0.5,
        stoppingReasons: { maximum_length: 1, precision: 1, time_limit: 1 },
        abilityDistribution: { binWidth: 0.5, bins: [{ range: '0.00 to < 0.50', count: 1 }, { range: '0.50 to < 1.00', count: 1 }] },
      },
      interpretation: 'Ability values are specific to this calibrated assessment construct and are not IQ scores or automatic academic grades.',
      warnings: [],
    }),
  }));
  let releasedCount = -1;
  await page.route('**/api/exams/exam-1/adaptive-results/release', async route => {
    expect(route.request().method()).toBe('POST');
    releasedCount = 2;
    await route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify({ releasedCount }) });
  });

  await page.goto('/teacher/analytics', { waitUntil: 'domcontentloaded' });
  await expect(page.getByRole('heading', { name: 'Adaptive examination results' })).toBeVisible();
  await expect(page.getByText('2 valid completed results')).toBeVisible();
  await expect(page.getByText('70.0%', { exact: true })).toBeVisible();
  await expect(page.getByText(/sample SD 0\.42/)).toBeVisible();
  await expect(page.getByText('precision', { exact: true })).toBeVisible();
  await expect(page.getByText('time limit', { exact: true })).toBeVisible();
  await page.getByRole('button', { name: 'Release completed results' }).click();
  await expect(page.getByRole('status').filter({ hasText: '2 completed adaptive results released to students.' })).toBeVisible();
  await expect.poll(() => releasedCount).toBe(2);
  await expect(page.getByLabel('1 valid results in construct ability range 0.00 to < 0.50')).toBeVisible();
  await expect(page.getByText('student-1', { exact: true })).toHaveCount(0);
  await expect(page.getByText(/not IQ scores or automatic academic grades/)).toBeVisible();
});
