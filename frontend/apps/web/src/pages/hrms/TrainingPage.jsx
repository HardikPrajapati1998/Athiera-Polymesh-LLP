import React, { useCallback, useEffect, useState } from 'react';
import { Alert, Button, FormModal, Icon, PageHeader, SelectField, Tabs, TextField } from '../../components/ui/index.jsx';
import ResourceManager, { HRMS_API } from './ResourceManager.jsx';
import { saveFile } from './employees/shared.jsx';
import { employeeLookup } from './recruitment/actions.jsx';
import { ListPanel, StatusPill, label, post, send, useDialogs } from './recruitment/shared.jsx';

const STRONG = 'font-semibold text-slate-900';
const SUB = 'mt-0.5 block text-xs text-slate-500';
const company = { endpoint: 'companies', label: (row) => `${row.name} (${row.code})` };
const MODES = [{ value: 'classroom', label: 'Classroom' }, { value: 'online', label: 'Online' }, { value: 'hybrid', label: 'Hybrid' }];
const PROGRAM_STATUSES = ['draft', 'published', 'completed', 'cancelled'];
const nameCell = (row) => <><span className={STRONG}>{row.employee?.full_name}</span><span className={SUB}>{row.employee?.employee_code}{row.employee?.department ? ` · ${row.employee.department}` : ''}</span></>;
const dates = (row) => (row.start_date === row.end_date ? row.start_date : `${row.start_date} → ${row.end_date}`);
const today = () => new Date().toISOString().slice(0, 10);

const categoryConfig = {
    title: 'Categories', singular: 'Training category', endpoint: 'training-categories', permission: 'training-categories', emptyDescription: 'Group programs, e.g. Safety, Compliance or Soft skills.',
    filters: [{ name: 'company_id', label: 'Company', lookup: company }],
    columns: [
        { label: 'Category', className: '', render: (row) => <><span className={STRONG}>{row.name}</span><span className={SUB}>{row.code} · {row.company?.name}</span></> },
        { label: 'Description', render: (row) => row.description ?? '—' },
    ],
    fields: [
        { name: 'company_id', label: 'Company', type: 'select', required: true, lookup: company, placeholder: 'Select a company' },
        { name: 'name', label: 'Name', required: true, maxLength: 120 },
        { name: 'code', label: 'Code', required: true, maxLength: 30, upper: true },
        { name: 'description', label: 'Description', maxLength: 500, wide: true },
        { name: 'is_active', label: 'Active', type: 'checkbox' },
    ],
};

const trainerConfig = {
    title: 'Trainers', singular: 'Trainer', endpoint: 'trainers', permission: 'trainers', emptyDescription: 'Add internal employees or external experts who deliver training.',
    filters: [{ name: 'company_id', label: 'Company', lookup: company }],
    columns: [
        { label: 'Trainer', className: '', render: (row) => <><span className={STRONG}>{row.name}</span><span className={SUB}>{row.is_external ? 'External' : 'Internal'} · {row.company?.name}</span></> },
        { label: 'Expertise', render: (row) => row.expertise ?? '—' },
        { label: 'Contact', render: (row) => [row.email, row.phone].filter(Boolean).join(' · ') || '—' },
    ],
    fields: [
        { name: 'company_id', label: 'Company', type: 'select', required: true, lookup: company, placeholder: 'Select a company' },
        { name: 'employee_id', label: 'Internal trainer (employee)', type: 'select', lookup: employeeLookup },
        { name: 'name', label: 'Name (external trainers)', maxLength: 150 },
        { name: 'email', label: 'Email', type: 'email', maxLength: 150 },
        { name: 'phone', label: 'Phone', maxLength: 30 },
        { name: 'expertise', label: 'Expertise', maxLength: 255, wide: true },
        { name: 'is_active', label: 'Active', type: 'checkbox' },
    ],
};

const programFields = [
    { name: 'company_id', label: 'Company', type: 'select', required: true, lookup: company, placeholder: 'Select a company' },
    { name: 'category_id', label: 'Category', type: 'select', required: true, lookup: { endpoint: 'training-categories', label: (row) => row.name, params: (form) => ({ company_id: form.company_id }) } },
    { name: 'title', label: 'Program title', required: true, maxLength: 200, wide: true },
    { name: 'trainer_id', label: 'Trainer', type: 'select', lookup: { endpoint: 'trainers', label: (row) => `${row.name}${row.is_external ? ' (external)' : ''}`, params: (form) => ({ company_id: form.company_id }) } },
    { name: 'mode', label: 'Mode', type: 'select', numeric: false, choices: MODES },
    { name: 'start_date', label: 'Start date', type: 'date', required: true },
    { name: 'end_date', label: 'End date', type: 'date', required: true },
    { name: 'location', label: 'Location / link', maxLength: 200 },
    { name: 'capacity', label: 'Seats (blank = unlimited)', type: 'number', min: 1 },
    { name: 'description', label: 'Description', type: 'textarea', maxLength: 2000, wide: true },
    { name: 'is_mandatory', label: 'Mandatory', type: 'checkbox' },
    { name: 'issues_certificate', label: 'Issue certificate on completion', type: 'checkbox' },
];

/** Attendance by session day and the outcome of each enrolled employee. */
function ManageDialog({ api, program, onClose, onChanged }) {
    const [date, setDate] = useState(program.start_date > today() ? program.start_date : (program.end_date < today() ? program.end_date : today()));
    const [sheet, setSheet] = useState([]);
    const [marks, setMarks] = useState({});
    const [enrollments, setEnrollments] = useState([]);
    const [feedback, setFeedback] = useState(null);
    const [outcomeFor, setOutcomeFor] = useState(null);
    const [outcome, setOutcome] = useState({ outcome: 'completed', score: '', remarks: '' });
    const [error, setError] = useState('');
    const [notice, setNotice] = useState('');

    const load = useCallback(async () => {
        try {
            const [sheetResponse, list, summary] = await Promise.all([
                api.request(`${HRMS_API}/training-programs/${program.id}/attendance?date=${date}`),
                api.request(`${HRMS_API}/training-enrollments?program_id=${program.id}&per_page=100`),
                api.request(`${HRMS_API}/training-programs/${program.id}/feedback`),
            ]);
            setSheet(sheetResponse.data);
            setMarks(Object.fromEntries(sheetResponse.data.map((row) => [row.enrollment_id, row.present ?? true])));
            setEnrollments(list.data);
            setFeedback(summary.data);
            setError('');
        } catch (exception) { setError(exception.message); }
    }, [api, program.id, date]);
    useEffect(() => { load(); }, [load]);

    const run = async (task, message) => {
        setError('');
        try { await task(); setNotice(message); onChanged(); await load(); } catch (exception) { setError(exception.errors ? Object.values(exception.errors).flat().join(' ') : exception.message); }
    };
    const active = sheet.filter((row) => row.status === 'enrolled');

    return <FormModal label={`Manage ${program.title}`} onClose={onClose}><div className="space-y-5">
        <div><h2 className="text-lg font-semibold text-slate-900">{program.title}</h2><p className="text-sm text-slate-500">{dates(program)} · {program.enrolled_count ?? 0} enrolled</p></div>
        {error && <Alert>{error}</Alert>}{notice && <Alert tone="success">{notice}</Alert>}
        <section className="space-y-3"><h3 className="text-sm font-semibold text-slate-800">Attendance</h3>
            <div className="flex flex-wrap items-end gap-3"><TextField label="Session day" type="date" min={program.start_date} max={program.end_date < today() ? program.end_date : today()} value={date} onChange={(event) => setDate(event.target.value)} />
                <Button disabled={!active.length || program.status !== 'published'} onClick={() => run(() => send(api, `training-programs/${program.id}/attendance`, 'PUT', { date, records: active.map((row) => ({ enrollment_id: row.enrollment_id, present: Boolean(marks[row.enrollment_id]) })) }), 'Attendance saved.')}>Save attendance</Button></div>
            {active.length ? <ul className="divide-y divide-slate-100 rounded-xl border border-slate-100">{active.map((row) => <li key={row.enrollment_id} className="flex items-center justify-between gap-3 px-3 py-2 text-sm">
                <span>{row.employee.full_name} <span className="text-xs text-slate-500">{row.employee.employee_code}</span></span>
                <label className="flex items-center gap-2"><input type="checkbox" checked={Boolean(marks[row.enrollment_id])} onChange={(event) => setMarks((current) => ({ ...current, [row.enrollment_id]: event.target.checked }))} />Present</label></li>)}</ul>
                : <p className="text-sm text-slate-500">No active enrollments to mark.</p>}</section>
        <section className="space-y-3"><h3 className="text-sm font-semibold text-slate-800">Outcomes</h3>
            <ul className="divide-y divide-slate-100 rounded-xl border border-slate-100">{enrollments.map((row) => <li key={row.id} className="flex flex-wrap items-center justify-between gap-3 px-3 py-2 text-sm">
                <span>{row.employee.full_name} <span className="text-xs text-slate-500">· {row.attended_days} day(s) attended{row.score !== null ? ` · score ${row.score}` : ''}{row.certificate ? ` · ${row.certificate.number}` : ''}</span></span>
                <span className="flex items-center gap-2"><StatusPill status={row.status} />{row.status === 'enrolled' && <Button size="small" variant="secondary" onClick={() => { setOutcomeFor(row); setOutcome({ outcome: 'completed', score: '', remarks: '' }); }}>Record outcome</Button>}</span></li>)}
                {!enrollments.length && <li className="px-3 py-2 text-sm text-slate-500">Nobody is enrolled yet.</li>}</ul>
            {outcomeFor && <div className="grid gap-3 rounded-xl bg-slate-50 p-3 sm:grid-cols-3">
                <SelectField label={`Outcome · ${outcomeFor.employee.full_name}`} value={outcome.outcome} onChange={(event) => setOutcome({ ...outcome, outcome: event.target.value })}><option value="completed">Completed</option><option value="failed">Not completed</option></SelectField>
                <TextField label="Score (0–100)" type="number" min="0" max="100" value={outcome.score} onChange={(event) => setOutcome({ ...outcome, score: event.target.value })} />
                <TextField label="Remarks" maxLength={500} value={outcome.remarks} onChange={(event) => setOutcome({ ...outcome, remarks: event.target.value })} />
                <div className="flex gap-2 sm:col-span-3"><Button onClick={() => run(async () => { await post(api, `training-enrollments/${outcomeFor.id}/complete`, { outcome: outcome.outcome, score: outcome.score === '' ? null : Number(outcome.score), remarks: outcome.remarks || null }); setOutcomeFor(null); }, 'Outcome recorded.')}>Save outcome</Button><Button variant="secondary" onClick={() => setOutcomeFor(null)}>Cancel</Button></div></div>}</section>
        {feedback && <section className="space-y-1"><h3 className="text-sm font-semibold text-slate-800">Participant feedback</h3>
            <p className="text-sm text-slate-600">{feedback.count ? `${feedback.count} response(s), average ${feedback.average} / 5` : 'No feedback yet.'}</p>
            {feedback.comments.filter((row) => row.comments).map((row, index) => <p key={index} className="text-sm text-slate-500">“{row.comments}” <span className="text-xs">({row.rating}/5)</span></p>)}</section>}
        <div className="flex justify-end"><Button variant="secondary" onClick={onClose}>Close</Button></div>
    </div></FormModal>;
}

function Programs({ api, permissions, dlg }) {
    const has = (code) => permissions.includes(`hrms.${code}`);
    const [managing, setManaging] = useState(null);
    const edit = (row) => dlg.showForm({ title: `Edit program · ${row.title}`, fields: programFields, initial: { ...row, trainer_id: row.trainer_id ?? '', capacity: row.capacity ?? '' }, saveLabel: 'Save changes', message: 'Program updated.', submit: (payload) => send(api, `training-programs/${row.id}`, 'PUT', payload) });
    return <>
        <ListPanel api={api} endpoint="training-programs" refreshKey={dlg.refreshKey} statuses={PROGRAM_STATUSES} searchLabel="Search programs" emptyTitle="No training programs" emptyDescription="Programs appear here once HR creates and publishes them."
            toolbar={has('training-programs.create') && <Button onClick={() => dlg.showForm({ title: 'New training program', fields: programFields, initial: { mode: 'classroom', issues_certificate: true }, saveLabel: 'Create program', message: 'Program created as a draft.', submit: (payload) => post(api, 'training-programs', payload) })}><Icon name="plus" size={16} />New program</Button>}
            columns={[
                { label: 'Program', className: '', render: (row) => <><span className={STRONG}>{row.title}</span><span className={SUB}>{row.category?.name}{row.trainer ? ` · ${row.trainer.name}` : ''}{row.is_mandatory ? ' · Mandatory' : ''}</span></> },
                { label: 'When', render: (row) => <>{dates(row)}<span className={SUB}>{label(row.mode)}{row.location ? ` · ${row.location}` : ''}</span></> },
                { label: 'Seats', render: (row) => (row.capacity ? `${row.enrolled_count ?? 0} / ${row.capacity}` : `${row.enrolled_count ?? 0}`) },
                { label: 'Status', render: (row) => <StatusPill status={row.status} /> },
            ]}
            rowActions={(row) => [
                row.status === 'published' && has('training.create') && { label: 'Enroll me', run: () => dlg.showConfirm({ title: 'Enroll', description: `Join ${row.title} (${dates(row)})?`, confirmLabel: 'Enroll', message: 'You are enrolled.', run: () => post(api, 'training-enrollments', { program_id: row.id }) }) },
                row.status === 'published' && has('training.update') && { label: 'Nominate', run: () => dlg.showForm({ title: `Nominate for ${row.title}`, fields: [{ name: 'employee_id', label: 'Employee', type: 'select', required: true, lookup: employeeLookup }], saveLabel: 'Nominate', message: 'Employee enrolled.', submit: (payload) => post(api, 'training-enrollments', { program_id: row.id, employee_ids: [payload.employee_id] }) }) },
                ['published', 'completed'].includes(row.status) && has('training.update') && { label: 'Manage', run: () => setManaging(row) },
                row.status === 'draft' && has('training-programs.publish') && { label: 'Publish', run: () => dlg.showConfirm({ title: 'Publish program', description: `Open ${row.title} for enrollment?`, confirmLabel: 'Publish', message: 'Program published.', run: () => post(api, `training-programs/${row.id}/publish`, {}) }) },
                row.status === 'published' && has('training-programs.close') && { label: 'Complete', run: () => dlg.showConfirm({ title: 'Complete program', description: 'Every enrolled employee needs a recorded outcome first.', confirmLabel: 'Complete', message: 'Program completed.', run: () => post(api, `training-programs/${row.id}/complete`, {}) }) },
                ['draft', 'published'].includes(row.status) && has('training-programs.close') && { label: 'Cancel', tone: 'danger', run: () => dlg.showConfirm({ title: 'Cancel program', description: `Cancel ${row.title}? All enrollments are cancelled.`, danger: true, confirmLabel: 'Cancel program', message: 'Program cancelled.', run: () => post(api, `training-programs/${row.id}/cancel`, {}) }) },
                ['draft', 'published'].includes(row.status) && has('training-programs.update') && { icon: 'edit', label: 'Edit program', run: () => edit(row) },
                row.status === 'draft' && has('training-programs.delete') && { icon: 'trash', tone: 'danger', label: 'Delete program', run: () => dlg.showConfirm({ title: 'Delete program', description: `Delete ${row.title}?`, danger: true, confirmLabel: 'Delete', message: 'Program deleted.', run: () => send(api, `training-programs/${row.id}`, 'DELETE') }) },
            ].filter(Boolean)} />
        {managing && <ManageDialog api={api} program={managing} onClose={() => setManaging(null)} onChanged={() => dlg.done('')} />}
    </>;
}

/** Month view of programs grouped by day. */
function Calendar({ api }) {
    const [month, setMonth] = useState(() => new Date().toISOString().slice(0, 7));
    const [rows, setRows] = useState([]);
    const [error, setError] = useState('');
    useEffect(() => {
        const [year, mon] = month.split('-').map(Number);
        const last = new Date(year, mon, 0).getDate();
        api.request(`${HRMS_API}/training-programs/calendar?from=${month}-01&to=${month}-${String(last).padStart(2, '0')}`).then((response) => { setRows(response.data); setError(''); }).catch((exception) => setError(exception.message));
    }, [api, month]);
    return <div className="space-y-4">
        <div className="flex items-end gap-3"><TextField label="Month" type="month" value={month} onChange={(event) => setMonth(event.target.value)} /></div>
        {error && <Alert>{error}</Alert>}
        {rows.length ? <ul className="space-y-3">{rows.map((row) => <li key={row.id} className="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-slate-100 bg-white p-4">
            <div><p className={STRONG}>{row.title}</p><p className="text-sm text-slate-500">{dates(row)} · {label(row.mode)}{row.location ? ` · ${row.location}` : ''}{row.trainer ? ` · ${row.trainer.name}` : ''}</p></div>
            <div className="flex items-center gap-2 text-sm text-slate-500">{row.capacity ? `${row.seats_left} seat(s) left` : `${row.enrolled_count ?? 0} enrolled`}<StatusPill status={row.status} /></div></li>)}</ul>
            : <p className="rounded-2xl border border-dashed border-slate-200 p-8 text-center text-sm text-slate-500">No training scheduled this month.</p>}
    </div>;
}

function Enrollments({ api, permissions, dlg, mine }) {
    const has = (code) => permissions.includes(`hrms.${code}`);
    const download = (row) => saveFile(api, `${HRMS_API}/training-enrollments/${row.id}/certificate`, `certificate-${row.id}.pdf`).catch((exception) => dlg.setError(exception.message));
    return <ListPanel api={api} endpoint="training-enrollments" refreshKey={dlg.refreshKey} extraParams={mine ? { mine: 1 } : {}} statuses={['enrolled', 'completed', 'failed', 'cancelled']} searchable={false} emptyTitle={mine ? 'No training yet' : 'No enrollments'} emptyDescription={mine ? 'Enroll in a published program to see it here.' : 'Enrollments of employees you can see appear here.'}
        columns={[
            ...(mine ? [] : [{ label: 'Employee', className: '', render: nameCell }]),
            { label: 'Program', className: mine ? '' : 'text-slate-600', render: (row) => <><span className={mine ? STRONG : ''}>{row.program?.title}</span><span className={SUB}>{row.program ? dates(row.program) : ''}</span></> },
            { label: 'Status', render: (row) => <><StatusPill status={row.status} />{row.score !== null && <span className={SUB}>Score {row.score}</span>}</> },
            { label: 'Certificate', render: (row) => row.certificate?.number ?? '—' },
            { label: 'Feedback', render: (row) => (row.feedback ? `${row.feedback.rating} / 5` : '—') },
        ]}
        rowActions={(row) => [
            row.status === 'enrolled' && row.program?.start_date > today() && has('training.create') && { label: 'Cancel', tone: 'danger', run: () => dlg.showConfirm({ title: 'Cancel enrollment', description: `Withdraw ${row.employee?.full_name} from ${row.program?.title}?`, danger: true, confirmLabel: 'Withdraw', message: 'Enrollment cancelled.', run: () => post(api, `training-enrollments/${row.id}/cancel`, {}) }) },
            row.certificate && { label: 'Certificate', run: () => download(row) },
            mine && ['completed', 'failed'].includes(row.status) && !row.feedback && { label: 'Give feedback', run: () => dlg.showForm({ title: `Feedback · ${row.program?.title}`, fields: [{ name: 'rating', label: 'Rating (1–5)', type: 'number', required: true, min: 1 }, { name: 'comments', label: 'Comments', type: 'textarea', maxLength: 1000, wide: true }], saveLabel: 'Submit', message: 'Thanks for your feedback.', submit: (payload) => post(api, `training-enrollments/${row.id}/feedback`, payload) }) },
        ].filter(Boolean)} />;
}

/** Training & Development: programs, calendar, enrollments, trainers and categories. */
export default function TrainingPage({ api, permissions }) {
    const [tab, setTab] = useState('Programs');
    const dlg = useDialogs();
    const has = (code) => permissions.includes(`hrms.${code}`);
    const tabs = ['Programs', 'Calendar', 'My Training', has('training.update') && 'Enrollments', has('training-categories.view') && 'Categories', has('trainers.view') && 'Trainers'].filter(Boolean);
    const active = tabs.includes(tab) ? tab : tabs[0];
    const panels = {
        Programs: <Programs api={api} permissions={permissions} dlg={dlg} />,
        Calendar: <Calendar api={api} />,
        'My Training': <Enrollments api={api} permissions={permissions} dlg={dlg} mine />,
        Enrollments: <Enrollments api={api} permissions={permissions} dlg={dlg} />,
        Categories: <ResourceManager api={api} permissions={permissions} config={categoryConfig} />,
        Trainers: <ResourceManager api={api} permissions={permissions} config={trainerConfig} />,
    };

    return <section className="space-y-5">
        <PageHeader breadcrumb={`HRMS / Training / ${active}`} title="Training & Development" description="Programs, calendar, enrollment, attendance, completion, feedback and certificates." />
        {dlg.notice && <Alert tone="success">{dlg.notice}</Alert>}{dlg.error && <Alert>{dlg.error}</Alert>}
        <Tabs tabs={tabs} active={active} onChange={setTab} label="Training sections" />
        {panels[active]}
        {dlg.render(api)}
    </section>;
}
