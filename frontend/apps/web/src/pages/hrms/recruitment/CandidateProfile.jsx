import React, { useCallback, useEffect, useState } from 'react';
import { Alert, Badge, Button, Card, EmptyState, LoadingState, PageHeader } from '../../../components/ui/index.jsx';
import { HRMS_API } from '../ResourceManager.jsx';
import { saveFile } from '../employees/shared.jsx';
import { convertFields, interviewActions, interviewFields, offerActions, offerFields } from './actions.jsx';
import { StatusPill, label, money, post, useDialogs, when } from './shared.jsx';

const SUB = 'mt-0.5 block text-xs text-slate-500';

function Detail({ title, value }) {
    return <div><dt className="text-xs font-medium uppercase tracking-wide text-slate-400">{title}</dt><dd className="mt-1 text-sm text-slate-800">{value || '—'}</dd></div>;
}

/** Candidate profile: pipeline actions, interviews, offers, history and conversion to an employee. */
export default function CandidateProfile({ api, permissions, candidateId, onBack }) {
    const [candidate, setCandidate] = useState(null);
    const [history, setHistory] = useState([]);
    const [error, setError] = useState('');
    const dlg = useDialogs();
    const can = (resource) => (action) => permissions.includes(`hrms.${resource}.${action}`);
    const base = `candidates/${candidateId}`;

    const load = useCallback(async () => {
        try {
            const [detail, log] = await Promise.all([api.request(`${HRMS_API}/${base}`), api.request(`${HRMS_API}/${base}/history`)]);
            setCandidate(detail.data);
            setHistory(log.data ?? []);
            setError('');
        } catch (exception) {
            setError(exception.message);
        }
    }, [api, base]);

    useEffect(() => { load(); }, [load, dlg.refreshKey]);

    if (!candidate) return <section className="space-y-5"><Button variant="secondary" onClick={onBack}>← Back</Button>{error ? <Alert>{error}</Alert> : <LoadingState label="Loading candidate…" />}</section>;

    const status = candidate.status;
    const cand = can('candidates');
    const move = (to, text, noteRequired) => ({ label: text, tone: to === 'rejected' ? 'danger' : undefined, run: () => dlg.showNote({ title: `${text} · ${candidate.full_name}`, noteRequired, danger: to === 'rejected', confirmLabel: text, message: `Candidate moved to ${label(to).toLowerCase()}.`, run: (note) => post(api, `${base}/status`, { status: to, note }) }) });
    const actions = [
        cand('update') && status === 'applied' && move('shortlisted', 'Shortlist'),
        can('interviews')('create') && ['shortlisted', 'interview_scheduled', 'interviewed'].includes(status) && { label: 'Schedule interview', run: () => dlg.showForm({ title: 'Schedule interview', fields: interviewFields, message: 'Interview scheduled.', submit: (payload) => post(api, `${base}/interviews`, payload) }) },
        cand('update') && status === 'interviewed' && move('selected', 'Mark selected'),
        can('offers')('create') && status === 'selected' && { label: 'Create offer', run: () => dlg.showForm({ title: 'Create offer', fields: offerFields(candidate.company_id), initial: { employment_type: candidate.requisition?.employment_type }, message: 'Offer created as draft.', submit: (payload) => post(api, `${base}/offers`, payload) }) },
        cand('convert') && ['selected', 'offered'].includes(status) && { label: 'Convert to employee', run: () => dlg.showForm({ title: 'Convert to employee', fields: convertFields, saveLabel: 'Convert', message: 'Candidate converted. Onboarding has started.', submit: (payload) => post(api, `${base}/convert`, payload) }) },
        cand('update') && !['hired', 'rejected'].includes(status) && move('rejected', 'Reject', true),
    ].filter(Boolean);

    return <section className="space-y-5">
        <PageHeader breadcrumb="HRMS / Recruitment / Candidates" title={candidate.full_name} description={`${candidate.candidate_code} · ${candidate.requisition?.title ?? ''}`}
            actions={<><Button variant="secondary" onClick={onBack}>← Back</Button>{actions.map((action) => <Button key={action.label} variant={action.tone === 'danger' ? 'danger' : 'primary'} onClick={action.run}>{action.label}</Button>)}</>} />
        {dlg.notice && <Alert tone="success">{dlg.notice}</Alert>}{(dlg.error || error) && <Alert>{dlg.error || error}</Alert>}
        {candidate.employee && <Alert tone="success">Converted to employee {candidate.employee.employee_code} · {candidate.employee.full_name}</Alert>}
        <Card className="p-6"><div className="mb-4 flex items-center gap-3"><StatusPill status={status} />{candidate.rejection_reason && <span className="text-sm text-rose-700">{candidate.rejection_reason}</span>}</div>
            <dl className="grid gap-5 sm:grid-cols-2 lg:grid-cols-4">
                <Detail title="Email" value={candidate.email} /><Detail title="Mobile" value={candidate.mobile} />
                <Detail title="Source" value={candidate.source} /><Detail title="Experience" value={candidate.total_experience_years != null && `${candidate.total_experience_years} years`} />
                <Detail title="Current company" value={candidate.current_company} /><Detail title="Current designation" value={candidate.current_designation} />
                <Detail title="Department" value={candidate.requisition?.department} />
                <Detail title="Resume" value={candidate.has_resume ? <button type="button" className="font-semibold text-indigo-700 hover:underline" onClick={() => saveFile(api, `${HRMS_API}/${base}/resume`, candidate.resume_name ?? 'resume').catch((exception) => dlg.setError(exception.message))}>{candidate.resume_name ?? 'Download'}</button> : 'Not uploaded'} />
            </dl>{candidate.notes && <p className="mt-5 border-t border-slate-100 pt-4 text-sm text-slate-600">{candidate.notes}</p>}</Card>

        <Card className="p-6"><h2 className="text-base font-semibold text-slate-900">Interviews</h2>
            {candidate.interviews?.length ? <div className="mt-4 divide-y divide-slate-100">{candidate.interviews.map((row) => <div key={row.id} className="flex flex-wrap items-center justify-between gap-3 py-3">
                <div><span className="font-semibold text-slate-900">Round {row.round}{row.round_name && row.round_name !== String(row.round) ? ` · ${row.round_name}` : ''}</span><span className={SUB}>{when(row.scheduled_at)} · {label(row.mode)} · {row.interviewer?.full_name ?? 'No interviewer'}</span>
                    {row.feedback && <span className="mt-1 block text-sm text-slate-600">{row.rating}/5 · {label(row.recommendation)} — {row.feedback}</span>}</div>
                <div className="flex items-center gap-2"><StatusPill status={row.status} />{interviewActions(row, { api, can: can('interviews'), dlg }).map((action) => <Button key={action.label} size="small" variant={action.tone === 'danger' ? 'danger' : 'secondary'} onClick={action.run}>{action.label}</Button>)}</div></div>)}</div>
                : <EmptyState title="No interviews yet" description="Schedule an interview once the candidate is shortlisted." />}</Card>

        <Card className="p-6"><h2 className="text-base font-semibold text-slate-900">Offers</h2>
            {candidate.offers?.length ? <div className="mt-4 divide-y divide-slate-100">{candidate.offers.map((row) => <div key={row.id} className="flex flex-wrap items-center justify-between gap-3 py-3">
                <div><span className="font-semibold text-slate-900">{money(row.offered_ctc)}</span><span className={SUB}>Joining {row.joining_date} · valid until {row.expires_on ?? '—'}</span></div>
                <div className="flex items-center gap-2"><StatusPill status={row.status} />{offerActions(row, { api, can: can('offers'), dlg, companyId: candidate.company_id }).map((action) => <Button key={action.label} size="small" variant={action.tone === 'danger' ? 'danger' : 'secondary'} onClick={action.run}>{action.label}</Button>)}</div></div>)}</div>
                : <EmptyState title="No offers yet" description="Offers can be created for selected candidates." />}</Card>

        <Card className="p-6"><h2 className="text-base font-semibold text-slate-900">History</h2>
            <ol className="mt-4 space-y-3 border-l border-slate-200 pl-5">{history.map((row) => <li key={row.id} className="relative"><span className="absolute -left-[26px] top-1.5 size-2.5 rounded-full bg-indigo-500" />
                <div className="text-sm text-slate-800">{row.from_status ? <>{label(row.from_status)} → <Badge tone="brand">{label(row.to_status)}</Badge></> : <Badge tone="brand">{label(row.to_status)}</Badge>}</div>
                <div className="text-xs text-slate-500">{when(row.created_at)}{row.note ? ` · ${row.note}` : ''}</div></li>)}</ol></Card>
        {dlg.render(api)}
    </section>;
}
