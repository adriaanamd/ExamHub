import React from 'react';
import { useParams } from 'react-router';
import { AdaptiveExamSession } from '@/features/student/adaptive-exam/AdaptiveExamSession';

export function AdaptiveExam() {
  const { examId } = useParams<{ examId: string }>();
  if (!examId) return <p role="alert" className="text-sm text-red-700">An examination id is required.</p>;
  return <AdaptiveExamSession examId={examId} />;
}
