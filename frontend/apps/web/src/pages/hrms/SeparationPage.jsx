import React, { useCallback, useEffect, useState } from 'react';
import { Alert, Button, FormModal, Icon, PageHeader, SelectField } from '../../components/ui/index.jsx';
import { HRMS_API } from './ResourceManager.jsx';
import { saveFile } from './employees/shared.jsx';
import { employeeLookup } from './recruitment/actions.jsx';
import { ListPanel, StatusPill, label, money, post, send, useDialogs } from './recruitment/shared.jsx';

const STRONG = 'font-semibold text-slate-900';
const SUB = 'mt-0.5 block text-xs text-slate-500';
const TYPES = [{ value: 'termination', label: 'Termination' }, { value: 'retirement', label: 'Retirement' }, { value: 'end_of_contract', label: 'End of contract' }, { value: 'resignation', label: 'Resignation' }];
const DEPARTMENTS = { department: 'Reporting department', it: 'IT', admin: 'Admin & assets', hr: 'HR', finance: 'Finance' };
const ASSET_STATUSES = [{ value: 'returned', label: 'Returned' }, { value: 'missing', label: 'Missing' }, { value: 'waived', label: 'Waived' }, { value: 'issued', label: 'Still issued' }];
const STATUSES = ['submitted', 'approved', 'completed', 'rejected', 'withdrawn'];
const today = () => new Date().toISOString().slice(0, 10);
const plus = (days) => new Date(Date.now() + days * 86400000).toISOString().slice(0, 10);

/** Everything about one separation: decision, clearances, assets, exit interview, settlement and letters. */
function Detail({ api, id, permissions, dlg, onClose }) {
    const [row, setRow] = useState(null);
    const [error, setError] = useState('');
    const has = (code) => permissions.includes(`hrms.separation.${code}`);
    const load = useCallback(() => api.request(`${HRMS_API}/separations/${id}`).then(({ data }) => { setRow(data); setError(''); }).catch((exception) => setError(exception.message)), [api, id]);
    useEffect(() => { load(); }, [load, dlg.refreshKey]);

    const act = (path, body, message) => async () => { try { await post(api, `separations/${id}/${path}`, body); await load(); dlg.setNotice(message); } catch (exception) { setError(exception.errors ? Object.values(exception.errors).flat().join(' ') : exception.message); } };
    const letter = (type) => saveFile(api, `${HRMS_API}/separations/${id}/letters/${type}`, `${type}-letter.pdf`).catch((exception) => setError(exception.message));
    const open = row?.status === 'approved';
    const settlementOpen = open && row.settlement_status !== 'approved';

    return <FormModal label="Separation" onClose={onClose}><div className="space-y-5">
        {!row ? <p className="text-sm text-slate-500">{error || 'Loading…'}</p> : <>
            <div className="flex flex-wrap items-start justify-between gap-3"><div><h2 className="text-lg font-semibold text-slate-900">{row.employee?.full_name} · {label(row.type)}</h2><p className="text-sm text-slate-500">{row.employee?.employee_code} · {row.employee?.designation} · {row.employee?.department}</p></div><StatusPill status={row.status} /></div>
            {error && <Alert>{error}</Alert>}
            <div className="grid gap-2 rounded-xl bg-slate-50 p-3 text-sm sm:grid-cols-2">
                <p><span className="text-slate-500">Submitted:</span> {row.submitted_on} · notice {row.notice_days} days</p>
                <p><span className="text-slate-500">Requested last day:</span> {row.requested_last_day}{row.notice_shortfall_days > 0 ? <span className="text-amber-600"> ({row.notice_shortfall_days} day shortfall)</span> : ''}</p>
                <p><span className="text-slate-500">Approved last day:</span> {row.approved_last_day ?? '—'}{row.days_remaining !== null ? ` · ${row.days_remaining} day(s) left` : ''}</p>
                <p className="sm:col-span-2"><span className="text-slate-500">Reason:</span> {row.reason}</p>
                {row.decision_note && <p className="sm:col-span-2"><span className="text-slate-500">Decision note:</span> {row.decision_note}</p>}</div>

            {row.status === 'submitted' && <div className="flex flex-wrap gap-2">
                {has('approve') && <Button onClick={() => dlg.showForm({ title: 'Approve separation', fields: [{ name: 'approved_last_day', label: 'Last working day', type: 'date', required: true }, { name: 'note', label: 'Note', maxLength: 500, wide: true }], initial: { approved_last_day: row.requested_last_day }, saveLabel: 'Approve', message: 'Separation approved; clearance has started.', submit: (payload) => post(api, `separations/${id}/approve`, payload) })}>Approve</Button>}
                {has('reject') && <Button variant="danger" onClick={() => dlg.showNote({ title: 'Reject separation', noteRequired: true, danger: true, confirmLabel: 'Reject', message: 'Separation rejected.', run: (note) => post(api, `separations/${id}/reject`, { note }) })}>Reject</Button>}</div>}
            {['submitted', 'approved'].includes(row.status) && <Button variant="secondary" onClick={() => dlg.showConfirm({ title: 'Withdraw', description: 'Withdraw this separation? The employee returns to their previous status.', confirmLabel: 'Withdraw', message: 'Separation withdrawn.', run: () => post(api, `separations/${id}/withdraw`, {}) })}>Withdraw</Button>}

            {open && <section className="space-y-2"><h3 className="text-sm font-semibold text-slate-800">Clearances</h3>
                <ul className="divide-y divide-slate-100 rounded-xl border border-slate-100">{row.clearances.map((item) => <li key={item.id} className="flex items-center justify-between gap-3 px-3 py-2 text-sm">
                    <span>{DEPARTMENTS[item.department] ?? label(item.department)}{item.note && <span className="text-xs text-slate-500"> · {item.note}</span>}</span>
                    <span className="flex items-center gap-2"><StatusPill status={item.status === 'cleared' ? 'completed' : 'pending'} />{item.status !== 'cleared' && item.department !== 'finance' && has('clear') && <Button size="small" variant="secondary" onClick={() => dlg.showNote({ title: `Clear ${DEPARTMENTS[item.department]}`, confirmLabel: 'Clear', message: 'Department cleared.', run: (note) => post(api, `separations/${id}/clear`, { department: item.department, note }) })}>Clear</Button>}{item.status !== 'cleared' && item.department === 'finance' && <span className="text-xs text-slate-500">via settlement</span>}</span></li>)}</ul></section>}

            {open && <section className="space-y-2"><div className="flex items-center justify-between"><h3 className="text-sm font-semibold text-slate-800">Assets</h3>
                {has('update') && <Button size="small" variant="secondary" onClick={() => dlg.showForm({ title: 'Add asset to return', fields: [{ name: 'name', label: 'Asset', required: true, maxLength: 150 }, { name: 'asset_tag', label: 'Tag / serial', maxLength: 60 }], saveLabel: 'Add', message: 'Asset added.', submit: (payload) => post(api, `separations/${id}/assets`, payload) })}><Icon name="plus" size={14} />Add</Button>}</div>
                {row.assets.length ? <ul className="divide-y divide-slate-100 rounded-xl border border-slate-100">{row.assets.map((asset) => <li key={asset.id} className="flex items-center justify-between gap-3 px-3 py-2 text-sm">
                    <span>{asset.name}{asset.asset_tag && <span className="text-xs text-slate-500"> · {asset.asset_tag}</span>}{asset.note && <span className="text-xs text-slate-500"> · {asset.note}</span>}</span>
                    <span className="flex items-center gap-2"><StatusPill status={asset.status === 'issued' ? 'pending' : asset.status === 'returned' ? 'completed' : 'cancelled'} />{has('update') && <Button size="small" variant="secondary" onClick={() => dlg.showForm({ title: `Asset · ${asset.name}`, fields: [{ name: 'status', label: 'Status', type: 'select', numeric: false, required: true, choices: ASSET_STATUSES }, { name: 'returned_on', label: 'Returned on', type: 'date' }, { name: 'note', label: 'Note', maxLength: 500, wide: true }], initial: { status: asset.status, returned_on: asset.returned_on ?? today(), note: asset.note }, saveLabel: 'Save', message: 'Asset updated.', submit: (payload) => send(api, `separations/${id}/assets/${asset.id}`, 'PUT', payload) })}>Update</Button>}</span></li>)}</ul>
                    : <p className="text-sm text-slate-500">No assets listed.</p>}</section>}

            {open && has('update') && <section className="space-y-2"><div className="flex items-center justify-between"><h3 className="text-sm font-semibold text-slate-800">Exit interview</h3>
                <Button size="small" variant="secondary" onClick={() => dlg.showForm({ title: 'Exit interview', fields: [{ name: 'conducted_on', label: 'Conducted on', type: 'date', required: true }, { name: 'primary_reason', label: 'Primary reason for leaving', required: true, maxLength: 255, wide: true }, { name: 'would_rehire', label: 'Would be re-hired', type: 'checkbox' }, { name: 'feedback', label: 'Feedback', type: 'textarea', maxLength: 2000, wide: true }], initial: { conducted_on: today(), would_rehire: false, ...(row.exit_interview ?? {}) }, saveLabel: 'Save', message: 'Exit interview recorded.', submit: (payload) => post(api, `separations/${id}/exit-interview`, payload) })}>{row.exit_interview_done ? 'Edit' : 'Record'}</Button></div>
                {row.exit_interview_done ? <p className="text-sm text-slate-600">{row.exit_interview.conducted_on} · {row.exit_interview.primary_reason} · {row.exit_interview.would_rehire ? 'would re-hire' : 'would not re-hire'}</p> : <p className="text-sm text-slate-500">Not recorded yet. Visible to HR only.</p>}</section>}

            {(open || row.status === 'completed') && row.settlement_items && <section className="space-y-2"><div className="flex flex-wrap items-center justify-between gap-2"><h3 className="text-sm font-semibold text-slate-800">Final settlement <span className="font-normal text-slate-500">· {label(row.settlement_status)}</span></h3>
                <div className="flex gap-2">{settlementOpen && has('update') && <Button size="small" variant="secondary" onClick={act('calculate', {}, 'Settlement calculated.')}>Calculate</Button>}
                    {settlementOpen && has('update') && <Button size="small" variant="secondary" onClick={() => dlg.showForm({ title: 'Settlement line', fields: [{ name: 'kind', label: 'Type', type: 'select', numeric: false, required: true, choices: [{ value: 'earning', label: 'Earning (payable)' }, { value: 'deduction', label: 'Deduction (recoverable)' }] }, { name: 'label', label: 'Description', required: true, maxLength: 150, wide: true }, { name: 'amount', label: 'Amount', type: 'number', required: true, min: 0.01 }], saveLabel: 'Add', message: 'Line added.', submit: (payload) => post(api, `separations/${id}/settlement-items`, payload) })}>Add line</Button>}
                    {settlementOpen && has('settle') && <Button size="small" onClick={() => dlg.showConfirm({ title: 'Approve settlement', description: 'Approve the final settlement? The figures are fixed and finance is cleared.', confirmLabel: 'Approve', message: 'Settlement approved.', run: () => post(api, `separations/${id}/approve-settlement`, {}) })}>Approve</Button>}</div></div>
                {row.settlement_items.length ? <ul className="divide-y divide-slate-100 rounded-xl border border-slate-100">{row.settlement_items.map((item) => <li key={item.id} className="flex items-center justify-between gap-3 px-3 py-2 text-sm"><span>{item.label}{item.source === 'auto' && <span className="text-xs text-slate-400"> · auto</span>}</span>
                    <span className="flex items-center gap-2"><span className={item.kind === 'deduction' ? 'text-rose-600' : 'text-emerald-700'}>{item.kind === 'deduction' ? '−' : '+'}{money(item.amount)}</span>{settlementOpen && has('update') && <Button size="small" variant="secondary" onClick={() => dlg.showConfirm({ title: 'Remove line', description: `Remove "${item.label}"?`, danger: true, confirmLabel: 'Remove', message: 'Line removed.', run: () => send(api, `separations/${id}/settlement-items/${item.id}`, 'DELETE') })}>Remove</Button>}</span></li>)}</ul>
                    : <p className="text-sm text-slate-500">Nothing calculated yet.</p>}
                {row.settlement_status === 'approved' && <p className="text-sm font-semibold text-slate-900">Net payable: {money(row.settlement_net)}</p>}</section>}

            {open && has('update') && <div className="flex justify-end"><Button onClick={() => dlg.showConfirm({ title: 'Complete separation', description: 'Marks the employee as separated, deactivates their login and issues the letters. This cannot be undone.', danger: true, confirmLabel: 'Complete', message: 'Separation completed.', run: () => post(api, `separations/${id}/complete`, {}) })}>Complete separation</Button></div>}
            {row.status === 'completed' && <div className="flex flex-wrap gap-2"><Button variant="secondary" onClick={() => letter('relieving')}>Relieving letter ({row.relieving_letter_no})</Button><Button variant="secondary" onClick={() => letter('experience')}>Experience letter ({row.experience_letter_no})</Button></div>}
        </>}
        <div className="flex justify-end"><Button variant="secondary" onClick={onClose}>Close</Button></div>
    </div></FormModal>;
}

/** Employee separation: resignation, approval, notice period, clearances, settlement and letters. */
export default function SeparationPage({ api, permissions }) {
    const dlg = useDialogs();
    const [openId, setOpenId] = useState(null);
    const [mine, setMine] = useState(permissions.includes('hrms.separation.update') || permissions.includes('hrms.separation.approve') ? '' : '1');
    const has = (code) => permissions.includes(`hrms.separation.${code}`);
    const resign = { title: 'Submit resignation', fields: [{ name: 'reason', label: 'Reason', type: 'textarea', required: true, maxLength: 1000, wide: true }, { name: 'requested_last_day', label: 'Requested last working day', type: 'date', required: true }], initial: { requested_last_day: plus(30) }, saveLabel: 'Submit', message: 'Resignation submitted.', submit: (payload) => post(api, 'separations', payload) };
    const initiate = { title: 'Initiate separation', fields: [{ name: 'employee_id', label: 'Employee', type: 'select', required: true, lookup: employeeLookup }, { name: 'type', label: 'Type', type: 'select', numeric: false, required: true, choices: TYPES.filter((type) => type.value !== 'resignation') }, { name: 'reason', label: 'Reason', type: 'textarea', required: true, maxLength: 1000, wide: true }, { name: 'requested_last_day', label: 'Last working day', type: 'date', required: true }], saveLabel: 'Initiate', message: 'Separation recorded for approval.', submit: (payload) => post(api, 'separations', payload) };

    return <section className="space-y-5">
        <PageHeader breadcrumb="HRMS / Separation" title="Employee Separation" description="Resignations and exits: approval, notice period, clearances, final settlement and letters." />
        {dlg.notice && <Alert tone="success">{dlg.notice}</Alert>}{dlg.error && <Alert>{dlg.error}</Alert>}
        <ListPanel api={api} endpoint="separations" refreshKey={dlg.refreshKey} statuses={STATUSES} searchable={false} extraParams={mine ? { mine: 1 } : {}} emptyTitle="No separations" emptyDescription="Resignations and exits appear here."
            filters={(has('update') || has('approve')) && <SelectField aria-label="Scope" value={mine} onChange={(event) => setMine(event.target.value)}><option value="">All visible</option><option value="1">Mine</option></SelectField>}
            toolbar={<>{has('create') && <Button onClick={() => dlg.showForm(resign)}><Icon name="plus" size={16} />Submit resignation</Button>}{has('update') && <Button variant="secondary" onClick={() => dlg.showForm(initiate)}>Initiate exit</Button>}</>}
            columns={[
                { label: 'Employee', className: '', render: (row) => <button type="button" className="text-left hover:underline" onClick={() => setOpenId(row.id)}><span className={STRONG}>{row.employee?.full_name}</span><span className={SUB}>{row.employee?.employee_code} · {row.employee?.department}</span></button> },
                { label: 'Type', render: (row) => label(row.type) },
                { label: 'Last day', render: (row) => <>{row.approved_last_day ?? row.requested_last_day}{row.days_remaining !== null && <span className={SUB}>{row.days_remaining} day(s) left</span>}</> },
                { label: 'Status', render: (row) => <StatusPill status={row.status} /> },
            ]}
            rowActions={(row) => [{ icon: 'eye', label: 'Open separation', run: () => setOpenId(row.id) }]} />
        {openId && <Detail api={api} id={openId} permissions={permissions} dlg={dlg} onClose={() => setOpenId(null)} />}
        {dlg.render(api)}
    </section>;
}
