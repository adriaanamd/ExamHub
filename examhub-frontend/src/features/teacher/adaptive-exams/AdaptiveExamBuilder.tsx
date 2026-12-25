import React, { useEffect, useMemo, useState } from 'react';
import { AlertCircle, CheckCircle2, ClipboardCheck, FlaskConical, Save, Send } from 'lucide-react';
import { examApi, type ExamResponse } from '@/entities/exam';
import { psychometricApi, type AdaptiveConfiguration, type CalibrationRun, type PsychometricConstruct } from '@/entities/psychometric';

type FormState = {
  strategy: 'max_information' | 'randomesque' | 'posterior_weighted';
  estimator: 'eap' | 'map' | 'mle';
  minimumLength: string;
  maximumLength: string;
  precisionTarget: string;
  durationMinutes: string;
  maximumExposure: string;
  priorMean: string;
  priorStandardDeviation: string;
  scaleSlope: string;
  scaleIntercept: string;
  randomesqueTopK: string;
  topicQuotas: string;
  mandatoryItemIds: string;
  excludedItemIds: string;
  pilotMode: boolean;
  exhaustionPolicy: 'complete' | 'invalidate';
  resultReleasePolicy: 'teacher_approval' | 'immediate';
};

const defaultForm: FormState = {
  strategy: 'max_information', estimator: 'eap', minimumLength: '10', maximumLength: '30',
  precisionTarget: '0.3', durationMinutes: '60', maximumExposure: '100', priorMean: '0',
  priorStandardDeviation: '1', scaleSlope: '10', scaleIntercept: '50', randomesqueTopK: '5',
  topicQuotas: '{}', mandatoryItemIds: '', excludedItemIds: '', pilotMode: false, exhaustionPolicy: 'invalidate', resultReleasePolicy: 'teacher_approval',
};

function readForm(configuration: Record<string, unknown>): FormState {
  const quotas = configuration.topicQuotas;
  return {
    ...defaultForm,
    strategy: (configuration.selectionStrategy as FormState['strategy']) || defaultForm.strategy,
    estimator: (configuration.abilityEstimator as FormState['estimator']) || defaultForm.estimator,
    minimumLength: String(configuration.minimumLength ?? defaultForm.minimumLength),
    maximumLength: String(configuration.maximumLength ?? defaultForm.maximumLength),
    precisionTarget: String(configuration.precisionTarget ?? defaultForm.precisionTarget),
    durationMinutes: String(Number(configuration.durationSeconds ?? 3600) / 60),
    maximumExposure: String(configuration.maximumExposure ?? defaultForm.maximumExposure),
    priorMean: String(configuration.priorMean ?? defaultForm.priorMean),
    priorStandardDeviation: String(configuration.priorStandardDeviation ?? defaultForm.priorStandardDeviation),
    scaleSlope: String(configuration.scaleSlope ?? defaultForm.scaleSlope),
    scaleIntercept: String(configuration.scaleIntercept ?? defaultForm.scaleIntercept),
    randomesqueTopK: String(configuration.randomesqueTopK ?? defaultForm.randomesqueTopK),
    topicQuotas: JSON.stringify(quotas && typeof quotas === 'object' ? quotas : {}, null, 2),
    mandatoryItemIds: Array.isArray(configuration.mandatoryItemIds) ? configuration.mandatoryItemIds.join(', ') : '',
    excludedItemIds: Array.isArray(configuration.excludedItemIds) ? configuration.excludedItemIds.join(', ') : '',
    pilotMode: configuration.pilotMode === true,
    exhaustionPolicy: configuration.exhaustionPolicy === 'complete' ? 'complete' : 'invalidate',
    resultReleasePolicy: configuration.resultReleasePolicy === 'immediate' ? 'immediate' : 'teacher_approval',
  };
}

function listInput(value: string) {
  return value.split(',').map(item => item.trim()).filter(Boolean);
}

function Field({ label, children }: { label: string; children: React.ReactNode }) {
  return <label className="block text-sm font-medium text-gray-700">{label}<div className="mt-1">{children}</div></label>;
}

const inputClass = 'h-10 w-full rounded-lg border border-gray-300 bg-white px-3 text-sm text-gray-900 focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-100';

export function AdaptiveExamBuilder() {
  const [exams, setExams] = useState<ExamResponse[]>([]);
  const [constructs, setConstructs] = useState<PsychometricConstruct[]>([]);
  const [examId, setExamId] = useState('');
  const [constructId, setConstructId] = useState('');
  const [calibrationRunId, setCalibrationRunId] = useState('');
  const [form, setForm] = useState<FormState>(defaultForm);
  const [run, setRun] = useState<CalibrationRun | null>(null);
  const [saved, setSaved] = useState<AdaptiveConfiguration | null>(null);
  const [feasibility, setFeasibility] = useState<AdaptiveConfiguration['feasibilityReport'] | null>(null);
  const [loading, setLoading] = useState(true);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [notice, setNotice] = useState<string | null>(null);
  const [newConstruct, setNewConstruct] = useState({ constructKey: '', displayName: '', subject: '' });

  useEffect(() => {
    let active = true;
    Promise.all([examApi.getAll(), psychometricApi.listConstructs()]).then(([examRows, constructRows]) => {
      if (!active) return;
      setExams(examRows);
      setConstructs(constructRows);
      setExamId(examRows[0]?.id ?? '');
      setConstructId(constructRows[0]?.id ?? '');
      setCalibrationRunId(constructRows[0]?.activeCalibrationRunId ?? '');
    }).catch(reason => {
      if (active) setError(reason instanceof Error ? reason.message : String(reason));
    }).finally(() => { if (active) setLoading(false); });
    return () => { active = false; };
  }, []);

  useEffect(() => {
    if (!examId) return;
    let active = true;
    psychometricApi.getAdaptiveConfiguration(examId).then(configuration => {
      if (!active) return;
      setSaved(configuration);
      setForm(readForm(configuration.configuration));
      setConstructId(configuration.constructId);
      setCalibrationRunId(configuration.calibrationRunId);
      setFeasibility(configuration.feasibilityReport ?? null);
    }).catch(reason => {
      if (!active) return;
      if ((reason instanceof Error ? reason.message : '').includes('was not found')) {
        setSaved(null);
        setFeasibility(null);
        setForm(defaultForm);
        return;
      }
      setError(reason instanceof Error ? reason.message : String(reason));
    });
    return () => { active = false; };
  }, [examId]);

  const selectedConstruct = useMemo(() => constructs.find(item => item.id === constructId), [constructId, constructs]);
  const selectedExam = useMemo(() => exams.find(item => item.id === examId), [examId, exams]);

  const makePayload = () => {
    let topicQuotas: unknown;
    try { topicQuotas = JSON.parse(form.topicQuotas); } catch { throw new Error('Topic quotas must be valid JSON.'); }
    if (!topicQuotas || typeof topicQuotas !== 'object' || Array.isArray(topicQuotas)) throw new Error('Topic quotas must be a JSON object.');
    return {
      constructId,
      calibrationRunId: calibrationRunId.trim(),
      selectionStrategy: form.strategy,
      abilityEstimator: form.estimator,
      minimumLength: Number(form.minimumLength),
      maximumLength: Number(form.maximumLength),
      precisionTarget: Number(form.precisionTarget),
      durationSeconds: Math.round(Number(form.durationMinutes) * 60),
      maximumExposure: Number(form.maximumExposure),
      priorMean: Number(form.priorMean),
      priorStandardDeviation: Number(form.priorStandardDeviation),
      scaleSlope: Number(form.scaleSlope),
      scaleIntercept: Number(form.scaleIntercept),
      randomesqueTopK: Number(form.randomesqueTopK),
      topicQuotas,
      mandatoryItemIds: listInput(form.mandatoryItemIds),
      excludedItemIds: listInput(form.excludedItemIds),
      pilotMode: form.pilotMode,
      exhaustionPolicy: form.exhaustionPolicy,
      resultReleasePolicy: form.resultReleasePolicy,
    };
  };

  const saveDraft = async () => {
    if (!examId || !constructId || !calibrationRunId.trim()) throw new Error('Choose an examination, construct, and calibration run.');
    const result = await psychometricApi.saveAdaptiveConfiguration(examId, makePayload());
    setSaved(result);
    setNotice('Adaptive configuration saved as a draft.');
    return result;
  };

  const runAction = async (action: () => Promise<void>) => {
    setBusy(true); setError(null); setNotice(null);
    try { await action(); } catch (reason) { setError(reason instanceof Error ? reason.message : String(reason)); }
    finally { setBusy(false); }
  };

  const queueCalibration = () => runAction(async () => {
    if (!examId || !constructId) throw new Error('Choose an examination and construct first.');
    const queued = await psychometricApi.enqueueCalibration(constructId, examId, 'rasch');
    setCalibrationRunId(queued.id);
    setRun(queued);
    setNotice(`Rasch calibration ${queued.id} was queued. It must converge before production publication.`);
  });

  const inspectCalibration = () => runAction(async () => {
    if (!calibrationRunId.trim()) throw new Error('Enter a calibration run id first.');
    const result = await psychometricApi.getCalibration(calibrationRunId.trim());
    setRun(result.run);
    setNotice(`Calibration status: ${result.run.status} · n=${result.run.sampleSize}.`);
  });

  const publish = () => runAction(async () => {
    await saveDraft();
    const result = await psychometricApi.publishAdaptiveConfiguration(examId);
    setSaved(result);
    setFeasibility(result.feasibility);
    setNotice('Adaptive examination published.');
  });

  const createConstruct = () => runAction(async () => {
    const created = await psychometricApi.createConstruct({ ...newConstruct, description: '' });
    setConstructs(current => [created, ...current]);
    setConstructId(created.id);
    setCalibrationRunId('');
    setNotice(`Construct “${created.displayName}” created.`);
  });

  const update = <K extends keyof FormState>(key: K, value: FormState[K]) => setForm(current => ({ ...current, [key]: value }));

  if (loading) return <div className="animate-pulse rounded-2xl bg-gray-100 p-10 text-sm text-gray-500">Loading adaptive examination setup…</div>;
  if (error && exams.length === 0) return <div role="alert" className="rounded-2xl border border-red-200 bg-red-50 p-5 text-sm text-red-800">{error}</div>;

  return (
    <div className="space-y-5">
      <header>
        <h1 className="text-2xl font-bold text-gray-900">Adaptive examination builder</h1>
        <p className="mt-1 max-w-3xl text-sm text-gray-600">Configure an adaptive mode alongside the existing fixed-form exam. The server checks calibration and content feasibility before publication.</p>
      </header>
      {error && <div role="alert" className="flex gap-2 rounded-xl border border-red-200 bg-red-50 p-3 text-sm text-red-800"><AlertCircle className="h-4 w-4 shrink-0" />{error}</div>}
      {notice && <div role="status" className="rounded-xl border border-indigo-200 bg-indigo-50 p-3 text-sm text-indigo-900">{notice}</div>}
      {exams.length === 0 ? <div className="rounded-2xl border border-dashed border-gray-300 p-8 text-center text-sm text-gray-600">Create an examination before configuring adaptive delivery.</div> : (
        <>
          <section className="grid gap-4 rounded-2xl border border-gray-200 bg-white p-5 md:grid-cols-3">
            <Field label="Examination"><select aria-label="Adaptive examination" className={inputClass} value={examId} onChange={event => setExamId(event.target.value)}>{exams.map(exam => <option key={exam.id} value={exam.id}>{exam.title}</option>)}</select></Field>
            <Field label="Assessment construct"><select aria-label="Assessment construct" className={inputClass} value={constructId} onChange={event => { const id = event.target.value; setConstructId(id); setCalibrationRunId(constructs.find(item => item.id === id)?.activeCalibrationRunId ?? ''); }}><option value="">Select a construct</option>{constructs.map(item => <option key={item.id} value={item.id}>{item.displayName} · {item.subject}</option>)}</select></Field>
            <Field label="Calibration run id"><input className={inputClass} aria-label="Calibration run id" value={calibrationRunId} onChange={event => setCalibrationRunId(event.target.value)} placeholder="Select a converged run" /></Field>
          </section>

          {constructs.length === 0 && <section className="grid gap-3 rounded-2xl border border-amber-200 bg-amber-50 p-5 md:grid-cols-4"><div className="md:col-span-4 text-sm font-semibold text-amber-950">Create an assessment construct</div><input aria-label="Construct key" className={inputClass} placeholder="Construct key" value={newConstruct.constructKey} onChange={event => setNewConstruct({ ...newConstruct, constructKey: event.target.value })} /><input aria-label="Construct name" className={inputClass} placeholder="Construct name" value={newConstruct.displayName} onChange={event => setNewConstruct({ ...newConstruct, displayName: event.target.value })} /><input aria-label="Construct subject" className={inputClass} placeholder="Subject" value={newConstruct.subject} onChange={event => setNewConstruct({ ...newConstruct, subject: event.target.value })} /><button type="button" className="rounded-lg bg-gray-900 px-4 text-sm font-semibold text-white" disabled={busy || !newConstruct.constructKey || !newConstruct.displayName || !newConstruct.subject} onClick={createConstruct}>Create construct</button></section>}

          <section className="rounded-2xl border border-indigo-200 bg-indigo-50/60 p-5">
            <div className="flex flex-wrap items-center justify-between gap-3"><div><h2 className="font-semibold text-gray-900">Calibration</h2><p className="mt-1 text-sm text-gray-600">Rasch is the current production calibration queue. Runs need to converge before normal publication.</p></div><div className="flex gap-2"><button type="button" className="inline-flex items-center gap-2 rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm font-medium" disabled={busy || !constructId || !examId} onClick={queueCalibration}><FlaskConical className="h-4 w-4" />Queue Rasch</button><button type="button" className="rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm font-medium" disabled={busy || !calibrationRunId} onClick={inspectCalibration}>Check run</button></div></div>
            {run && <div className="mt-3 flex flex-wrap items-center gap-2 text-sm"><span className="rounded-full bg-white px-3 py-1 font-semibold text-gray-800">{run.status}</span><span className="text-gray-600">{run.model.toUpperCase()} · sample n={run.sampleSize} · {run.id}</span>{run.failureDetail && <span className="text-red-700">{run.failureDetail}</span>}</div>}
            {selectedConstruct?.activeCalibrationRunId && <p className="mt-2 text-xs text-gray-500">Active calibration: {selectedConstruct.activeCalibrationRunId}</p>}
          </section>

          <section className="space-y-5 rounded-2xl border border-gray-200 bg-white p-5">
            <div><h2 className="font-semibold text-gray-900">Selection and stopping</h2><p className="mt-1 text-sm text-gray-500">Defaults use EAP with a standard normal prior and a Rasch calibration.</p></div>
            <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
              <Field label="Item selection"><select aria-label="Item selection strategy" className={inputClass} value={form.strategy} onChange={event => update('strategy', event.target.value as FormState['strategy'])}><option value="max_information">Maximum information</option><option value="randomesque">Randomesque</option><option value="posterior_weighted">Posterior weighted</option></select></Field>
              <Field label="Ability estimator"><select aria-label="Ability estimator" className={inputClass} value={form.estimator} onChange={event => update('estimator', event.target.value as FormState['estimator'])}><option value="eap">EAP</option><option value="map">MAP</option><option value="mle">MLE</option></select></Field>
              <Field label="Minimum items"><input aria-label="Minimum items" className={inputClass} type="number" min="1" value={form.minimumLength} onChange={event => update('minimumLength', event.target.value)} /></Field>
              <Field label="Maximum items"><input aria-label="Maximum items" className={inputClass} type="number" min="1" value={form.maximumLength} onChange={event => update('maximumLength', event.target.value)} /></Field>
              <Field label="Precision target (θ SE)"><input aria-label="Precision target" className={inputClass} type="number" step="0.01" min="0.01" value={form.precisionTarget} onChange={event => update('precisionTarget', event.target.value)} /></Field>
              <Field label="Duration (minutes)"><input aria-label="Adaptive duration" className={inputClass} type="number" min="1" value={form.durationMinutes} onChange={event => update('durationMinutes', event.target.value)} /></Field>
              <Field label="Maximum item exposure"><input aria-label="Maximum item exposure" className={inputClass} type="number" min="1" value={form.maximumExposure} onChange={event => update('maximumExposure', event.target.value)} /></Field>
              <Field label="Randomesque top K"><input aria-label="Randomesque top K" className={inputClass} type="number" min="1" max="20" value={form.randomesqueTopK} onChange={event => update('randomesqueTopK', event.target.value)} /></Field>
            </div>
            <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
              <Field label="Prior mean"><input aria-label="Prior mean" className={inputClass} type="number" step="0.1" value={form.priorMean} onChange={event => update('priorMean', event.target.value)} /></Field>
              <Field label="Prior standard deviation"><input aria-label="Prior standard deviation" className={inputClass} type="number" step="0.1" min="0.01" value={form.priorStandardDeviation} onChange={event => update('priorStandardDeviation', event.target.value)} /></Field>
              <Field label="Scale slope (A)"><input aria-label="Scale slope" className={inputClass} type="number" step="0.1" value={form.scaleSlope} onChange={event => update('scaleSlope', event.target.value)} /></Field>
              <Field label="Scale intercept (B)"><input aria-label="Scale intercept" className={inputClass} type="number" step="0.1" value={form.scaleIntercept} onChange={event => update('scaleIntercept', event.target.value)} /></Field>
            </div>
            <div className="grid gap-4 lg:grid-cols-3">
              <Field label="Topic quotas (JSON)"><textarea aria-label="Topic quotas JSON" className="min-h-32 w-full rounded-lg border border-gray-300 bg-white p-3 font-mono text-xs" value={form.topicQuotas} onChange={event => update('topicQuotas', event.target.value)} /></Field>
              <Field label="Mandatory item ids (comma separated)"><textarea aria-label="Mandatory item ids" className="min-h-32 w-full rounded-lg border border-gray-300 bg-white p-3 text-sm" value={form.mandatoryItemIds} onChange={event => update('mandatoryItemIds', event.target.value)} /></Field>
              <Field label="Excluded item ids (comma separated)"><textarea aria-label="Excluded item ids" className="min-h-32 w-full rounded-lg border border-gray-300 bg-white p-3 text-sm" value={form.excludedItemIds} onChange={event => update('excludedItemIds', event.target.value)} /></Field>
            </div>
            <div className="flex flex-wrap items-center gap-5 text-sm text-gray-700"><label className="flex items-center gap-2"><input type="checkbox" checked={form.pilotMode} onChange={event => update('pilotMode', event.target.checked)} />Pilot mode permits provisional items</label><label className="flex items-center gap-2">Item bank exhaustion<select aria-label="Item bank exhaustion policy" className="ml-2 h-9 rounded-lg border border-gray-300 bg-white px-2" value={form.exhaustionPolicy} onChange={event => update('exhaustionPolicy', event.target.value as FormState['exhaustionPolicy'])}><option value="invalidate">Invalidate session</option><option value="complete">Complete if minimum coverage is met</option></select></label><label className="flex items-center gap-2">Student result release<select aria-label="Adaptive result release policy" className="ml-2 h-9 rounded-lg border border-gray-300 bg-white px-2" value={form.resultReleasePolicy} onChange={event => update('resultReleasePolicy', event.target.value as FormState['resultReleasePolicy'])}><option value="teacher_approval">Teacher approval</option><option value="immediate">Immediately after completion</option></select></label></div>
          </section>

          <div className="flex flex-wrap items-center gap-3"><button type="button" className="inline-flex items-center gap-2 rounded-lg border border-gray-300 bg-white px-4 py-2.5 text-sm font-semibold text-gray-800" disabled={busy || !examId || !constructId || !calibrationRunId} onClick={() => runAction(async () => { await saveDraft(); })}><Save className="h-4 w-4" />Save draft</button><button type="button" className="inline-flex items-center gap-2 rounded-lg bg-indigo-700 px-4 py-2.5 text-sm font-semibold text-white disabled:opacity-50" disabled={busy || !examId || !constructId || !calibrationRunId} onClick={publish}><Send className="h-4 w-4" />Save and publish</button>{saved && <span className="text-sm text-gray-500">Current configuration: {saved.status}{selectedExam ? ` · ${selectedExam.title}` : ''}</span>}</div>
          {feasibility && <section role="status" className={`rounded-xl border p-4 ${feasibility.feasible ? 'border-emerald-200 bg-emerald-50' : 'border-amber-200 bg-amber-50'}`}><div className="flex items-center gap-2 font-semibold text-gray-900">{feasibility.feasible ? <CheckCircle2 className="h-4 w-4 text-emerald-700" /> : <ClipboardCheck className="h-4 w-4 text-amber-700" />}Publication feasibility</div><p className="mt-1 text-sm text-gray-700">{feasibility.availableItemCount ?? '—'} eligible items available</p>{feasibility.reasons?.length ? <ul className="mt-2 list-inside list-disc text-sm text-amber-900">{feasibility.reasons.map(reason => <li key={reason}>{reason}</li>)}</ul> : <p className="mt-1 text-sm text-emerald-800">Configured item count and content quotas passed the server check.</p>}</section>}
          <p className="text-xs leading-relaxed text-gray-500">Ability is specific to this construct. It is not an IQ score or an automatic academic grade. The selected linear transformation scales θ and its uncertainty; it does not establish an official grading policy.</p>
        </>
      )}
    </div>
  );
}
