import React, { useEffect, useState } from 'react';
import { AlertTriangle, BarChart3, ShieldAlert } from 'lucide-react';
import { examApi, type ExamResponse } from '@/entities/exam';
import { psychometricApi, type AdaptiveResultsReport } from '@/entities/psychometric';

function metric(value: number | null, digits = 2) {
  return value === null || !Number.isFinite(value) ? '—' : value.toFixed(digits);
}

function percent(value: number | null) {
  return value === null || !Number.isFinite(value) ? '—' : `${(value * 100).toFixed(1)}%`;
}

function rawPercent(value: number | null) {
  return value === null || !Number.isFinite(value) ? '—' : `${value.toFixed(1)}%`;
}

function SummaryCard({ label, value, note }: { label: string; value: string; note: string }) {
  return <div className="rounded-xl border border-gray-200 bg-white p-4">
    <div className="text-xs font-semibold uppercase tracking-wide text-gray-500">{label}</div>
    <div className="mt-2 text-2xl font-semibold text-gray-900">{value}</div>
    <div className="mt-1 text-xs text-gray-500">{note}</div>
  </div>;
}

export function AdaptiveResultsSection() {
  const [exams, setExams] = useState<ExamResponse[]>([]);
  const [examId, setExamId] = useState('');
  const [report, setReport] = useState<AdaptiveResultsReport | null>(null);
  const [loadingExams, setLoadingExams] = useState(true);
  const [loadingReport, setLoadingReport] = useState(false);
  const [releaseBusy, setReleaseBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [releaseNotice, setReleaseNotice] = useState<string | null>(null);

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
    setReport(null);
    psychometricApi.getAdaptiveResultsReport(examId).then(next => {
      if (active) setReport(next);
    }).catch(reason => {
      if (active) setError(reason instanceof Error ? reason.message : String(reason));
    }).finally(() => {
      if (active) setLoadingReport(false);
    });
    return () => { active = false; };
  }, [examId]);

  const selectedExam = exams.find(exam => exam.id === examId);
  const reportBusy = loadingExams || loadingReport;
  const bins = report?.results.abilityDistribution.bins ?? [];
  const maxBinCount = Math.max(1, ...bins.map(bin => bin.count));
  const stoppingReasons = Object.entries(report?.results.stoppingReasons ?? {});

  const releaseResults = async () => {
    if (!examId) return;
    setReleaseBusy(true);
    setError(null);
    setReleaseNotice(null);
    try {
      const result = await psychometricApi.releaseAdaptiveResults(examId);
      setReleaseNotice(`${result.releasedCount} completed adaptive result${result.releasedCount === 1 ? '' : 's'} released to students.`);
    } catch (reason) {
      setError(reason instanceof Error ? reason.message : String(reason));
    } finally {
      setReleaseBusy(false);
    }
  };

  return <section className="space-y-4 rounded-2xl border border-gray-200 bg-gray-50/70 p-4 sm:p-6">
    <div className="flex flex-col gap-4 lg:flex-row lg:items-end lg:justify-between">
      <div className="flex items-start gap-3">
        <div className="rounded-xl bg-indigo-100 p-2 text-indigo-700"><BarChart3 className="h-5 w-5" /></div>
        <div>
          <h2 className="text-lg font-semibold text-gray-900">Adaptive examination results</h2>
          <p className="mt-1 max-w-2xl text-sm text-gray-600">De-identified completion and measurement summaries for an owned examination.</p>
        </div>
      </div>
      <label className="text-xs font-medium text-gray-600">
        Examination
        <select aria-label="Adaptive results examination" className="mt-1 block h-10 min-w-60 rounded-lg border border-gray-300 bg-white px-3 text-sm text-gray-900" value={examId} onChange={event => setExamId(event.target.value)} disabled={loadingExams || exams.length === 0}>
          {exams.length === 0 && <option value="">No examinations found</option>}
          {exams.map(exam => <option key={exam.id} value={exam.id}>{exam.title}</option>)}
        </select>
      </label>
    </div>

    {error && <div role="alert" className="flex items-start gap-2 rounded-xl border border-red-200 bg-red-50 p-3 text-sm text-red-800"><AlertTriangle className="mt-0.5 h-4 w-4 shrink-0" />{error}</div>}

    {reportBusy ? <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4" aria-label="Loading adaptive results report">
      {Array.from({ length: 4 }).map((_, index) => <div key={index} className="h-24 animate-pulse rounded-xl bg-gray-200" />)}
    </div> : report ? <>
      {report.sessionCounts.completed > 0 && <div className="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-indigo-200 bg-indigo-50 p-3">
        <p className="text-sm text-indigo-950">Completed results follow this exam's release policy. You can release completed, valid results to students now.</p>
        <button type="button" disabled={releaseBusy} onClick={() => { void releaseResults(); }} className="rounded-lg bg-indigo-700 px-3 py-2 text-sm font-semibold text-white disabled:opacity-50">{releaseBusy ? 'Releasing…' : 'Release completed results'}</button>
        {releaseNotice && <p role="status" className="w-full text-sm text-indigo-900">{releaseNotice}</p>}
      </div>}
      <div className="flex flex-wrap items-center gap-2 text-sm text-gray-600">
        <span className="font-medium text-gray-800">{selectedExam?.title ?? report.exam.title}</span>
        <span>· {report.exam.subject}</span>
        <span>· {report.results.sampleSize} valid completed result{report.results.sampleSize === 1 ? '' : 's'}</span>
      </div>

      {report.warnings.length > 0 && <div className="rounded-xl border border-amber-200 bg-amber-50 p-3 text-sm text-amber-900">
        <div className="mb-1 flex items-center gap-2 font-semibold"><ShieldAlert className="h-4 w-4" />Interpret with care</div>
        <ul className="list-inside list-disc space-y-1">{report.warnings.map(warning => <li key={warning}>{warning}</li>)}</ul>
      </div>}

      <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
        <SummaryCard label="Sessions" value={String(report.sessionCounts.total)} note={`${report.sessionCounts.active} active · ${report.sessionCounts.completed} completed`} />
        <SummaryCard label="Invalidated / expired" value={String(report.sessionCounts.invalidated + report.sessionCounts.expired)} note="Shown separately from valid result summaries" />
        <SummaryCard label="Mean raw percentage" value={rawPercent(report.results.meanRawPercentage)} note="Descriptive only; adaptive forms differ in difficulty" />
        <SummaryCard label="Precision target met" value={percent(report.results.precisionRate)} note={`${report.results.precisionMetCount} of ${report.results.sampleSize} valid results`} />
        <SummaryCard label="Mean construct ability" value={metric(report.results.meanAbility)} note={`Median ${metric(report.results.medianAbility)} · sample SD ${metric(report.results.sampleStandardDeviationAbility)}`} />
        <SummaryCard label="Mean ability uncertainty" value={metric(report.results.meanAbilityStandardError)} note="Mean posterior standard error for valid results" />
        <SummaryCard label="Mean calibrated scale score" value={metric(report.results.meanScaledScore)} note={`Mean scale standard error ${metric(report.results.meanScaledStandardError)}`} />
        <SummaryCard label="Valid result sample" value={String(report.results.sampleSize)} note="Invalidated sessions are excluded from ability summaries" />
      </div>

      <div className="grid gap-4 lg:grid-cols-2">
        <section className="rounded-xl border border-gray-200 bg-white p-4" aria-labelledby="adaptive-ability-distribution-heading">
          <h3 id="adaptive-ability-distribution-heading" className="text-sm font-semibold text-gray-900">Construct ability distribution</h3>
          <p className="mt-1 text-xs text-gray-500">Bins use {report.results.abilityDistribution.binWidth.toFixed(2)} construct-scale units; no population norm is implied.</p>
          {bins.length === 0 ? <p className="mt-4 text-sm text-gray-500">No valid completed ability estimates are available.</p> : <div className="mt-4 space-y-2">
            {bins.map(bin => <div key={bin.range} className="grid grid-cols-[9rem_1fr_2rem] items-center gap-3 text-xs text-gray-600">
              <span>{bin.range}</span>
              <div className="h-2 overflow-hidden rounded-full bg-gray-100" role="img" aria-label={`${bin.count} valid results in construct ability range ${bin.range}`}>
                <div className="h-full rounded-full bg-indigo-600" style={{ width: `${Math.max(8, (bin.count / maxBinCount) * 100)}%` }} />
              </div>
              <span className="text-right font-semibold text-gray-800">{bin.count}</span>
            </div>)}
          </div>}
        </section>

        <section className="rounded-xl border border-gray-200 bg-white p-4" aria-labelledby="adaptive-stopping-reasons-heading">
          <h3 id="adaptive-stopping-reasons-heading" className="text-sm font-semibold text-gray-900">Stopping reasons</h3>
          {stoppingReasons.length === 0 ? <p className="mt-4 text-sm text-gray-500">No adaptive sessions have stopped yet.</p> : <dl className="mt-3 divide-y divide-gray-100">
            {stoppingReasons.map(([reason, count]) => <div key={reason} className="flex justify-between gap-4 py-2 text-sm"><dt className="capitalize text-gray-600">{reason.replaceAll('_', ' ')}</dt><dd className="font-semibold text-gray-900">{count}</dd></div>)}
          </dl>}
        </section>
      </div>

      <p className="text-xs leading-relaxed text-gray-500">{report.interpretation} Ability summaries exclude invalidated attempts and are descriptive, not evidence of statistical significance. Raw percentages across adaptive examinations should not be treated as equivalent scores.</p>
    </> : !error ? <div className="rounded-xl border border-dashed border-gray-300 bg-white p-8 text-center text-sm text-gray-600">{exams.length === 0 ? 'Create an examination before viewing adaptive results.' : 'Select an examination to view adaptive results.'}</div> : null}
  </section>;
}
