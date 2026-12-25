import React, { useCallback, useEffect, useRef, useState } from 'react';
import { AlertCircle, CheckCircle2, Clock3, LoaderCircle, Send } from 'lucide-react';
import { psychometricApi, type AdaptiveNextResponse, type AdaptiveStudentItem } from '@/entities/psychometric';

type PendingResponse = { itemId: string; value: string; key: string };
type StoredDraft = { itemId: string; value: string; key?: string };

function sessionStorageKey(examId: string) {
  return `examhub-adaptive-session:${examId}`;
}

function draftStorageKey(sessionId: string) {
  return `examhub-adaptive-draft:${sessionId}`;
}

function readStoredDraft(sessionId: string): StoredDraft | null {
  try {
    const draft = localStorage.getItem(draftStorageKey(sessionId));
    if (!draft) return null;
    const parsed: unknown = JSON.parse(draft);
    if (typeof parsed !== 'object' || parsed === null) throw new Error('Invalid adaptive draft.');
    const candidate = parsed as Partial<StoredDraft>;
    if (typeof candidate.itemId !== 'string'
      || typeof candidate.value !== 'string'
      || (candidate.key !== undefined && typeof candidate.key !== 'string')) {
      throw new Error('Invalid adaptive draft.');
    }
    return candidate as StoredDraft;
  } catch {
    localStorage.removeItem(draftStorageKey(sessionId));
    return null;
  }
}

export function AdaptiveExamSession({ examId }: { examId: string }) {
  const [sessionId, setSessionId] = useState('');
  const [item, setItem] = useState<AdaptiveStudentItem | null>(null);
  const [questionNumber, setQuestionNumber] = useState(1);
  const [answer, setAnswer] = useState('');
  const [pending, setPending] = useState<PendingResponse | null>(null);
  const [loading, setLoading] = useState(true);
  const [submitting, setSubmitting] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [completion, setCompletion] = useState<AdaptiveNextResponse | null>(null);
  const nextRequestRef = useRef<{ sessionId: string; promise: Promise<void> } | null>(null);
  const startRequestRef = useRef<{ examId: string; promise: Promise<string> } | null>(null);

  const loadNext = useCallback((activeSessionId: string) => {
    const existingRequest = nextRequestRef.current;
    if (existingRequest?.sessionId === activeSessionId) return existingRequest.promise;

    const promise = (async () => {
      setLoading(true);
      setError(null);
      try {
        const response = await psychometricApi.getAdaptiveNext(activeSessionId);
        if (response.status === 'item' && response.item) {
          setItem(response.item);
          setQuestionNumber((response.administeredCount ?? 0) + 1);
          const draft = readStoredDraft(activeSessionId);
          const canRestoreDraft = draft?.itemId === response.item.id;
          setAnswer(canRestoreDraft ? draft.value : '');
          setPending(canRestoreDraft && draft.key
            ? { itemId: draft.itemId, value: draft.value, key: draft.key }
            : null);
          if (!canRestoreDraft) localStorage.removeItem(draftStorageKey(activeSessionId));
          if (canRestoreDraft && draft.key) setError('Your saved response is ready to retry.');
          setCompletion(null);
          return;
        }
        if (response.status === 'completed' || response.status === 'invalidated') {
          localStorage.removeItem(sessionStorageKey(examId));
          localStorage.removeItem(draftStorageKey(activeSessionId));
          setItem(null);
          setCompletion(response);
          return;
        }
        throw new Error('The adaptive session has no available question. Contact your teacher for help.');
      } catch (reason) {
        setError(reason instanceof Error ? reason.message : String(reason));
      } finally {
        setLoading(false);
      }
    })();
    const request = { sessionId: activeSessionId, promise };
    nextRequestRef.current = request;
    void promise.then(
      () => { if (nextRequestRef.current === request) nextRequestRef.current = null; },
      () => { if (nextRequestRef.current === request) nextRequestRef.current = null; },
    );
    return promise;
  }, [examId]);

  useEffect(() => {
    if (!sessionId || !item || !answer.trim()) return;
    const draft: StoredDraft = { itemId: item.id, value: answer, key: pending?.key };
    localStorage.setItem(draftStorageKey(sessionId), JSON.stringify(draft));
  }, [answer, item, pending, sessionId]);

  useEffect(() => {
    let active = true;
    const initialize = async () => {
      setLoading(true);
      setError(null);
      try {
        let activeSessionId = localStorage.getItem(sessionStorageKey(examId)) ?? '';
        if (!activeSessionId) {
          if (startRequestRef.current?.examId !== examId) {
            const promise = psychometricApi.startAdaptiveSession(examId).then(started => {
              if (!started.sessionId) throw new Error('The adaptive session could not be initialized.');
              localStorage.setItem(sessionStorageKey(examId), started.sessionId);
              return started.sessionId;
            });
            const request = { examId, promise };
            startRequestRef.current = request;
            void promise.then(
              () => { if (startRequestRef.current === request) startRequestRef.current = null; },
              () => { if (startRequestRef.current === request) startRequestRef.current = null; },
            );
          }
          activeSessionId = await startRequestRef.current.promise;
          if (!activeSessionId) throw new Error('The adaptive session could not be initialized.');
        }
        if (!active) return;
        setSessionId(activeSessionId);
        await loadNext(activeSessionId);
      } catch (reason) {
        if (active) setError(reason instanceof Error ? reason.message : String(reason));
      } finally {
        if (active) setLoading(false);
      }
    };
    void initialize();
    return () => { active = false; };
  }, [examId, loadNext]);

  const submit = async () => {
    if (!sessionId || !item || submitting) return;
    const response = pending ?? {
      itemId: item.id,
      value: answer,
      key: crypto.randomUUID(),
    };
    if (!response.value.trim()) return;
    setPending(response);
    localStorage.setItem(draftStorageKey(sessionId), JSON.stringify(response));
    setSubmitting(true);
    setError(null);
    try {
      await psychometricApi.submitAdaptiveResponse(sessionId, response.itemId, response.value, response.key);
      localStorage.removeItem(draftStorageKey(sessionId));
      setPending(null);
      setAnswer('');
      await loadNext(sessionId);
    } catch (reason) {
      setError(reason instanceof Error ? reason.message : String(reason));
    } finally {
      setSubmitting(false);
    }
  };

  const retry = () => {
    if (pending) void submit();
    else if (sessionId) void loadNext(sessionId);
  };

  if (loading && !item && !completion) {
    return <div role="status" className="mx-auto flex max-w-3xl items-center justify-center gap-3 rounded-2xl border border-gray-200 bg-white p-10 text-sm text-gray-600"><LoaderCircle className="h-5 w-5 animate-spin" />Loading your adaptive examination…</div>;
  }

  if (completion) {
    const result = completion.resultReleased ? completion.result : null;
    return (
      <section className="mx-auto max-w-3xl rounded-2xl border border-emerald-200 bg-white p-6 shadow-sm sm:p-8">
        <div className="flex items-start gap-3"><CheckCircle2 className="mt-0.5 h-6 w-6 text-emerald-700" /><div><h1 className="text-xl font-bold text-gray-900">{completion.status === 'invalidated' ? 'Examination ended' : 'Examination complete'}</h1><p className="mt-1 text-sm text-gray-600">Stopping reason: {completion.stoppingReason?.replaceAll('_', ' ') ?? 'complete'}.</p></div></div>
        {result ? <div className="mt-6 grid gap-3 sm:grid-cols-2"><div className="rounded-xl bg-gray-50 p-4"><div className="text-xs font-semibold uppercase tracking-wide text-gray-500">Raw result</div><div className="mt-1 text-lg font-semibold text-gray-900">{result.correctCount ?? '—'} correct of {result.administeredCount ?? '—'} · {result.rawPercentage === null || result.rawPercentage === undefined ? '—' : `${result.rawPercentage.toFixed(1)}%`}</div></div><div className="rounded-xl bg-gray-50 p-4"><div className="text-xs font-semibold uppercase tracking-wide text-gray-500">Scaled construct score</div><div className="mt-1 text-lg font-semibold text-gray-900">{result.scaledScore?.toFixed(1) ?? '—'} ± {result.scaledStandardError?.toFixed(2) ?? '—'}</div></div><div className="rounded-xl bg-gray-50 p-4"><div className="text-xs font-semibold uppercase tracking-wide text-gray-500">Ability estimate</div><div className="mt-1 text-lg font-semibold text-gray-900">{result.ability?.toFixed(2) ?? '—'} ± {result.abilityStandardError?.toFixed(2) ?? '—'}</div></div><div className="rounded-xl bg-gray-50 p-4"><div className="text-xs font-semibold uppercase tracking-wide text-gray-500">Precision target</div><div className="mt-1 text-lg font-semibold text-gray-900">{result.precisionMet ? 'Met' : 'Not met'}</div></div></div> : <p className="mt-5 rounded-xl bg-gray-50 p-4 text-sm text-gray-600">Your teacher has not released the result yet. The assessment is saved.</p>}
        <p className="mt-5 text-xs text-gray-500">The ability estimate is specific to this assessment construct. It is not an IQ score or an automatic academic grade.</p>
      </section>
    );
  }

  return (
    <section className="mx-auto max-w-3xl space-y-4">
      <header className="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-gray-200 bg-white p-4 sm:p-5">
        <div><h1 className="text-xl font-bold text-gray-900">Adaptive examination</h1><p className="mt-1 text-sm text-gray-500">The next question responds to your answers. The examination length can vary.</p></div>
        <div className="inline-flex items-center gap-2 rounded-full bg-indigo-50 px-3 py-1.5 text-sm font-semibold text-indigo-800"><Clock3 className="h-4 w-4" />Question {questionNumber}</div>
      </header>

      {error && <div role="alert" className="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-amber-200 bg-amber-50 p-3 text-sm text-amber-950"><span className="flex items-start gap-2"><AlertCircle className="mt-0.5 h-4 w-4 shrink-0" />{error}</span><button type="button" className="rounded-lg border border-amber-300 bg-white px-3 py-1.5 text-sm font-semibold" onClick={retry}>{pending ? 'Retry response safely' : 'Reconnect'}</button></div>}

      {item && <article className="rounded-2xl border border-gray-200 bg-white p-5 shadow-sm sm:p-8">
        <p className="text-xs font-semibold uppercase tracking-[0.16em] text-indigo-700">Question {questionNumber}</p>
        <h2 className="mt-3 text-lg font-semibold leading-relaxed text-gray-900">{item.text}</h2>
        {item.topic && <p className="mt-2 text-xs text-gray-500">Topic: {item.topic}</p>}
        <div className="mt-6">
          {item.type === 'mcq' && Array.isArray(item.options) ? <fieldset disabled={!!pending || submitting} className="space-y-2"><legend className="mb-2 text-sm font-medium text-gray-700">Choose one response</legend>{item.options.map((option, index) => <label key={`${index}-${option}`} className={`flex cursor-pointer items-start gap-3 rounded-xl border p-3 text-sm transition ${answer === option ? 'border-indigo-400 bg-indigo-50' : 'border-gray-200 hover:bg-gray-50'} ${pending ? 'opacity-70' : ''}`}><input type="radio" name="adaptive-response" value={option} checked={answer === option} onChange={() => setAnswer(option)} className="mt-0.5 accent-indigo-700" />{option}</label>)}</fieldset> : <label className="block text-sm font-medium text-gray-700">Your response<textarea aria-label="Your response" disabled={!!pending || submitting} value={answer} onChange={event => setAnswer(event.target.value)} rows={item.type === 'essay' ? 8 : 4} className="mt-2 w-full rounded-xl border border-gray-300 p-3 text-sm leading-relaxed text-gray-900 focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-100 disabled:bg-gray-50" /></label>}
        </div>
        <div className="mt-6 flex flex-wrap items-center justify-between gap-3 border-t border-gray-100 pt-4"><p className="text-xs text-gray-500">Responses are saved before another question is selected.</p><button type="button" disabled={(!answer.trim() && !pending) || submitting || loading} onClick={() => void submit()} className="inline-flex items-center gap-2 rounded-xl bg-indigo-700 px-5 py-2.5 text-sm font-semibold text-white hover:bg-indigo-800 disabled:cursor-not-allowed disabled:opacity-50"><Send className="h-4 w-4" />{submitting ? 'Saving response…' : pending ? 'Retry response' : 'Submit response'}</button></div>
      </article>}
      {loading && item && <p role="status" className="text-center text-xs text-gray-500">Saving and selecting the next question…</p>}
    </section>
  );
}
