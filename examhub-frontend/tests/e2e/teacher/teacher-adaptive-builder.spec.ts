import { expect, test } from '@playwright/test';
import { createAllData, exams, mockDataAll, seedSession, users } from '../../fixtures/mock-api';

test('teacher configures an adaptive exam and sees publication feasibility', async ({ page }) => {
  await seedSession(page, users.teacher);
  await mockDataAll(page, createAllData());
  await page.route('**/api/exams', route => route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify([exams.logicMidterm]) }));
  await page.route('**/api/psychometrics/constructs', route => route.fulfill({
    status: 200,
    contentType: 'application/json',
    body: JSON.stringify([{ id: 'construct-1', constructKey: 'logic', displayName: 'Logic reasoning', subject: 'Discrete Mathematics', status: 'active', activeCalibrationRunId: 'run-1' }]),
  }));
  await page.route('**/api/exams/exam-1/adaptive-config', async route => {
    if (route.request().method() === 'GET') {
      await route.fulfill({ status: 404, contentType: 'application/json', body: JSON.stringify({ error: 'Adaptive exam configuration was not found.' }) });
      return;
    }
    const body = route.request().postDataJSON();
    expect(body.constructId).toBe('construct-1');
    expect(body.calibrationRunId).toBe('run-1');
    expect(body.abilityEstimator).toBe('eap');
    expect(body.resultReleasePolicy).toBe('immediate');
    await route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify({ examId: 'exam-1', constructId: body.constructId, calibrationRunId: body.calibrationRunId, status: 'draft', configuration: body }) });
  });
  await page.route('**/api/exams/exam-1/adaptive-config/publish', route => route.fulfill({
    status: 200,
    contentType: 'application/json',
    body: JSON.stringify({ examId: 'exam-1', constructId: 'construct-1', calibrationRunId: 'run-1', status: 'published', configuration: {}, feasibility: { feasible: true, reasons: [], availableItemCount: 18 } }),
  }));

  await page.goto('/teacher/adaptive', { waitUntil: 'domcontentloaded' });
  await expect(page.getByRole('heading', { name: 'Adaptive examination builder' })).toBeVisible();
  await expect(page.getByLabel('Calibration run id')).toHaveValue('run-1');
  await page.getByLabel('Minimum items').fill('5');
  await page.getByLabel('Maximum items').fill('12');
  await page.getByLabel('Item selection strategy').selectOption('randomesque');
  await page.getByLabel('Adaptive result release policy').selectOption('immediate');
  await page.getByLabel('Topic quotas JSON').fill('{"Logic":{"minimum":2,"maximum":6}}');
  await page.getByRole('button', { name: 'Save and publish' }).click();

  await expect(page.getByRole('status').filter({ hasText: 'Publication feasibility' })).toBeVisible();
  await expect(page.getByText('18 eligible items available')).toBeVisible();
  await expect(page.getByText('Current configuration: published')).toBeVisible();
});
