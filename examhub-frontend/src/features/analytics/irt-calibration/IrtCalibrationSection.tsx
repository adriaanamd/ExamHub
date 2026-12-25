import { useEffect, useState, type FormEvent } from 'react';
import { AlertTriangle, BrainCircuit, Plus, RefreshCw } from 'lucide-react';
import { examApi, type ExamResponse } from '@/entities/exam';
import {
  psychometricApi,
  type CalibratedItemSummary,
  type CalibrationModel,
  type CalibrationRun,
  type PsychometricConstruct,
} from '@/entities/psychometric';
import { IrtItemCurves } from './IrtItemCurves';

const modelOptions: ReadonlyArray<{ value: CalibrationModel; label: string; minimumSampleSize: number }> = [
  { value: 'rasch', label: 'Rasch / 1PL', minimumSampleSize: 200 },
  { value: '2pl', label: 'Two parameter / 2PL', minimumSampleSize: 500 },
  { value: '3pl', label: 'Three parameter / 3PL', minimumSampleSize: 1000 },
];

type ItemReviewStatus = 'eligible' | 'flagged' | 'retired';

function metric(value: number | null | undefined) {
  return typeof value === 'number' && Number.isFinite(value) ? value.toFixed(3) : '—';
}

function CalibrationItemTable({
  items,
  model,
  selectedItemId,
  onSelect,
  onReview,
  reviewingItemId,
}: {
  items: CalibratedItemSummary[];
  model: CalibrationModel;
  selectedItemId: string;
  onSelect: (itemId: string) => void;
  onReview: (item: CalibratedItemSummary, status: ItemReviewStatus) => void;
  reviewingItemId: string;
}) {
  return (
    <div className="overflow-x-auto rounded-xl border border-gray-200 bg-white">
      <table className="min-w-[1040px] w-full text-left text-sm">
        <thead className="bg-gray-100 text-xs uppercase tracking-wide text-gray-500">
          <tr><th className="px-3 py-2">Item</th><th className="px-3 py-2">Difficulty b</th><th className="px-3 py-2">Discrimination a</th><th className="px-3 py-2">Guessing c</th><th className="px-3 py-2">n</th><th className="px-3 py-2">Residual fit</th><th className="px-3 py-2">Lifecycle</th><th className="px-3 py-2">Review action</th></tr>
        </thead>
        <tbody>
          {items.map(item => (
            <tr key={item.itemId} className={`border-t border-gray-100 ${selectedItemId === item.itemId ? 'bg-indigo-50/70' : ''}`}>
              <td className="px-3 py-2"><button type="button" className="font-medium text-indigo-700 underline-offset-2 hover:underline" onClick={() => onSelect(item.itemId)}>{item.itemId}</button></td>
              <td className="px-3 py-2">{metric(item.difficulty)} <span className="text-xs text-gray-500">± {metric(item.difficultyStandardError)}</span></td>
              <td className="px-3 py-2">{model === 'rasch' ? '1.000 (fixed)' : <>{metric(item.discrimination)} <span className="text-xs text-gray-500">± {metric(item.discriminationStandardError)}</span></>}</td>
              <td className="px-3 py-2">{model === '3pl' ? <>{metric(item.guessing)} <span className="text-xs text-gray-500">± {metric(item.guessingStandardError)}</span></> : '0 (fixed)'}</td>
              <td className="px-3 py-2">{item.validResponseCount}</td>
              <td className="px-3 py-2 text-xs text-gray-700">
                <span>RMS {metric(typeof item.fitStatistics?.standardizedResidualRms === 'number' ? item.fitStatistics.standardizedResidualRms : null)}</span>
                {model === 'rasch' && <span className="ml-2">Infit {metric(typeof item.fitStatistics?.infitMeanSquare === 'number' ? item.fitStatistics.infitMeanSquare : null)} · Outfit {metric(typeof item.fitStatistics?.outfitMeanSquare === 'number' ? item.fitStatistics.outfitMeanSquare : null)}</span>}
              </td>
              <td className="px-3 py-2"><span className={`rounded-full px-2 py-1 text-xs font-medium ${item.eligibility === 'flagged' ? 'bg-amber-100 text-amber-800' : item.eligibility === 'eligible' ? 'bg-emerald-100 text-emerald-800' : item.eligibility === 'retired' ? 'bg-gray-200 text-gray-600' : 'bg-gray-100 text-gray-700'}`}>{item.eligibility}</span></td>
              <td className="px-3 py-2">
                {item.eligibility === 'retired' ? <span className="text-xs text-gray-500">Retired</span> : item.eligibility === 'eligible' ? <span className="text-xs text-emerald-800">Approved for CAT</span> : (
                  <div className="flex flex-wrap gap-1">
                    <button type="button" aria-label={`Approve ${item.itemId} for CAT`} disabled={reviewingItemId === item.itemId} onClick={() => onReview(item, 'eligible')} className="rounded-md bg-emerald-700 px-2 py-1 text-xs font-medium text-white disabled:opacity-50">Approve</button>
                    <button type="button" aria-label={`Flag ${item.itemId}`} disabled={reviewingItemId === item.itemId} onClick={() => onReview(item, 'flagged')} className="rounded-md border border-amber-300 px-2 py-1 text-xs font-medium text-amber-900 disabled:opacity-50">Flag</button>
                    <button type="button" aria-label={`Retire ${item.itemId}`} disabled={reviewingItemId === item.itemId} onClick={() => onReview(item, 'retired')} className="rounded-md border border-gray-300 px-2 py-1 text-xs font-medium text-gray-700 disabled:opacity-50">Retire</button>
                  </div>
                )}
              </td>
            </tr>
          ))}
        </tbody>
      </table>
    </div>
  );
}

export function IrtCalibrationSection() {
  const [exams, setExams] = useState<ExamResponse[]>([]);
  const [constructs, setConstructs] = useState<PsychometricConstruct[]>([]);
  const [examId, setExamId] = useState('');
  const [constructId, setConstructId] = useState('');
  const [model, setModel] = useState<CalibrationModel>('rasch');
  const [runId, setRunId] = useState('');
  const [run, setRun] = useState<CalibrationRun | null>(null);
  const [items, setItems] = useState<CalibratedItemSummary[]>([]);
  const [selectedItemId, setSelectedItemId] = useState('');
  const [loading, setLoading] = useState(true);
  const [submitting, setSubmitting] = useState(false);
  const [showCreate, setShowCreate] = useState(false);
  const [constructKey, setConstructKey] = useState('');
  const [displayName, setDisplayName] = useState('');
  const [subject, setSubject] = useState('');
  const [error, setError] = useState<string | null>(null);
  const [notice, setNotice] = useState<string | null>(null);
  const [reviewNotes, setReviewNotes] = useState('');
  const [reviewConfirmed, setReviewConfirmed] = useState(false);
  const [reviewingItemId, setReviewingItemId] = useState('');

  useEffect(() => {
    let active = true;
    Promise.all([examApi.getAll(), psychometricApi.listConstructs()]).then(([examRows, constructRows]) => {
      if (!active) return;
      setExams(examRows);
      setConstructs(constructRows);
      setExamId(examRows[0]?.id ?? '');
      setConstructId(constructRows[0]?.id ?? '');
    }).catch(reason => {
      if (active) setError(reason instanceof Error ? reason.message : String(reason));
    }).finally(() => {
      if (active) setLoading(false);
    });
    return () => { active = false; };
  }, []);

  useEffect(() => {
    if (!runId) return;
    let active = true;
    let timer: number | undefined;
    const refresh = async () => {
      try {
        const result = await psychometricApi.getCalibration(runId);
        if (!active) return;
        setRun(result.run);
        setItems(result.items);
        setSelectedItemId(current => current && result.items.some(item => item.itemId === current)
          ? current
          : result.items[0]?.itemId ?? '');
        if (result.run.status === 'queued' || result.run.status === 'running') {
          timer = window.setTimeout(() => { void refresh(); }, 2500);
        }
      } catch (reason) {
        if (active) setError(reason instanceof Error ? reason.message : String(reason));
      }
    };
    void refresh();
    return () => {
      active = false;
      if (timer !== undefined) window.clearTimeout(timer);
    };
  }, [runId]);

  const createConstruct = async (event: FormEvent<HTMLFormElement>) => {
    event.preventDefault();
    setSubmitting(true);
    setError(null);
    try {
      const nextConstruct = await psychometricApi.createConstruct({ constructKey, displayName, subject });
      setConstructs(current => [...current.filter(item => item.id !== nextConstruct.id), nextConstruct]);
      setConstructId(nextConstruct.id);
      setShowCreate(false);
      setConstructKey('');
      setDisplayName('');
      setSubject('');
    } catch (reason) {
      setError(reason instanceof Error ? reason.message : String(reason));
    } finally {
      setSubmitting(false);
    }
  };

  const startCalibration = async () => {
    if (!constructId || !examId) return;
    setSubmitting(true);
    setRun(null);
    setItems([]);
    setSelectedItemId('');
    setError(null);
    setNotice(null);
    setReviewConfirmed(false);
    try {
      const nextRun = await psychometricApi.enqueueCalibration(constructId, examId, model);
      setRun(nextRun);
      setRunId(nextRun.id);
    } catch (reason) {
      setError(reason instanceof Error ? reason.message : String(reason));
    } finally {
      setSubmitting(false);
    }
  };

  const reviewItem = async (item: CalibratedItemSummary, status: ItemReviewStatus) => {
    if (!runId) return;
    setReviewingItemId(item.itemId);
    setError(null);
    setNotice(null);
    try {
      const result = await psychometricApi.reviewCalibrationItem(runId, item.itemId, {
        revisionSha256: item.revisionSha256,
        status,
        reviewNotes,
      });
      setItems(current => current.map(candidate => candidate.itemId === item.itemId
        ? { ...candidate, eligibility: status, lifecycleStatus: status === 'eligible' ? 'calibrated' : status }
        : candidate));
      setNotice(status === 'eligible' ? `${item.itemId} is approved for production CAT.` : `${item.itemId} was marked ${status}.`);
      if (status !== 'eligible') setReviewConfirmed(false);
      if (result.outcome !== 'reviewed') setError('Calibration review did not complete. Refresh the run and try again.');
    } catch (reason) {
      setError(reason instanceof Error ? reason.message : String(reason));
    } finally {
      setReviewingItemId('');
    }
  };

  const activateRun = async () => {
    if (!run || !items.some(item => item.eligibility === 'eligible') || !reviewConfirmed) return;
    setSubmitting(true);
    setError(null);
    setNotice(null);
    try {
      const result = await psychometricApi.activateCalibration(run.id, { reviewNotes });
      setConstructs(current => current.map(construct => construct.id === run.constructId
        ? { ...construct, previousCalibrationRunId: construct.activeCalibrationRunId ?? null, activeCalibrationRunId: run.id, status: 'active' }
        : construct));
      setNotice(`Calibration ${result.activeCalibrationRunId ?? run.id} is active for future adaptive examinations.`);
    } catch (reason) {
      setError(reason instanceof Error ? reason.message : String(reason));
    } finally {
      setSubmitting(false);
    }
  };

  const rollbackRun = async () => {
    if (!constructId || !selectedConstruct?.previousCalibrationRunId) return;
    setSubmitting(true);
    setError(null);
    setNotice(null);
    try {
      const result = await psychometricApi.rollbackCalibration(constructId, { reviewNotes });
      setConstructs(current => current.map(construct => construct.id === constructId
        ? { ...construct, activeCalibrationRunId: result.activeCalibrationRunId ?? null, previousCalibrationRunId: null }
        : construct));
      setNotice(`Restored previous calibration ${result.activeCalibrationRunId ?? 'none'} for future sessions.`);
    } catch (reason) {
      setError(reason instanceof Error ? reason.message : String(reason));
    } finally {
      setSubmitting(false);
    }
  };

  const selectedConstruct = constructs.find(construct => construct.id === constructId) ?? null;
  const selectedItem = items.find(item => item.itemId === selectedItemId) ?? null;
  const isRunning = run?.status === 'queued' || run?.status === 'running';
  const sampleRequirement = modelOptions.find(option => option.value === model)?.minimumSampleSize ?? 200;

  return (
    <section aria-labelledby="irt-calibration-heading" className="space-y-4 rounded-2xl border border-gray-200 bg-gray-50/70 p-4 sm:p-6">
      <div className="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
        <div className="flex items-start gap-3">
          <div className="rounded-xl bg-teal-100 p-2 text-teal-800"><BrainCircuit className="h-5 w-5" /></div>
          <div>
            <h2 id="irt-calibration-heading" className="text-lg font-semibold text-gray-900">IRT calibration</h2>
            <p className="mt-1 max-w-2xl text-sm text-gray-600">Fit a construct specific Rasch, 2PL, or 3PL model and inspect uncertainty and item information.</p>
          </div>
        </div>
        <button type="button" className="inline-flex h-10 items-center justify-center gap-2 rounded-lg border border-gray-300 bg-white px-3 text-sm font-medium text-gray-700 disabled:opacity-50" onClick={() => { setError(null); void psychometricApi.listConstructs().then(setConstructs).catch(reason => setError(reason instanceof Error ? reason.message : String(reason))); }} disabled={loading || submitting}>
          <RefreshCw className="h-4 w-4" /> Refresh constructs
        </button>
      </div>

      {error && <div role="alert" className="flex items-start gap-2 rounded-xl border border-red-200 bg-red-50 p-3 text-sm text-red-800"><AlertTriangle className="mt-0.5 h-4 w-4 shrink-0" />{error}</div>}
      {notice && <div role="status" className="rounded-xl border border-emerald-200 bg-emerald-50 p-3 text-sm text-emerald-900">{notice}</div>}

      {selectedConstruct && <div className="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-gray-200 bg-white p-3 text-sm">
        <div><span className="font-medium text-gray-700">Active calibration for future sessions: </span><span className="font-mono text-xs text-gray-700">{selectedConstruct.activeCalibrationRunId ?? 'none'}</span></div>
        <button type="button" disabled={submitting || !selectedConstruct.previousCalibrationRunId} onClick={() => { void rollbackRun(); }} className="rounded-lg border border-gray-300 bg-white px-3 py-2 text-xs font-semibold text-gray-700 disabled:cursor-not-allowed disabled:opacity-50">Rollback to previous calibration</button>
      </div>}

      <div className="grid gap-3 lg:grid-cols-[1fr_1fr_1fr_auto] lg:items-end">
        <label className="text-xs font-medium text-gray-600">Examination
          <select aria-label="Calibration examination" className="mt-1 block h-10 w-full rounded-lg border border-gray-300 bg-white px-3 text-sm text-gray-900" value={examId} onChange={event => setExamId(event.target.value)} disabled={loading || exams.length === 0}>
            {exams.length === 0 && <option value="">No examinations found</option>}
            {exams.map(exam => <option key={exam.id} value={exam.id}>{exam.title}</option>)}
          </select>
        </label>
        <label className="text-xs font-medium text-gray-600">Assessment construct
          <select aria-label="Calibration construct" className="mt-1 block h-10 w-full rounded-lg border border-gray-300 bg-white px-3 text-sm text-gray-900" value={constructId} onChange={event => setConstructId(event.target.value)} disabled={loading || constructs.length === 0}>
            {constructs.length === 0 && <option value="">Create a construct first</option>}
            {constructs.map(construct => <option key={construct.id} value={construct.id}>{construct.displayName} · {construct.subject}</option>)}
          </select>
        </label>
        <label className="text-xs font-medium text-gray-600">Calibration model
          <select aria-label="Calibration model" className="mt-1 block h-10 w-full rounded-lg border border-gray-300 bg-white px-3 text-sm text-gray-900" value={model} onChange={event => setModel(event.target.value as CalibrationModel)}>
            {modelOptions.map(option => <option key={option.value} value={option.value}>{option.label} · n ≥ {option.minimumSampleSize}</option>)}
          </select>
        </label>
        <button type="button" className="h-10 rounded-lg bg-indigo-600 px-4 text-sm font-semibold text-white hover:bg-indigo-700 disabled:cursor-not-allowed disabled:opacity-50" onClick={() => { void startCalibration(); }} disabled={loading || submitting || !examId || !constructId}>
          {submitting ? 'Submitting…' : 'Start calibration'}
        </button>
      </div>

      <p className="text-xs text-gray-500">Current operational minimum: {sampleRequirement} valid attempts. These safeguards are not universal evidence of statistical adequacy. The construct subject must match the examination subject.</p>

      {constructs.length === 0 && !showCreate && <button type="button" className="inline-flex items-center gap-2 rounded-lg border border-indigo-200 bg-white px-3 py-2 text-sm font-medium text-indigo-700" onClick={() => setShowCreate(true)}><Plus className="h-4 w-4" /> Create assessment construct</button>}
      {constructs.length > 0 && !showCreate && <button type="button" className="inline-flex items-center gap-2 text-sm font-medium text-indigo-700 hover:underline" onClick={() => setShowCreate(true)}><Plus className="h-4 w-4" /> Add construct</button>}
      {showCreate && (
        <form className="grid gap-3 rounded-xl border border-indigo-100 bg-white p-4 sm:grid-cols-2" onSubmit={event => { void createConstruct(event); }}>
          <h3 className="sm:col-span-2 text-sm font-semibold text-gray-900">Create assessment construct</h3>
          <label className="text-xs font-medium text-gray-600">Stable key<input required maxLength={96} value={constructKey} onChange={event => setConstructKey(event.target.value)} className="mt-1 h-10 w-full rounded-lg border border-gray-300 px-3 text-sm" placeholder="discrete-math-logic" /></label>
          <label className="text-xs font-medium text-gray-600">Display name<input required maxLength={191} value={displayName} onChange={event => setDisplayName(event.target.value)} className="mt-1 h-10 w-full rounded-lg border border-gray-300 px-3 text-sm" placeholder="Discrete Mathematics: Logic" /></label>
          <label className="text-xs font-medium text-gray-600 sm:col-span-2">Subject<input required maxLength={191} value={subject} onChange={event => setSubject(event.target.value)} className="mt-1 h-10 w-full rounded-lg border border-gray-300 px-3 text-sm" placeholder="Must match the examination subject" /></label>
          <div className="flex gap-2 sm:col-span-2"><button disabled={submitting} className="h-9 rounded-lg bg-indigo-600 px-3 text-sm font-semibold text-white disabled:opacity-50">Save construct</button><button type="button" className="h-9 rounded-lg border border-gray-300 px-3 text-sm" onClick={() => setShowCreate(false)}>Cancel</button></div>
        </form>
      )}

      {run && <div role="status" className="rounded-xl border border-gray-200 bg-white p-4">
        <div className="flex flex-wrap items-center justify-between gap-2">
          <div><div className="text-sm font-semibold text-gray-900">{run.model.toUpperCase()} calibration · {run.status}</div><div className="mt-1 text-xs text-gray-500">Run {run.id} · {run.sampleSize} attempts · {run.iterationCount ?? 0} iterations</div></div>
          {isRunning && <span className="animate-pulse text-xs font-medium text-indigo-700">Checking for results…</span>}
        </div>
        {run.failureCode && <p className="mt-3 text-sm text-red-700">Calibration failed: {run.failureCode}</p>}
        {run.diagnostics && <div className="mt-3 grid gap-2 text-xs text-gray-700 sm:grid-cols-3">
          <div>Marginal log likelihood <strong>{metric(run.logLikelihood)}</strong></div>
          <div>AIC <strong>{metric(run.diagnostics.aic)}</strong></div>
          <div>BIC <strong>{metric(run.diagnostics.bic)}</strong></div>
        </div>}
        {run.diagnostics?.warnings && run.diagnostics.warnings.length > 0 && <ul className="mt-3 list-inside list-disc space-y-1 text-xs text-amber-800">{run.diagnostics.warnings.map(warning => <li key={warning}>{warning.replaceAll('_', ' ')}</li>)}</ul>}
      </div>}

      {items.length > 0 && run && <>
        <div className="rounded-xl border border-amber-200 bg-amber-50 p-3 text-sm text-amber-900"><strong>Review before production use.</strong> Convergence alone does not establish model fit. Approving an item records your review and enforces sample and uncertainty checks; it does not establish real-world psychometric validity.</div>
        {run.diagnostics?.residualDiagnostics && <div className="space-y-2 rounded-xl border border-slate-200 bg-slate-50 p-3 text-sm text-slate-800" aria-label="Exploratory residual diagnostics">
          <h3 className="font-semibold">Exploratory residual diagnostics</h3>
          <p>Largest absolute residual correlation: {metric(run.diagnostics.residualDiagnostics.localDependence?.maximumAbsoluteResidualCorrelation)} across {run.diagnostics.residualDiagnostics.localDependence?.pairCount ?? 0} item pairs with at least {run.diagnostics.residualDiagnostics.localDependence?.minimumPairSample ?? 30} joint responses.</p>
          <p>Residual PCA first-to-second eigenvalue ratio: {metric(run.diagnostics.residualDiagnostics.exploratoryResidualPca?.firstToSecondEigenvalueRatio)}. This is a screening summary, not a formal dimensionality test or significance result.</p>
          {run.diagnostics.residualDiagnostics.localDependence?.pairwiseItemsSampled && <p>Pairwise calculations use a deterministic subset of 100 items to bound worker cost.</p>}
          {(run.diagnostics.residualDiagnostics.localDependence?.largestPairs ?? []).slice(0, 5).map(pair => <p key={`${pair.itemIdA}:${pair.itemIdB}`} className="text-xs">{pair.itemIdA} · {pair.itemIdB}: r = {metric(pair.standardizedResidualCorrelation)} (n = {pair.validPairCount})</p>)}
        </div>}
        <CalibrationItemTable items={items} model={run.model} selectedItemId={selectedItemId} onSelect={setSelectedItemId} onReview={(item, status) => { void reviewItem(item, status); }} reviewingItemId={reviewingItemId} />
        {selectedItem && <div className="space-y-2"><h3 className="text-sm font-semibold text-gray-900">Curves for {selectedItem.itemId}</h3><IrtItemCurves item={selectedItem} model={run.model} /></div>}
        <div className="grid gap-3 rounded-xl border border-gray-200 bg-white p-4 sm:grid-cols-[1fr_auto] sm:items-end">
          <label className="text-xs font-medium text-gray-600">Review notes<textarea aria-label="Calibration review notes" maxLength={1000} rows={2} value={reviewNotes} onChange={event => setReviewNotes(event.target.value)} className="mt-1 block w-full rounded-lg border border-gray-300 bg-white p-2 text-sm text-gray-900" placeholder="Record the diagnostic review and any limitations." /></label>
          <div className="space-y-2">
            <label className="flex max-w-xl items-start gap-2 text-xs leading-relaxed text-gray-700"><input aria-label="Confirm calibration review" type="checkbox" checked={reviewConfirmed} onChange={event => setReviewConfirmed(event.target.checked)} className="mt-0.5" />I reviewed the sample sizes, parameter uncertainty, item curves, and fit warnings for this run.</label>
            <button type="button" disabled={submitting || run.status !== 'converged' || !items.some(item => item.eligibility === 'eligible') || !reviewConfirmed} onClick={() => { void activateRun(); }} className="h-10 w-full rounded-lg bg-emerald-700 px-4 text-sm font-semibold text-white disabled:cursor-not-allowed disabled:opacity-50">Activate reviewed items for future CAT</button>
          </div>
        </div>
      </>}
    </section>
  );
}
