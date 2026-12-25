import { expect, test } from '@playwright/test';
import { createAllData, mockDataAll, seedSession, users } from '../../fixtures/mock-api';

const adaptiveExam = {
  id: 'exam-1',
  title: 'Logic Midterm',
  description: 'Adaptive reasoning assessment',
  classId: 'class-1',
  className: 'Discrete Mathematics A',
  subject: 'Mathematics',
  durationMinutes: 60,
  totalMarks: 20,
  passingMarks: 10,
  startDate: '2026-04-23T09:00:00Z',
  endDate: '2026-04-23T10:00:00Z',
  effectiveStartDate: '2026-04-23T09:00:00Z',
  effectiveEndDate: '2026-04-23T10:00:00Z',
  extraTimeMinutes: 0,
  sessionId: null,
  sessionState: null,
};

test('student discovers and starts a published adaptive exam from My Exams', async ({ page }) => {
  await seedSession(page, users.student);
  await mockDataAll(page, createAllData());
  await page.route('**/api/adaptive-exams', route => route.fulfill({
    status: 200,
    contentType: 'application/json',
    body: JSON.stringify([adaptiveExam]),
  }));
  await page.route('**/api/adaptive-sessions/start', route => route.fulfill({
    status: 201,
    contentType: 'application/json',
    body: JSON.stringify({ sessionId: 'session-1', examId: 'exam-1', state: 'active' }),
  }));
  await page.route('**/api/adaptive-sessions/session-1/next', route => route.fulfill({
    status: 200,
    contentType: 'application/json',
    body: JSON.stringify({
      status: 'item', sessionId: 'session-1', administeredCount: 0,
      item: { id: 'q-1', text: 'Choose the valid conclusion.', type: 'mcq', options: ['Alpha', 'Beta'] },
    }),
  }));

  await page.goto('/student/exams', { waitUntil: 'domcontentloaded' });
  await expect(page.getByRole('heading', { name: 'Logic Midterm' })).toBeVisible();
  await expect(page.getByText('Adaptive examination')).toBeVisible();
  await expect(page.getByText('Variable', { exact: true })).toBeVisible();
  await expect(page.getByText('Calibrated', { exact: true })).toBeVisible();
  await page.getByRole('button', { name: 'Start Adaptive Exam' }).click();
  await expect(page).toHaveURL(/\/student\/adaptive\/exam-1$/);
  await expect(page.getByText('Choose the valid conclusion.')).toBeVisible();
});

test('student can resume an existing adaptive session from My Exams', async ({ page }) => {
  await seedSession(page, users.student);
  await mockDataAll(page, createAllData());
  await page.route('**/api/adaptive-exams', route => route.fulfill({
    status: 200,
    contentType: 'application/json',
    body: JSON.stringify([{ ...adaptiveExam, sessionId: 'session-1', sessionState: 'active' }]),
  }));
  await page.route('**/api/adaptive-sessions/start', route => route.fulfill({
    status: 201,
    contentType: 'application/json',
    body: JSON.stringify({ sessionId: 'session-1', examId: 'exam-1', state: 'active' }),
  }));
  await page.route('**/api/adaptive-sessions/session-1/next', route => route.fulfill({
    status: 200,
    contentType: 'application/json',
    body: JSON.stringify({
      status: 'item', sessionId: 'session-1', administeredCount: 1,
      item: { id: 'q-2', text: 'Continue the assessment.', type: 'short_answer' },
    }),
  }));

  await page.goto('/student/exams', { waitUntil: 'domcontentloaded' });
  await page.getByRole('button', { name: 'Resume Adaptive Exam' }).click();
  await expect(page).toHaveURL(/\/student\/adaptive\/exam-1$/);
  await expect(page.getByText('Continue the assessment.')).toBeVisible();
});
