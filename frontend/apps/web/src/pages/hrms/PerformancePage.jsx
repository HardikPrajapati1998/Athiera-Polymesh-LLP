import React, { useCallback, useEffect, useState } from 'react';
import { Alert, Button, FormModal, Icon, PageHeader, SelectField, Tabs, TextField } from '../../components/ui/index.jsx';
import ResourceManager, { HRMS_API } from './ResourceManager.jsx';
import { employeeLookup } from './recruitment/actions.jsx';
import { ListPanel, StatusPill, label, post, send, useDialogs, when } from './recruitment/shared.jsx';

const STRONG = 'font-semibold text-slate-900';
const SUB = 'mt-0.5 block text-xs text-slate-500';
const company = { endpoint: 'companies', label: (row) => `${row.name} (${row.code})` };
const kpiLookup = { endpoint: 'kpis', label: (row) => `${row.name} (${row.code})` };
const nameCell = (row) => <><span className={STRONG}>{row.employee?.full_name}</span><span className={SUB}>{row.employee?.employee_code}{row.employee?.department ? ` · ${row.employee.department}` : ''}</span></>;
const FLOWS = [{ value: 'manager_hr', label: 'Manager review, then HR approval' }, { value: 'manager', label: 'Manager review only' }];

const kpiConfig = {
    title: 'KPIs', singular: 'KPI', endpoint: 'kpis', permission: 'kpis', emptyDescription: 'Define the key performance indicators goals can be linked to.',
    filters: [{ name: 'company_id', label: 'Company', lookup: company }],
    columns: [
        { label: 'KPI', className: '', render: (row) => <><span className={STRONG}>{row.name}</span><span className={SUB}>{row.code} · {row.company?.name}</span></> },
        { label: 'Description', render: (row) => row.description ?? '—' },
    ],
    fields: [
        { name: 'company_id', label: 'Company', type: 'select', required: true, lookup: company, placeholder: 'Select a company' },
        { name: 'name', label: 'Name', required: true, maxLength: 150 },
        { name: 'code', label: 'Code', required: true, maxLength: 30, upper: true },
        { name: 'description', label: 'Description', maxLength: 500, wide: true },
        { name: 'is_active', label: 'Active', type: 'checkbox' },
    ],
};

const labelsToText = (labels) => Object.entries(labels ?? {}).map(([key, value]) => `${key}=${value}`).join(', ');
const textToLabels = (text) => {
    const entries = String(text ?? '').split(',').map((part) => part.trim()).filter(Boolean).map((part) => part.split('='));
    return entries.length ? Object.fromEntries(entries.map(([key, value]) => [key.trim(), (value ?? '').trim()])) : null;
};
const scaleConfig = {
    title: 'Rating scales', singular: 'Rating scale', endpoint: 'rating-scales', permission: 'rating-scales', emptyDescription: 'Configure how performance is rated, e.g. 1–5 with labels.', defaults: { min_value: 1, max_value: 5 },
    filters: [{ name: 'company_id', label: 'Company', lookup: company }],
    columns: [
        { label: 'Scale', className: '', render: (row) => <><span className={STRONG}>{row.name}</span><span className={SUB}>{row.company?.name}{row.is_default ? ' · default' : ''}</span></> },
        { label: 'Range', render: (row) => `${row.min_value} – ${row.max_value}` },
        { label: 'Labels', render: (row) => labelsToText(row.labels) || '—' },
    ],
    fields: [
        { name: 'company_id', label: 'Company', type: 'select', required: true, lookup: company, placeholder: 'Select a company' },
        { name: 'name', label: 'Name', required: true, maxLength: 100 },
        { name: 'min_value', label: 'Lowest rating', type: 'number', min: 0 },
        { name: 'max_value', label: 'Highest rating', type: 'number', min: 2 },
        { name: 'labels', label: 'Labels (e.g. 1=Poor, 3=Good, 5=Excellent)', wide: true, fromApi: labelsToText, toApi: textToLabels },
        { name: 'is_default', label: 'Default scale', type: 'checkbox' },
        { name: 'is_active', label: 'Active', type: 'checkbox' },
    ],
};

const goalFields = (canAssign) => [
    ...(canAssign ? [{ name: 'employee_id', label: 'For employee (blank = me)', type: 'select', lookup: employeeLookup }] : []),
    { name: 'title', label: 'Goal', required: true, maxLength: 200, wide: true },
    { name: 'description', label: 'Description', type: 'textarea', maxLength: 1000, wide: true },
    { name: 'target', label: 'Target / measure', maxLength: 200 },
    { name: 'weight', label: 'Weight', type: 'number', min: 0.1 },
    { name: 'due_date', label: 'Due date', type: 'date', required: true },
    { name: 'kpi_id', label: 'Linked KPI', type: 'select', lookup: kpiLookup },
];

/** Self assessment, manager review and HR approval of one review. */
function ReviewDialog({ api, id, onClose, onChanged }) {
    const [review, setReview] = useState(null);
    const [ratings, setRatings] = useState({});
    const [comment, setComment] = useState('');
    const [overall, setOverall] = useState('');
    const [finalRating, setFinalRating] = useState('');
    const [note, setNote] = useState('');
    const [error, setError] = useState('');
    const [busy, setBusy] = useState(false);

    const load = useCallback(() => api.request(`${HRMS_API}/reviews/${id}`).then(({ data }) => {
        setReview(data);
        const side = data.action === 'manager' ? 'manager' : 'self';
        setRatings(Object.fromEntries(data.items.map((item) => [item.id, { rating: item[`${side}_rating`] ?? '', comment: item[`${side}_comment`] ?? '' }])));
        setComment((side === 'manager' ? data.manager_comment : data.self_comment) ?? '');
        setOverall((side === 'manager' ? data.manager_rating : data.self_rating) ?? '');
    }).catch((exception) => setError(exception.message)), [api, id]);
    useEffect(() => { load(); }, [load]);

    const scale = review?.cycle?.scale;
    const levels = scale ? Array.from({ length: scale.max_value - scale.min_value + 1 }, (_, index) => scale.min_value + index) : [];
    const levelLabel = (level) => (scale.labels?.[level] ? `${level} · ${scale.labels[level]}` : String(level));
    const run = async (task, close = false) => {
        setBusy(true);
        setError('');
        try { await task(); onChanged(); if (close) onClose(); else await load(); } catch (exception) { setError(exception.errors ? Object.values(exception.errors).flat().join(' ') : exception.message); } finally { setBusy(false); }
    };
    const payload = (submit) => ({
        items: review.items.map((item) => ({ id: item.id, rating: ratings[item.id]?.rating === '' ? null : Number(ratings[item.id]?.rating), comment: ratings[item.id]?.comment || null })),
        comment: comment || null, overall_rating: review.items.length ? undefined : (overall === '' ? null : Number(overall)), submit,
    });
    const editing = review?.action === 'self' || review?.action === 'manager';
    const side = review?.action === 'manager' ? 'manager' : 'self';

    return <FormModal label="Performance review" onClose={onClose}><div className="space-y-4">
        {!review ? <p className="text-sm text-slate-500">{error || 'Loading…'}</p> : <>
            <div className="flex flex-wrap items-start justify-between gap-3"><div><h2 className="text-lg font-semibold text-slate-900">{review.cycle.name}</h2><p className="text-sm text-slate-500">{review.employee?.full_name} · {review.cycle.period_start} → {review.cycle.period_end}</p></div><StatusPill status={review.status} /></div>
            {error && <Alert>{error}</Alert>}
            {review.decision_note && review.status === 'self_submitted' && <Alert tone="info">HR asked for a revision: {review.decision_note}</Alert>}
            {review.items.length ? <div className="space-y-3">{review.items.map((item) => <div key={item.id} className="rounded-xl border border-slate-100 p-3">
                <p className="text-sm font-medium text-slate-800">{item.title} <span className="text-xs font-normal text-slate-500">weight {item.weight}</span></p>
                <p className="mt-1 text-xs text-slate-500">Self: {item.self_rating ?? '—'}{item.self_comment ? ` · “${item.self_comment}”` : ''}{review.status !== 'self_submitted' || review.action !== 'manager' ? (item.manager_rating !== null ? ` · Manager: ${item.manager_rating}${item.manager_comment ? ` “${item.manager_comment}”` : ''}` : '') : ''}</p>
                {editing && <div className="mt-2 grid gap-2 sm:grid-cols-[10rem_1fr]">
                    <SelectField aria-label={`${side} rating for ${item.title}`} value={ratings[item.id]?.rating ?? ''} onChange={(event) => setRatings((current) => ({ ...current, [item.id]: { ...current[item.id], rating: event.target.value } }))}><option value="">Rate…</option>{levels.map((level) => <option key={level} value={level}>{levelLabel(level)}</option>)}</SelectField>
                    <TextField aria-label="Comment" placeholder="Comment" maxLength={1000} value={ratings[item.id]?.comment ?? ''} onChange={(event) => setRatings((current) => ({ ...current, [item.id]: { ...current[item.id], comment: event.target.value } }))} /></div>}</div>)}</div>
                : editing ? <SelectField label="Overall rating" value={overall} onChange={(event) => setOverall(event.target.value)}><option value="">Rate…</option>{levels.map((level) => <option key={level} value={level}>{levelLabel(level)}</option>)}</SelectField>
                    : <p className="text-sm text-slate-600">Self rating {review.self_rating ?? '—'}{review.manager_rating !== null ? ` · Manager rating ${review.manager_rating}` : ''}</p>}
            {editing && <TextField label={side === 'manager' ? 'Manager comments' : 'Your comments'} maxLength={2000} value={comment} onChange={(event) => setComment(event.target.value)} />}
            {!editing && (review.self_comment || review.manager_comment) && <div className="text-sm text-slate-700">{review.self_comment && <p><span className="font-medium">Self:</span> {review.self_comment}</p>}{review.manager_comment && <p><span className="font-medium">Manager:</span> {review.manager_comment}</p>}</div>}
            {review.status === 'completed' && <div className="rounded-xl bg-emerald-50 p-3 text-sm text-emerald-800">Final rating <strong>{review.final_rating}</strong> · completed {when(review.completed_at)}</div>}
            {review.action === 'hr' && <div className="grid gap-3 sm:grid-cols-2"><SelectField label="Final rating (blank = manager's)" value={finalRating} onChange={(event) => setFinalRating(event.target.value)}><option value="">Manager's rating ({review.manager_rating})</option>{levels.map((level) => <option key={level} value={level}>{levelLabel(level)}</option>)}</SelectField><TextField label="Note" maxLength={500} value={note} onChange={(event) => setNote(event.target.value)} /></div>}
            <div className="flex flex-wrap justify-end gap-2">
                <Button variant="secondary" onClick={onClose}>Close</Button>
                {editing && <Button variant="secondary" disabled={busy} onClick={() => run(() => send(api, `reviews/${id}/${side}`, 'PUT', payload(false)))}>Save draft</Button>}
                {editing && <Button disabled={busy} onClick={() => run(() => send(api, `reviews/${id}/${side}`, 'PUT', payload(true)), true)}>{side === 'manager' ? 'Submit review' : 'Submit self assessment'}</Button>}
                {review.action === 'hr' && <Button variant="secondary" disabled={busy} onClick={() => run(() => post(api, `reviews/${id}/return`, { note }))}>Return to manager</Button>}
                {review.action === 'hr' && <Button disabled={busy} onClick={() => run(() => post(api, `reviews/${id}/approve`, { note: note || null, final_rating: finalRating === '' ? null : Number(finalRating) }), true)}>Approve</Button>}</div></>}
    </div></FormModal>;
}

function Reviews({ api, dlg }) {
    const [openId, setOpenId] = useState(null);
    const [awaiting, setAwaiting] = useState('1');
    return <>
        <ListPanel api={api} endpoint="reviews" refreshKey={dlg.refreshKey} statuses={['pending_self', 'self_submitted', 'manager_reviewed', 'completed']} searchable={false} extraParams={{ awaiting_me: awaiting }} emptyTitle="No reviews" emptyDescription={awaiting ? 'Nothing is waiting for you right now.' : 'Reviews appear once a cycle is launched.'}
            filters={<SelectField aria-label="Queue" value={awaiting} onChange={(event) => setAwaiting(event.target.value)}><option value="1">Waiting for me</option><option value="">All reviews</option></SelectField>}
            columns={[
                { label: 'Employee', className: '', render: (row) => <button type="button" className="text-left hover:underline" onClick={() => setOpenId(row.id)}>{nameCell(row)}</button> },
                { label: 'Cycle', render: (row) => <>{row.cycle?.name}<span className={SUB}>due {row.cycle?.self_due} / {row.cycle?.manager_due}</span></> },
                { label: 'Status', render: (row) => <><StatusPill status={row.status} />{row.action && <span className={SUB}>Your turn: {row.action === 'hr' ? 'HR approval' : row.action === 'manager' ? 'manager review' : 'self assessment'}</span>}</> },
                { label: 'Rating', render: (row) => row.final_rating ?? (row.self_rating ? `Self ${row.self_rating}` : '—') },
            ]}
            rowActions={(row) => [{ icon: 'eye', label: 'Open review', run: () => setOpenId(row.id) }]} />
        {openId && <ReviewDialog api={api} id={openId} onClose={() => setOpenId(null)} onChanged={() => dlg.done('')} />}
    </>;
}

function Goals({ api, permissions, dlg }) {
    const [scope, setScope] = useState('mine');
    const has = (code) => permissions.includes(`hrms.performance.${code}`);
    return <ListPanel api={api} endpoint="goals" refreshKey={dlg.refreshKey} extraParams={{ mine: scope === 'mine' ? 1 : '' }} statuses={['proposed', 'active', 'achieved', 'cancelled']} searchable={false} emptyTitle="No goals" emptyDescription="Set goals to be rated in the next review cycle."
        filters={has('update') && <SelectField aria-label="Whose goals" value={scope} onChange={(event) => setScope(event.target.value)}><option value="mine">My goals</option><option value="team">Team goals</option></SelectField>}
        toolbar={has('create') && <Button onClick={() => dlg.showForm({ title: 'New goal', fields: goalFields(has('update')), saveLabel: 'Save goal', message: 'Goal saved.', submit: (payload) => post(api, 'goals', payload) })}><Icon name="plus" size={16} />New goal</Button>}
        columns={[
            { label: 'Goal', className: '', render: (row) => <><span className={STRONG}>{row.title}</span><span className={SUB}>{row.target}{row.kpi ? ` · KPI ${row.kpi.code}` : ''} · weight {row.weight}</span></> },
            ...(scope === 'team' ? [{ label: 'Employee', render: nameCell }] : []),
            { label: 'Due', render: (row) => row.due_date },
            { label: 'Progress', render: (row) => <div className="w-28"><div className="h-2 overflow-hidden rounded-full bg-slate-100"><div className="h-full bg-[var(--erp-primary)]" style={{ width: `${row.progress}%` }} /></div><span className={SUB}>{row.progress}%</span></div> },
            { label: 'Status', render: (row) => <StatusPill status={row.status} /> },
        ]}
        rowActions={(row) => [
            row.status === 'proposed' && has('update') && { label: 'Approve', run: () => dlg.showNote({ title: `Approve goal · ${row.title}`, confirmLabel: 'Approve', message: 'Goal approved.', run: (note) => post(api, `goals/${row.id}/approve`, { note }) }) },
            row.status === 'proposed' && has('update') && { label: 'Reject', tone: 'danger', run: () => dlg.showNote({ title: `Reject goal · ${row.title}`, noteRequired: true, danger: true, confirmLabel: 'Reject', message: 'Goal rejected.', run: (note) => post(api, `goals/${row.id}/reject`, { note }) }) },
            row.status === 'active' && { label: 'Update progress', run: () => dlg.showForm({ title: `Progress · ${row.title}`, fields: [{ name: 'progress', label: 'Progress (%)', type: 'number', required: true, min: 0 }], initial: { progress: row.progress }, saveLabel: 'Update', message: 'Progress updated.', submit: (payload) => post(api, `goals/${row.id}/progress`, payload) }) },
            row.status === 'proposed' && { icon: 'trash', tone: 'danger', label: 'Delete goal', run: () => dlg.showConfirm({ title: 'Delete goal', description: `Delete "${row.title}"?`, danger: true, confirmLabel: 'Delete', message: 'Goal deleted.', run: () => send(api, `goals/${row.id}`, 'DELETE') }) },
        ].filter(Boolean)} />;
}

function Feedback({ api, permissions, dlg }) {
    return <ListPanel api={api} endpoint="feedback" refreshKey={dlg.refreshKey} searchable={false} emptyTitle="No feedback yet" emptyDescription="Praise or constructive feedback you give or receive appears here."
        toolbar={permissions.includes('hrms.performance.create') && <Button onClick={() => dlg.showForm({ title: 'Give feedback', fields: [{ name: 'employee_id', label: 'Colleague', type: 'select', required: true, lookup: employeeLookup }, { name: 'type', label: 'Type', type: 'select', numeric: false, required: true, choices: [{ value: 'praise', label: 'Praise' }, { value: 'constructive', label: 'Constructive' }] }, { name: 'message', label: 'Feedback', type: 'textarea', required: true, maxLength: 1500, wide: true }], saveLabel: 'Send', message: 'Feedback sent.', submit: (payload) => post(api, 'feedback', payload) })}><Icon name="plus" size={16} />Give feedback</Button>}
        columns={[
            { label: 'For', className: '', render: nameCell },
            { label: 'Feedback', render: (row) => <>{row.message}<span className={SUB}>from {row.given_by} · {when(row.created_at)}</span></> },
            { label: 'Type', render: (row) => label(row.type) },
        ]} />;
}

function Plans({ api, permissions, dlg }) {
    const can = (code) => permissions.includes(`hrms.improvement-plans.${code}`);
    const fields = [
        { name: 'employee_id', label: 'Employee', type: 'select', required: true, lookup: employeeLookup },
        { name: 'title', label: 'Plan title', required: true, maxLength: 200, wide: true },
        { name: 'reason', label: 'Reason', type: 'textarea', required: true, maxLength: 1000, wide: true },
        { name: 'actions', label: 'Actions and support', type: 'textarea', required: true, maxLength: 2000, wide: true },
        { name: 'start_date', label: 'Start', type: 'date', required: true },
        { name: 'end_date', label: 'End', type: 'date', required: true },
    ];
    return <ListPanel api={api} endpoint="improvement-plans" refreshKey={dlg.refreshKey} statuses={['active', 'completed', 'cancelled']} searchable={false} emptyTitle="No improvement plans" emptyDescription="Plans give an employee a clear, time-boxed path to improve."
        toolbar={can('create') && <Button onClick={() => dlg.showForm({ title: 'New improvement plan', fields, saveLabel: 'Create plan', message: 'Plan created.', submit: (payload) => post(api, 'improvement-plans', payload) })}><Icon name="plus" size={16} />New plan</Button>}
        columns={[
            { label: 'Employee', className: '', render: nameCell },
            { label: 'Plan', render: (row) => <><span className={STRONG}>{row.title}</span><span className={SUB}>{row.reason}</span></> },
            { label: 'Period', render: (row) => `${row.start_date} → ${row.end_date}` },
            { label: 'Status', render: (row) => <>< StatusPill status={row.status} />{row.outcome && <span className={SUB}>{row.outcome}</span>}</> },
        ]}
        rowActions={(row) => (can('update') && row.status === 'active' ? [{ label: 'Update', run: () => dlg.showForm({ title: `Update plan · ${row.employee?.full_name}`, fields: [{ name: 'outcome', label: 'Outcome', type: 'select', numeric: false, required: true, choices: [{ value: 'completed', label: 'Completed' }, { value: 'extended', label: 'Extend' }, { value: 'cancelled', label: 'Cancel' }] }, { name: 'end_date', label: 'New end date (for extension)', type: 'date' }, { name: 'note', label: 'Note', type: 'textarea', required: true, maxLength: 1000, wide: true }], saveLabel: 'Save', message: 'Plan updated.', submit: (payload) => post(api, `improvement-plans/${row.id}/close`, payload) }) }] : [])} />;
}

const cycleFields = [
    { name: 'company_id', label: 'Company', type: 'select', required: true, lookup: company, placeholder: 'Select a company', resets: undefined },
    { name: 'rating_scale_id', label: 'Rating scale', type: 'select', required: true, lookup: { endpoint: 'rating-scales', label: (row) => `${row.name} (${row.min_value}–${row.max_value})`, params: (form) => ({ company_id: form.company_id }) } },
    { name: 'name', label: 'Cycle name', required: true, maxLength: 150, wide: true },
    { name: 'period_start', label: 'Period start', type: 'date', required: true },
    { name: 'period_end', label: 'Period end', type: 'date', required: true },
    { name: 'self_due', label: 'Self assessment due', type: 'date', required: true },
    { name: 'manager_due', label: 'Manager review due', type: 'date', required: true },
    { name: 'approval_flow', label: 'Approval flow', type: 'select', numeric: false, choices: FLOWS },
];

function Cycles({ api, permissions, dlg }) {
    const can = (code) => permissions.includes(`hrms.performance-cycles.${code}`);
    return <ListPanel api={api} endpoint="review-cycles" refreshKey={dlg.refreshKey} statuses={['draft', 'active', 'closed']} searchable={false} emptyTitle="No review cycles" emptyDescription="Create a cycle, then launch it to start reviews for everyone."
        toolbar={can('create') && <Button onClick={() => dlg.showForm({ title: 'New review cycle', fields: cycleFields, initial: { approval_flow: 'manager_hr' }, saveLabel: 'Create cycle', message: 'Cycle created.', submit: (payload) => post(api, 'review-cycles', payload) })}><Icon name="plus" size={16} />New cycle</Button>}
        columns={[
            { label: 'Cycle', className: '', render: (row) => <><span className={STRONG}>{row.name}</span><span className={SUB}>{row.company?.name} · {row.rating_scale?.name}</span></> },
            { label: 'Period', render: (row) => `${row.period_start} → ${row.period_end}` },
            { label: 'Due', render: (row) => <>{row.self_due}<span className={SUB}>manager {row.manager_due}</span></> },
            { label: 'Flow', render: (row) => (FLOWS.find((flow) => flow.value === row.approval_flow)?.label ?? row.approval_flow) },
            { label: 'Status', render: (row) => <><StatusPill status={row.status} />{row.reviews_count > 0 && <span className={SUB}>{row.reviews_count} reviews</span>}</> },
        ]}
        rowActions={(row) => [
            row.status === 'draft' && can('launch') && { label: 'Launch', run: () => dlg.showConfirm({ title: 'Launch cycle', description: `Start ${row.name}? A review is created for every active employee and the cycle can no longer be edited.`, confirmLabel: 'Launch', message: 'Cycle launched.', run: () => post(api, `review-cycles/${row.id}/launch`, {}) }) },
            row.status === 'active' && can('close') && { label: 'Close', tone: 'danger', run: () => dlg.showConfirm({ title: 'Close cycle', description: `Close ${row.name}? Open reviews can no longer be changed.`, danger: true, confirmLabel: 'Close cycle', message: 'Cycle closed.', run: () => post(api, `review-cycles/${row.id}/close`, {}) }) },
            row.status === 'draft' && can('delete') && { icon: 'trash', tone: 'danger', label: 'Delete cycle', run: () => dlg.showConfirm({ title: 'Delete cycle', description: `Delete ${row.name}?`, danger: true, confirmLabel: 'Delete', message: 'Cycle deleted.', run: () => send(api, `review-cycles/${row.id}`, 'DELETE') }) },
        ].filter(Boolean)} />;
}

/** Performance: reviews, goals, feedback, improvement plans, cycles, KPIs and rating scales. */
export default function PerformancePage({ api, permissions }) {
    const [tab, setTab] = useState('Reviews');
    const dlg = useDialogs();
    const has = (code) => permissions.includes(`hrms.${code}`);
    const tabs = ['Reviews', 'Goals', 'Feedback', has('improvement-plans.view') && 'Improvement Plans', has('performance-cycles.view') && 'Cycles', has('kpis.view') && has('kpis.create') && 'KPIs', has('rating-scales.view') && 'Rating Scales'].filter(Boolean);
    const active = tabs.includes(tab) ? tab : tabs[0];
    const panels = {
        Reviews: <Reviews api={api} dlg={dlg} />,
        Goals: <Goals api={api} permissions={permissions} dlg={dlg} />,
        Feedback: <Feedback api={api} permissions={permissions} dlg={dlg} />,
        'Improvement Plans': <Plans api={api} permissions={permissions} dlg={dlg} />,
        Cycles: <Cycles api={api} permissions={permissions} dlg={dlg} />,
        KPIs: <ResourceManager api={api} permissions={permissions} config={kpiConfig} />,
        'Rating Scales': <ResourceManager api={api} permissions={permissions} config={scaleConfig} />,
    };

    return <section className="space-y-5">
        <PageHeader breadcrumb={`HRMS / Performance / ${active}`} title="Performance" description="Goals, self and manager assessments, ratings, feedback and improvement plans." />
        {dlg.notice && <Alert tone="success">{dlg.notice}</Alert>}{dlg.error && <Alert>{dlg.error}</Alert>}
        <Tabs tabs={tabs} active={active} onChange={setTab} label="Performance sections" />
        {panels[active]}
        {dlg.render(api)}
    </section>;
}
