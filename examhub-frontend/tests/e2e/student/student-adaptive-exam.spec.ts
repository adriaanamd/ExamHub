import { expect, test } from '@playwright/test';
import { createAllData, mockDataAll, seedSession, users } from '../../fixtures/mock-api';

test('student completes one-question-at-a-time adaptive exam and retries idempotently', async ({ page }) => {
  await seedSession(page, users.student);
  await mockDataAll(page, createAllData());
  await page.route('**/api/adaptive-sessions/start', route => route.fulfill({
    status: 201,
    contentType: 'application/json',
    body: JSON.stringify({ sessionId: 'session-1', examId: 'exam-1', state: 'active', deadlineAt: '2099-01-01 00:00:00' }),
  }));

  let nextCall = 0;
  await page.route('**/api/adaptive-sessions/session-1/next', route => {
    nextCall += 1;
    const response = nextCall === 1
      ? { status: 'item', sessionId: 'session-1', administeredCount: 0, item: { id: 'q-1', text: 'Which option is correct?', type: 'mcq', options: ['Alpha', 'Beta'], topic: 'Logic' } }
      : nextCall === 2
        ? { status: 'item', sessionId: 'session-1', administeredCount: 0, item: { id: 'q-1', text: 'Which option is correct?', type: 'mcq', options: ['Alpha', 'Beta'], topic: 'Logic' } }
        : nextCall === 3
        ? { status: 'item', sessionId: 'session-1', administeredCount: 1, item: { id: 'q-2', text: 'Explain your reasoning.', type: 'short_answer', topic: 'Logic' } }
        : { status: 'completed', sessionId: 'session-1', stoppingReason: 'maximum_length', resultReleased: false, result: null };
    return route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify(response) });
  });

  const idempotencyKeys: string[] = [];
  let responseAttempts = 0;
  await page.route('**/api/adaptive-sessions/session-1/responses', route => {
    responseAttempts += 1;
    idempotencyKeys.push(route.request().headers()['idempotency-key'] ?? '');
    if (responseAttempts === 1) {
      return route.fulfill({ status: 503, contentType: 'application/json', body: JSON.stringify({ error: 'Network interruption. Retry.' }) });
    }
    if (responseAttempts === 2) {
      expect(route.request().postDataJSON()).toMatchObject({ itemId: 'q-1', response: 'Alpha' });
      return route.fulfill({ status: 202, contentType: 'application/json', body: JSON.stringify({ status: 'duplicate', itemId: 'q-1' }) });
    }
    expect(route.request().postDataJSON()).toMatchObject({ itemId: 'q-2' });
    return route.fulfill({ status: 202, contentType: 'application/json', body: JSON.stringify({ status: 'accepted', itemId: 'q-2' }) });
  });

  await page.goto('/student/adaptive/exam-1', { waitUntil: 'domcontentloaded' });
  await expect(page.getByRole('heading', { name: 'Adaptive examination' })).toBeVisible();
  await expect(page.getByText('Which option is correct?')).toBeVisible();
  await page.getByLabel('Alpha').check();
  await page.getByRole('button', { name: 'Submit response' }).click();
  await expect(page.getByRole('alert')).toContainText('Network interruption. Retry.');
  await page.reload();
  await expect(page.getByRole('alert')).toContainText('saved response is ready to retry');
  await expect(page.getByLabel('Alpha')).toBeChecked();
  await page.getByRole('button', { name: 'Retry response safely' }).click();

  await expect(page.getByText('Explain your reasoning.')).toBeVisible();
  await expect(page.getByText('Question 2', { exact: true })).toHaveCount(2);
  expect(idempotencyKeys).toHaveLength(2);
  expect(idempotencyKeys[0]).not.toBe('');
  expect(idempotencyKeys[1]).toBe(idempotencyKeys[0]);
  await expect(page.getByText(/correct answer|ability estimate|discrimination parameter/i)).toHaveCount(0);

  await page.getByLabel('Your response').fill('Because the implication is true for the listed valuation.');
  await page.getByRole('button', { name: 'Submit response' }).click();
  await expect(page.getByRole('heading', { name: 'Examination complete' })).toBeVisible();
  await expect(page.getByText('Your teacher has not released the result yet.')).toBeVisible();
});
