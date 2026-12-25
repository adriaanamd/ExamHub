import { expect, test } from '@playwright/test';
import { createAllData, exams, mockDataAll, seedSession, users } from '../../fixtures/mock-api';

test('teacher can inspect CTT item and reliability statistics with sample warnings', async ({ page }) => {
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

  const reportCalls: string[] = [];
  await page.route('**/api/psychometrics/exams/exam-1/classical**', async route => {
    reportCalls.push(route.request().url());
    await route.fulfill({
      status: 200,
      contentType: 'application/json',
      body: JSON.stringify({
        examId: 'exam-1',
        attemptCount: 5,
        usableAttemptCount: 4,
        excludedInvalidatedAttemptCount: 1,
        test: { attemptN: 3, itemN: 2, mean: 1.33, median: 1, variance: 0.33, standardDeviation: 0.58, kr20: 0.42, cronbachAlpha: 0.45, sem: 0.43, missingPolicy: 'exclude_attempt', warning: null },
        items: [{ itemId: 'q-1', questionText: 'Which statement is logically equivalent to p implies q?', questionType: 'mcq', topic: 'Logic', validN: 4, difficulty: 0.75, difficultyConfidenceInterval95: { lower: 0.30, upper: 0.95 }, discrimination: 0.5, groupSize: 1, correctedPointBiserial: 0.62, omittedN: 1, omissionRate: 0.2, distractors: [{ option: 'p and q', count: 1, frequency: 0.25 }, { option: 'not q', count: 2, frequency: 0.5 }], warning: 'Small sample; estimate is unstable.' }],
        warnings: ['Only four usable attempts; item estimates may be unstable.'],
      }),
    });
  });

  await page.goto('/teacher/analytics', { waitUntil: 'domcontentloaded' });
  await expect(page.getByRole('heading', { name: 'Classical test theory' })).toBeVisible();
  const cttReport = page.getByRole('region', { name: 'Classical test theory' });
  await expect(cttReport.getByLabel('CTT examination')).toHaveValue('exam-1');
  await expect(cttReport.getByText('KR-20 reliability')).toBeVisible();
  await expect(cttReport.getByText('0.42')).toBeVisible();
  await expect(cttReport.getByText('Which statement is logically equivalent to p implies q?')).toBeVisible();
  await expect(cttReport.getByText('75.0%')).toBeVisible();
  await expect(cttReport.getByText('Only four usable attempts; item estimates may be unstable.')).toBeVisible();

  await page.getByLabel('Missing response policy').selectOption('incorrect');
  await expect.poll(() => reportCalls.length).toBe(2);
  expect(reportCalls.at(-1)).toContain('missingPolicy=incorrect');
});
