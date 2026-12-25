import React, { useEffect, useState } from 'react';
import { AlertTriangle, BarChart3, BookOpenCheck, ShieldAlert } from 'lucide-react';
import { examApi, type ExamResponse } from '@/entities/exam';
import { reportApi, type ClassicalTestItemReport, type ClassicalTestReport } from '@/entities/report';

type MissingPolicy = 'exclude_attempt' | 'incorrect';

function metric(value: number | null, digits = 2) {
  return value === null || !Number.isFinite(value) ? '—' : value.toFixed(digits);
}

function percent(value: number | null) {
  return value === null || !Number.isFinite(value) ? '—' : `${(value * 100).toFixed(1)}%`;
}

function SummaryCard({ label, value, note }: { label: string; value: string; note: string }) {
  return (
    <div className="rounded-xl border border-gray-200 bg-white p-4">
      <div className="text-xs font-semibold uppercase tracking-wide text-gray-500">{label}</div>
      <div className="mt-2 text-2xl font-semibold text-gray-900">{value}</div>
      <div className="mt-1 text-xs text-gray-500">{note}</div>
    </div>
  );
}

function ItemRow({ item }: { item: ClassicalTestItemReport }) {
  return (
    <tr className="border-t border-gray-100 align-top">
      <td className="max-w-sm px-4 py-3">
        <div className="line-clamp-2 text-sm font-medium text-gray-900">{item.questionText || 'Untitled item'}</div>
        <div className="mt-1 text-xs text-gray-500">{item.questionType}{item.topic ? ` · ${item.topic}` : ''} · n={item.validN}</div>
        {item.warning && <div className="mt-1 text-xs text-amber-700">{item.warning}</div>}
      </td>
      <td className="px-4 py-3 text-sm text-gray-700">{percent(item.difficulty)}</td>
      <td className="px-4 py-3 text-sm text-gray-700">{item.difficultyConfidenceInterval95
        ? `${percent(item.difficultyConfidenceInterval95.lower)}–${percent(item.difficultyConfidenceInterval95.upper)}`
        : '—'}</td>
      <td className="px-4 py-3 text-sm text-gray-700">{metric(item.discrimination)}</td>
      <td className="px-4 py-3 text-sm text-gray-700">{metric(item.correctedPointBiserial)}</td>
      <td className="px-4 py-3 text-sm text-gray-700">{percent(item.omissionRate)} <span className="text-xs text-gray-400">({item.omittedN})</span></td>
      <td className="min-w-48 px-4 py-3 text-xs text-gray-600">
        {item.distractors.length === 0 ? 'No option data' : item.distractors.map(option => (
          <div key={option.option} className="flex justify-between gap-3 py-0.5">
            <span className="max-w-40 truncate" title={option.option}>{option.option}</span>
            <span className="shrink-0">{option.count} · {percent(option.frequency)}</span>
          </div>
        ))}
      </td>
    </tr>
  );
}

export function ClassicalTestTheorySection() {
  const [exams, setExams] = useState<ExamResponse[]>([]);
  const [examId, setExamId] = useState('');
  const [missingPolicy, setMissingPolicy] = useState<MissingPolicy>('exclude_attempt');
  const [report, setReport] = useState<ClassicalTestReport | null>(null);
  const [loadingExams, setLoadingExams] = useState(true);
  const [loadingReport, setLoadingReport] = useState(false);
  const [error, setError] = useState<string | null>(null);

  useEffect(() => {
    let active = true;
    examApi.getAll().then(rows => {
      if (!active) return;
      setExams(rows);
      setExamId(rows[0]?.id ?? '');
    }).catch(reason => {
      if (active) setError(reason instanceof Error ? reason.message : String(reason));
    }).finally(() => {
      if (active) setLoadingExams(false);
    });
    return () => { active = false; };
  }, []);

  useEffect(() => {
    if (!examId) {
      setReport(null);
      return;
    }
    let active = true;
    setLoadingReport(true);
    setError(null);
    reportApi.getClassicalTestReport(examId, missingPolicy).then(next => {
      if (active) setReport(next);
    }).catch(reason => {
      if (active) {
        setReport(null);
        setError(reason instanceof Error ? reason.message : String(reason));
      }
    }).finally(() => {
      if (active) setLoadingReport(false);
    });
    return () => { active = false; };
  }, [examId, missingPolicy]);

  const selectedExam = exams.find(exam => exam.id === examId);
  const reportBusy = loadingExams || loadingReport;

  return (
    <section aria-labelledby="classical-test-theory-heading" className="space-y-4 rounded-2xl border border-gray-200 bg-gray-50/70 p-4 sm:p-6">
      <div className="flex flex-col gap-4 lg:flex-row lg:items-end lg:justify-between">
        <div className="flex items-start gap-3">
          <div className="rounded-xl bg-indigo-100 p-2 text-indigo-700"><BarChart3 className="h-5 w-5" /></div>
          <div>
            <h2 id="classical-test-theory-heading" className="text-lg font-semibold text-gray-900">Classical test theory</h2>
            <p className="mt-1 max-w-2xl text-sm text-gray-600">Response based item difficulty, discrimination, distractor use, and test reliability.</p>
          </div>
        </div>
        <div className="flex flex-col gap-2 sm:flex-row">
          <label className="text-xs font-medium text-gray-600">
            Examination
            <select aria-label="CTT examination" className="mt-1 block h-10 min-w-60 rounded-lg border border-gray-300 bg-white px-3 text-sm text-gray-900" value={examId} onChange={event => setExamId(event.target.value)} disabled={loadingExams || exams.length === 0}>
              {exams.length === 0 && <option value="">No examinations found</option>}
              {exams.map(exam => <option key={exam.id} value={exam.id}>{exam.title}</option>)}
            </select>
          </label>
          <label className="text-xs font-medium text-gray-600">
            Missing responses
            <select aria-label="Missing response policy" className="mt-1 block h-10 rounded-lg border border-gray-300 bg-white px-3 text-sm text-gray-900" value={missingPolicy} onChange={event => setMissingPolicy(event.target.value as MissingPolicy)}>
              <option value="exclude_attempt">Exclude incomplete attempt</option>
              <option value="incorrect">Score missing as incorrect</option>
            </select>
          </label>
        </div>
      </div>

      {error && <div role="alert" className="flex items-start gap-2 rounded-xl border border-red-200 bg-red-50 p-3 text-sm text-red-800"><AlertTriangle className="mt-0.5 h-4 w-4 shrink-0" />{error}</div>}

      {reportBusy ? (
        <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4" aria-label="Loading CTT report">
          {Array.from({ length: 4 }).map((_, index) => <div key={index} className="h-24 animate-pulse rounded-xl bg-gray-200" />)}
        </div>
      ) : report ? (
        <>
          <div className="flex flex-wrap items-center gap-2 text-sm text-gray-600">
            <BookOpenCheck className="h-4 w-4" />
            <span className="font-medium text-gray-800">{selectedExam?.title ?? 'Selected examination'}</span>
            <span>· {report.usableAttemptCount} usable of {report.attemptCount} attempts</span>
            {report.excludedInvalidatedAttemptCount > 0 && <span>· {report.excludedInvalidatedAttemptCount} invalidated excluded</span>}
          </div>

          {report.warnings.length > 0 && <div className="rounded-xl border border-amber-200 bg-amber-50 p-3 text-sm text-amber-900"><div className="mb-1 flex items-center gap-2 font-semibold"><ShieldAlert className="h-4 w-4" />Interpret with care</div><ul className="list-inside list-disc space-y-1">{report.warnings.map(warning => <li key={warning}>{warning}</li>)}</ul></div>}

          <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
            <SummaryCard label="Scored attempts" value={String(report.test.attemptN)} note={`${report.test.itemN} items · missing: ${report.test.missingPolicy === 'incorrect' ? 'incorrect' : 'exclude incomplete'}`} />
            <SummaryCard label="Mean score" value={metric(report.test.mean)} note={`Median ${metric(report.test.median)} · SD ${metric(report.test.standardDeviation)}`} />
            <SummaryCard label="KR-20 reliability" value={metric(report.test.kr20)} note="Dichotomously scored items" />
            <SummaryCard label="Cronbach alpha / SEM" value={metric(report.test.cronbachAlpha)} note={`Standard error of measurement: ${metric(report.test.sem)}`} />
          </div>

          {report.items.length === 0 ? <div className="rounded-xl border border-dashed border-gray-300 bg-white p-8 text-center text-sm text-gray-600">This examination has no analyzable item responses yet.</div> : (
            <div className="overflow-x-auto rounded-xl border border-gray-200 bg-white">
              <table className="min-w-[1050px] w-full text-left">
                <thead className="bg-gray-100 text-xs uppercase tracking-wide text-gray-500"><tr><th className="px-4 py-3">Item</th><th className="px-4 py-3">Difficulty</th><th className="px-4 py-3">95% interval</th><th className="px-4 py-3">D index</th><th className="px-4 py-3">Corrected r</th><th className="px-4 py-3">Omitted</th><th className="px-4 py-3">Option frequency</th></tr></thead>
                <tbody>{report.items.map(item => <ItemRow key={item.itemId} item={item} />)}</tbody>
              </table>
            </div>
          )}
          <p className="text-xs leading-relaxed text-gray-500">Difficulty is the observed correct-response proportion. Item estimates can be unstable with small samples. The 27% upper/lower grouping is used where sample size permits; unavailable or degenerate statistics are shown as em dashes. CTT results describe this examination’s observed responses and are not calibrated ability scores.</p>
        </>
      ) : !error ? <div className="rounded-xl border border-dashed border-gray-300 bg-white p-8 text-center text-sm text-gray-600">{exams.length === 0 ? 'Create an examination before viewing item statistics.' : 'Select an examination to view its report.'}</div> : null}
    </section>
  );
}
