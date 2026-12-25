import { expect, test } from '@playwright/test';
import { createAllData, exams, mockDataAll, seedSession, users } from '../../fixtures/mock-api';

test('teacher creates a construct, calibrates 2PL, and inspects provisional item curves', async ({ page }) => {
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
    body: JSON.stringify({ generatedAt: '2026-04-22T00:00:00Z', coverage: { totalSubmissions: 0, telemetryEnabledSubmissions: 0, totalQuestions: 0, topicTaggedQuestions: 0 }, questions: [], hardestQuestions: [], slowestQuestions: [], commonWrongAnswers: [], weakTopicsByClass: [] }),
  }));
  await page.route('**/api/psychometrics/exams/*/classical**', route => route.fulfill({
    status: 200,
    contentType: 'application/json',
    body: JSON.stringify({ examId: 'exam-1', attemptCount: 0, usableAttemptCount: 0, excludedInvalidatedAttemptCount: 0, test: { attemptN: 0, itemN: 0, mean: null, median: null, variance: null, standardDeviation: null, kr20: null, cronbachAlpha: null, sem: null, missingPolicy: 'exclude_attempt', warning: null }, items: [], warnings: [] }),
  }));
  await page.route('**/api/psychometrics/exams/*/adaptive-results', route => route.fulfill({
    status: 200,
    contentType: 'application/json',
    body: JSON.stringify({ exam: { id: 'exam-1', title: 'Logic Midterm', className: 'Discrete Mathematics A', subject: 'Discrete Mathematics' }, sessionCounts: { total: 0, active: 0, completed: 0, invalidated: 0, expired: 0 }, results: { sampleSize: 0, meanRawPercentage: null, meanAbility: null, medianAbility: null, sampleStandardDeviationAbility: null, meanAbilityStandardError: null, meanScaledScore: null, meanScaledStandardError: null, precisionMetCount: 0, precisionRate: null, stoppingReasons: {}, abilityDistribution: { binWidth: 0.25, bins: [] } }, interpretation: '', warnings: [] }),
  }));

  let construct = null as null | { id: string; constructKey: string; displayName: string; subject: string; status: string; activeCalibrationRunId: string | null };
  await page.route('**/api/psychometrics/constructs', async route => {
    if (route.request().method() === 'POST') {
      const body = route.request().postDataJSON();
      construct = { id: 'construct-1', constructKey: body.constructKey, displayName: body.displayName, subject: body.subject, status: 'active', activeCalibrationRunId: 'run-old' };
      await route.fulfill({ status: 201, contentType: 'application/json', body: JSON.stringify(construct) });
      return;
    }
    await route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify(construct ? [construct] : []) });
  });

  let queuedModel = '';
  await page.route('**/api/psychometrics/constructs/construct-1/calibrations', async route => {
    queuedModel = route.request().postDataJSON().model;
    await route.fulfill({ status: 202, contentType: 'application/json', body: JSON.stringify({ id: 'run-1', constructId: 'construct-1', model: queuedModel, status: 'queued', sampleSize: 520 }) });
  });
  await page.route('**/api/psychometrics/calibrations/run-1', route => route.fulfill({
    status: 200,
    contentType: 'application/json',
    body: JSON.stringify({
      run: { id: 'run-1', constructId: 'construct-1', model: '2pl', status: 'converged', sampleSize: 520, iterationCount: 42, logLikelihood: -312.4, diagnostics: { converged: true, aic: 632.8, bic: 658.2, warnings: [], residualDiagnostics: { localDependence: { minimumPairSample: 30, pairCount: 1, maximumAbsoluteResidualCorrelation: 0.1, pairwiseItemsSampled: false, largestPairs: [{ itemIdA: 'q-1', itemIdB: 'q-2', validPairCount: 520, standardizedResidualCorrelation: 0.1 }] }, exploratoryResidualPca: { includedItemCount: 2, firstToSecondEigenvalueRatio: 1.1, isFormalUnidimensionalityTest: false } } } },
      items: [{ itemId: 'q-1', revisionSha256: 'a'.repeat(64), model: '2pl', sampleSize: 520, difficulty: 0.25, discrimination: 1.2, guessing: 0, difficultyStandardError: 0.12, discriminationStandardError: 0.2, guessingStandardError: null, validResponseCount: 520, eligibility: 'provisional', fitStatistics: { standardizedResidualMean: 0.05, standardizedResidualRms: 1.03 } }],
    }),
  }));
  await page.route('**/api/psychometrics/calibrations/run-1/items/q-1/lifecycle', async route => {
    const body = route.request().postDataJSON();
    await route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify({ outcome: 'reviewed', itemId: 'q-1', eligibility: body.status }) });
  });
  await page.route('**/api/psychometrics/calibrations/run-1/activate', async route => {
    await route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify({ outcome: 'activated', activeCalibrationRunId: 'run-1', previousCalibrationRunId: 'run-old' }) });
  });
  await page.route('**/api/psychometrics/constructs/construct-1/calibrations/rollback', async route => {
    await route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify({ outcome: 'rolled_back', activeCalibrationRunId: 'run-old', rolledBackCalibrationRunId: 'run-1' }) });
  });

  await page.goto('/teacher/analytics', { waitUntil: 'domcontentloaded' });
  const calibration = page.getByRole('region', { name: 'IRT calibration' });
  await expect(calibration.getByRole('heading', { name: 'IRT calibration' })).toBeVisible();
  await calibration.getByRole('button', { name: 'Create assessment construct' }).click();
  await calibration.getByLabel('Stable key').fill('discrete-math-logic');
  await calibration.getByLabel('Display name').fill('Discrete Mathematics: Logic');
  await calibration.getByLabel('Subject').fill('Discrete Mathematics');
  await calibration.getByRole('button', { name: 'Save construct' }).click();
  await expect(calibration.getByLabel('Calibration construct')).toHaveValue('construct-1');

  await calibration.getByLabel('Calibration model').selectOption('2pl');
  await calibration.getByRole('button', { name: 'Start calibration' }).click();
  await expect.poll(() => queuedModel).toBe('2pl');
  await expect(calibration.getByText('2PL calibration · converged')).toBeVisible();
  await expect(calibration.getByText('520 attempts')).toBeVisible();
  await expect(calibration.getByText('Review before production use.')).toBeVisible();
  await expect(calibration.getByRole('heading', { name: 'Exploratory residual diagnostics' })).toBeVisible();
  await expect(calibration.getByRole('row', { name: /q-1/ })).toContainText('RMS 1.030');
  await expect(calibration.getByRole('figure', { name: 'Item characteristic curve for q-1' })).toBeVisible();
  await expect(calibration.getByRole('figure', { name: 'Item information curve for q-1' })).toBeVisible();
  await calibration.getByRole('button', { name: 'Approve q-1 for CAT' }).click();
  await expect(calibration.getByRole('row', { name: /q-1/ })).toContainText('Approved for CAT');
  await calibration.getByLabel('Confirm calibration review').check();
  await calibration.getByRole('button', { name: 'Activate reviewed items for future CAT' }).click();
  await expect(calibration.getByText(/Active calibration for future sessions: run-1/)).toBeVisible();
  await calibration.getByRole('button', { name: 'Rollback to previous calibration' }).click();
  await expect(calibration.getByText(/Active calibration for future sessions: run-old/)).toBeVisible();
});
