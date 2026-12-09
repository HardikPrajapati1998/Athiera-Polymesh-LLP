import { saveFile } from './employees/shared.jsx';
import React, { useState } from 'react';
import { Alert, Button, Icon, PageHeader, Tabs } from '../../components/ui/index.jsx';
import CandidateProfile from './recruitment/CandidateProfile.jsx';
import { candidateFields, interviewActions, offerActions, postingFields, requisitionActions, requisitionFields } from './recruitment/actions.jsx';
import { ListPanel, StatusPill, label, money, post, send, useDialogs, when } from './recruitment/shared.jsx';

const STRONG = 'font-semibold text-slate-900';
const SUB = 'mt-0.5 block text-xs text-slate-500';
const REQUISITION_STATUSES = ['draft', 'pending_approval', 'approved', 'rejected', 'closed'];
const CANDIDATE_STATUSES = ['applied', 'shortlisted', 'interview_scheduled', 'interviewed', 'selected', 'offered', 'hired', 'rejected'];

/** Recruitment: requisitions, postings, candidates, interviews and offers. */
export default function RecruitmentPage({ api, permissions }) {
    const [tab, setTab] = useState('Requisitions');
    const [candidateId, setCandidateId] = useState(null);
    const dlg = useDialogs();
    const has = (code) => permissions.includes(code);
    const tabs = [
        has('hrms.job-requisitions.view') && 'Requisitions', has('hrms.job-requisitions.view') && 'Postings', has('hrms.candidates.view') && 'Candidates',
        has('hrms.interviews.view') && 'Interviews', has('hrms.offers.view') && 'Offers',
    ].filter(Boolean);

    if (candidateId) return <CandidateProfile api={api} permissions={permissions} candidateId={candidateId} onBack={() => setCandidateId(null)} />;

    const canOf = (resource) => (action) => has(`hrms.${resource}.${action}`);
    const create = (title, fields, message, submit, initial) => () => dlg.showForm({ title, fields, message, initial, submit });
    const req = canOf('job-requisitions');
    const active = tabs.includes(tab) ? tab : tabs[0];

    const panels = {
        Requisitions: <ListPanel api={api} endpoint="recruitment/requisitions" refreshKey={dlg.refreshKey} statuses={REQUISITION_STATUSES} searchLabel="Search requisitions…" emptyTitle="No requisitions" emptyDescription="Raise a requisition to open vacancies for a department."
            toolbar={req('create') && <Button onClick={create('Add requisition', requisitionFields, 'Requisition created as draft.', (payload) => post(api, 'recruitment/requisitions', payload))}><Icon name="plus" size={16} />Add requisition</Button>}
            columns={[
                { label: 'Requisition', className: '', render: (row) => <><span className={STRONG}>{row.title}</span><span className={SUB}>{row.requisition_code} · {row.company?.name}</span></> },
                { label: 'Department', render: (row) => <>{row.department?.name}<span className={SUB}>{row.designation?.name}</span></> },
                { label: 'Vacancies', render: (row) => `${row.filled ?? 0} / ${row.vacancies} filled` },
                { label: 'Applicants', render: (row) => row.candidates_count ?? 0 },
                { label: 'Closing', render: (row) => row.closing_date ?? '—' },
                { label: 'Status', render: (row) => <><StatusPill status={row.status} />{row.decision_note && <span className={SUB}>{row.decision_note}</span>}</> },
            ]}
            rowActions={(row) => requisitionActions(row, { api, can: req, dlg, edit: (item) => dlg.showForm({ title: `Edit ${item.requisition_code}`, fields: requisitionFields, initial: item, message: 'Requisition updated.', submit: (payload) => send(api, `recruitment/requisitions/${item.id}`, 'PUT', payload) }) })} />,
        Postings: <ListPanel api={api} endpoint="recruitment/postings" refreshKey={dlg.refreshKey} statuses={['draft', 'published', 'closed']} searchLabel="Search postings…" emptyTitle="No job postings" emptyDescription="Publish approved requisitions to start receiving applications."
            toolbar={req('create') && <Button onClick={create('Add job posting', postingFields, 'Posting created.', (payload) => post(api, 'recruitment/postings', payload))}><Icon name="plus" size={16} />Add posting</Button>}
            columns={[
                { label: 'Posting', className: '', render: (row) => <><span className={STRONG}>{row.title}</span><span className={SUB}>{row.requisition?.requisition_code}</span></> },
                { label: 'Channel', render: (row) => row.channel },
                { label: 'Location', render: (row) => row.location ?? '—' },
                { label: 'Posted', render: (row) => when(row.posted_at) },
                { label: 'Status', render: (row) => <StatusPill status={row.status} /> },
            ]}
            rowActions={(row) => [
                req('update') && row.status === 'draft' && { label: 'Publish', run: () => dlg.showConfirm({ title: 'Publish posting', description: `Publish "${row.title}"?`, confirmLabel: 'Publish', message: 'Posting published.', run: () => post(api, `recruitment/postings/${row.id}/publish`) }) },
                req('update') && row.status === 'published' && { label: 'Close', run: () => dlg.showConfirm({ title: 'Close posting', description: `Close "${row.title}"?`, confirmLabel: 'Close', message: 'Posting closed.', run: () => post(api, `recruitment/postings/${row.id}/close`) }) },
                req('update') && row.status !== 'closed' && { icon: 'edit', label: `Edit ${row.title}`, run: () => dlg.showForm({ title: 'Edit posting', fields: postingFields, initial: row, message: 'Posting updated.', submit: (payload) => send(api, `recruitment/postings/${row.id}`, 'PUT', payload) }) },
                req('delete') && row.status !== 'published' && { icon: 'trash', tone: 'danger', label: `Delete ${row.title}`, run: () => dlg.showConfirm({ title: 'Delete posting', description: `Delete "${row.title}"?`, danger: true, confirmLabel: 'Delete', message: 'Posting deleted.', run: () => send(api, `recruitment/postings/${row.id}`, 'DELETE') }) },
            ].filter(Boolean)} />,
        Candidates: <ListPanel api={api} endpoint="candidates" refreshKey={dlg.refreshKey} statuses={CANDIDATE_STATUSES} searchLabel="Search name, email, mobile or code…" emptyTitle="No candidates" emptyDescription="Register candidates against an approved requisition."
            toolbar={<>{has('hrms.candidates.export') && <Button variant="secondary" onClick={() => saveFile(api, '/api/v1/hrms/candidates/export', 'candidates.csv').catch((exception) => dlg.setError(exception.message))}>Export CSV</Button>}{has('hrms.candidates.create') && <Button onClick={() => dlg.showForm({ title: 'Add candidate', fields: candidateFields, saveLabel: 'Save candidate', message: 'Candidate registered.', submit: async (payload, form) => {
                const created = await post(api, 'candidates', payload);
                if (form.resume) { const body = new FormData(); body.append('file', form.resume); await api.request(`/api/v1/hrms/candidates/${created.data.id}/resume`, { method: 'POST', body }); }
                return created;
            } })}><Icon name="plus" size={16} />Add candidate</Button>}</>}
            columns={[
                { label: 'Candidate', className: '', render: (row) => <button type="button" className="text-left" onClick={() => setCandidateId(row.id)}><span className={`${STRONG} hover:underline`}>{row.full_name}</span><span className={SUB}>{row.candidate_code} · {row.email}</span></button> },
                { label: 'Requisition', render: (row) => <>{row.requisition?.title}<span className={SUB}>{row.requisition?.requisition_code}</span></> },
                { label: 'Experience', render: (row) => (row.total_experience_years != null ? `${row.total_experience_years} yrs` : '—') },
                { label: 'Source', render: (row) => row.source ?? '—' },
                { label: 'Status', render: (row) => <StatusPill status={row.status} /> },
            ]}
            rowActions={(row) => [{ label: 'View', run: () => setCandidateId(row.id) }]} />,
        Interviews: <ListPanel api={api} endpoint="recruitment/interviews" refreshKey={dlg.refreshKey} statuses={['scheduled', 'completed', 'cancelled', 'no_show']} searchable={false} emptyTitle="No interviews" emptyDescription="Schedule interviews from a candidate's profile."
            columns={[
                { label: 'Candidate', className: '', render: (row) => <><span className={STRONG}>{row.candidate?.full_name}</span><span className={SUB}>{row.candidate?.candidate_code}</span></> },
                { label: 'Round', render: (row) => `${row.round}. ${row.round_name}` },
                { label: 'When', render: (row) => <>{when(row.scheduled_at)}<span className={SUB}>{row.duration_minutes} min · {label(row.mode)}</span></> },
                { label: 'Interviewer', render: (row) => row.interviewer?.full_name ?? '—' },
                { label: 'Result', render: (row) => (row.rating ? `${row.rating}/5 · ${label(row.recommendation)}` : '—') },
                { label: 'Status', render: (row) => <StatusPill status={row.status} /> },
            ]}
            rowActions={(row) => interviewActions(row, { api, can: canOf('interviews'), dlg })} />,
        Offers: <ListPanel api={api} endpoint="recruitment/offers" refreshKey={dlg.refreshKey} statuses={['draft', 'pending_approval', 'approved', 'sent', 'accepted', 'declined', 'withdrawn']} searchable={false} emptyTitle="No offers" emptyDescription="Create offers from the profile of a selected candidate."
            columns={[
                { label: 'Candidate', className: '', render: (row) => <><span className={STRONG}>{row.candidate?.full_name}</span><span className={SUB}>{row.candidate?.candidate_code}</span></> },
                { label: 'Position', render: (row) => <>{row.designation?.name}<span className={SUB}>{row.department?.name}</span></> },
                { label: 'Joining', render: (row) => row.joining_date },
                { label: 'CTC', render: (row) => money(row.offered_ctc) },
                { label: 'Status', render: (row) => <StatusPill status={row.status} /> },
            ]}
            rowActions={(row) => offerActions(row, { api, can: canOf('offers'), dlg })} />,
    };

    return <section className="space-y-5">
        <PageHeader breadcrumb={`HRMS / Recruitment / ${active ?? ''}`} title="Recruitment" description="Requisitions, job postings, candidates, interviews and offers." />
        {dlg.notice && <Alert tone="success">{dlg.notice}</Alert>}{dlg.error && <Alert>{dlg.error}</Alert>}
        <Tabs tabs={tabs} active={active} onChange={setTab} label="Recruitment sections" />
        {panels[active]}
        {dlg.render(api)}
    </section>;
}
