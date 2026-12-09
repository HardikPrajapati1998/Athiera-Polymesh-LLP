import React, { useCallback, useEffect, useRef, useState } from 'react';
import { Alert, Button, Card, FormModal, Icon, PageHeader, SelectField, Tabs, TextField } from '../../components/ui/index.jsx';
import ResourceManager, { HRMS_API } from './ResourceManager.jsx';
import { saveFile } from './employees/shared.jsx';
import { ListPanel, StatusPill, label, money, post, send, useDialogs, when } from './recruitment/shared.jsx';

const STRONG = 'font-semibold text-slate-900';
const SUB = 'mt-0.5 block text-xs text-slate-500';
const company = { endpoint: 'companies', label: (row) => `${row.name} (${row.code})` };
const categoryLookup = { endpoint: 'expense-categories', label: (row) => `${row.name}${row.max_amount ? ` (max ${row.max_amount})` : ''}` };
const nameCell = (row) => <><span className={STRONG}>{row.employee?.full_name}</span><span className={SUB}>{row.employee?.employee_code}{row.employee?.department ? ` · ${row.employee.department}` : ''}</span></>;
const STATUSES = ['draft', 'submitted', 'approved', 'rejected', 'paid', 'cancelled'];
const METHODS = [{ value: 'bank_transfer', label: 'Bank transfer' }, { value: 'upi', label: 'UPI' }, { value: 'cheque', label: 'Cheque' }, { value: 'cash', label: 'Cash' }, { value: 'payroll', label: 'With payroll' }];

const claimFields = [
    { name: 'category_id', label: 'Category', type: 'select', required: true, lookup: categoryLookup },
    { name: 'expense_date', label: 'Expense date', type: 'date', required: true },
    { name: 'amount', label: 'Amount', type: 'number', required: true, min: 0.01 },
    { name: 'description', label: 'Description', type: 'textarea', required: true, maxLength: 500, wide: true },
];
const payFields = [
    { name: 'paid_on', label: 'Paid on', type: 'date', required: true },
    { name: 'method', label: 'Method', type: 'select', numeric: false, required: true, choices: METHODS },
    { name: 'reference', label: 'Reference / UTR', maxLength: 100 },
    { name: 'note', label: 'Note', maxLength: 255, wide: true },
];

const categoryConfig = {
    title: 'Expense categories', singular: 'Category', endpoint: 'expense-categories', permission: 'expense-categories', emptyDescription: 'Define what employees can claim and the limit per claim.', defaults: { requires_receipt: true },
    filters: [{ name: 'company_id', label: 'Company', lookup: company }],
    columns: [
        { label: 'Category', className: '', render: (row) => <><span className={STRONG}>{row.name}</span><span className={SUB}>{row.code} · {row.company?.name}</span></> },
        { label: 'Limit per claim', render: (row) => (row.max_amount ? money(row.max_amount) : 'No limit') },
        { label: 'Receipt', render: (row) => (row.requires_receipt ? 'Required' : 'Optional') },
    ],
    fields: [
        { name: 'company_id', label: 'Company', type: 'select', required: true, lookup: company, placeholder: 'Select a company' },
        { name: 'name', label: 'Name', required: true, maxLength: 100 },
        { name: 'code', label: 'Code', required: true, maxLength: 30, upper: true },
        { name: 'max_amount', label: 'Limit per claim (blank = none)', type: 'number', min: 0.01 },
        { name: 'requires_receipt', label: 'Receipt required', type: 'checkbox' },
        { name: 'is_active', label: 'Active', type: 'checkbox' },
    ],
};

function ClaimDetail({ api, id, permissions, onClose, onChanged }) {
    const [claim, setClaim] = useState(null);
    const [error, setError] = useState('');
    const [busy, setBusy] = useState(false);
    const input = useRef(null);
    const load = useCallback(() => api.request(`${HRMS_API}/expenses/${id}`).then((response) => setClaim(response.data)).catch((exception) => setError(exception.message)), [api, id]);
    useEffect(() => { load(); }, [load]);

    const run = async (task) => {
        setBusy(true);
        setError('');
        try { await task(); await load(); onChanged(); } catch (exception) { setError(exception.errors?.file?.[0] ?? exception.message); } finally { setBusy(false); }
    };
    const upload = (event) => {
        const file = event.target.files?.[0];
        event.target.value = '';
        if (!file) return;
        const body = new FormData();
        body.append('file', file);
        run(() => api.request(`${HRMS_API}/expenses/${id}/receipts`, { method: 'POST', body }));
    };

    return <FormModal label="Expense claim" onClose={onClose}><div className="space-y-4">
        {!claim ? <p className="text-sm text-slate-500">{error || 'Loading…'}</p> : <>
            <div className="flex flex-wrap items-start justify-between gap-3"><div><h2 className="text-lg font-semibold text-slate-900">{claim.claim_number}</h2><p className="text-sm text-slate-500">{claim.employee?.full_name} · {claim.category?.name} · {claim.expense_date}</p></div>
                <div className="text-right"><p className="text-xl font-semibold tabular-nums">{money(claim.amount)}</p><StatusPill status={claim.status} />{claim.pending_with && <span className={SUB}>Waiting for {claim.pending_with}</span>}</div></div>
            {error && <Alert>{error}</Alert>}
            <p className="text-sm text-slate-700">{claim.description}</p>
            <div><h3 className="text-sm font-semibold text-slate-800">Receipts</h3>
                <ul className="mt-2 divide-y divide-slate-100 text-sm">{claim.receipts.length ? claim.receipts.map((receipt) => <li key={receipt.id} className="flex items-center justify-between py-2">
                    <button type="button" className="text-left font-medium text-[var(--erp-primary)] hover:underline" onClick={() => saveFile(api, `${HRMS_API}/expenses/${id}/receipts/${receipt.id}`, receipt.name).catch((exception) => setError(exception.message))}>{receipt.name}</button>
                    {claim.status === 'draft' && permissions.includes('hrms.expenses.update') && <button type="button" className="text-xs text-rose-600 hover:underline" disabled={busy} onClick={() => run(() => send(api, `expenses/${id}/receipts/${receipt.id}`, 'DELETE'))}>Remove</button>}</li>) : <li className="py-2 text-slate-500">No receipts attached{claim.category?.requires_receipt ? ' (required for this category)' : ''}.</li>}</ul>
                {claim.status === 'draft' && permissions.includes('hrms.expenses.update') && <><input ref={input} type="file" accept=".pdf,.jpg,.jpeg,.png" className="hidden" onChange={upload} /><Button variant="secondary" className="mt-2" disabled={busy || claim.receipts.length >= 5} onClick={() => input.current?.click()}><Icon name="plus" size={16} />Attach receipt</Button><span className="ml-2 text-xs text-slate-500">PDF, JPG or PNG up to 5 MB</span></>}</div>
            {claim.approvals.length > 0 && <div><h3 className="text-sm font-semibold text-slate-800">Approval trail</h3><ul className="mt-2 space-y-1 text-sm">{claim.approvals.map((step, index) => <li key={index}><span className="font-medium">{label(step.level)}</span> {step.action} by {step.approver} · {when(step.at)}{step.note && <span className={SUB}>“{step.note}”</span>}</li>)}</ul></div>}
            {claim.payment && <div className="rounded-xl bg-emerald-50 p-3 text-sm text-emerald-800">Paid {money(claim.payment.amount)} on {claim.payment.paid_on} by {label(claim.payment.method)}{claim.payment.reference ? ` · ${claim.payment.reference}` : ''}</div>}
            <div className="flex justify-end"><Button variant="secondary" onClick={onClose}>Close</Button></div></>}
    </div></FormModal>;
}

function Claims({ api, permissions, dlg, mode }) {
    const [openId, setOpenId] = useState(null);
    const [awaiting, setAwaiting] = useState(mode === 'approvals' ? '1' : '');
    const has = (code) => permissions.includes(`hrms.expenses.${code}`);
    const mine = mode === 'mine';
    const noteAction = (row, action, title, confirmLabel, message, noteRequired) => ({ label: confirmLabel, tone: noteRequired ? 'danger' : undefined, run: () => dlg.showNote({ title: `${title} · ${row.claim_number}`, noteRequired, danger: noteRequired, confirmLabel, message, run: (note) => post(api, `expenses/${row.id}/${action}`, { note }) }) });

    return <>
        <ListPanel api={api} endpoint="expenses" refreshKey={dlg.refreshKey} statuses={STATUSES} extraParams={{ mine: mine ? 1 : '', awaiting_me: awaiting }} searchLabel="Search claim number or description…"
            emptyTitle={mine ? 'No claims yet' : 'No claims'} emptyDescription={mine ? 'Create a claim to get your expenses reimbursed.' : 'Claims from employees you can see appear here.'}
            filters={!mine && <SelectField aria-label="Queue" value={awaiting} onChange={(event) => setAwaiting(event.target.value)}><option value="">Queue: All</option><option value="1">Awaiting my approval</option></SelectField>}
            toolbar={<>{mine && has('create') && <Button onClick={() => dlg.showForm({ title: 'New expense claim', fields: claimFields, saveLabel: 'Save draft', message: 'Draft saved. Attach receipts and submit it.', submit: (payload) => post(api, 'expenses', payload).then((response) => setOpenId(response.data.id)) })}><Icon name="plus" size={16} />New claim</Button>}
                {!mine && has('export') && <Button variant="secondary" onClick={() => saveFile(api, `${HRMS_API}/expenses/export`, 'expenses.csv').catch((exception) => dlg.setError(exception.message))}>Export CSV</Button>}</>}
            columns={[
                { label: 'Claim', className: '', render: (row) => <button type="button" className={`${STRONG} text-left hover:underline`} onClick={() => setOpenId(row.id)}>{row.claim_number}<span className={SUB}>{row.category?.name} · {row.expense_date}</span></button> },
                ...(mine ? [] : [{ label: 'Employee', render: nameCell }]),
                { label: 'Amount', render: (row) => money(row.amount) },
                { label: 'Status', render: (row) => <><StatusPill status={row.status} />{row.pending_with && <span className={SUB}>Waiting for {row.pending_with}</span>}</> },
            ]}
            rowActions={(row) => [
                { icon: 'eye', label: `Open ${row.claim_number}`, run: () => setOpenId(row.id) },
                mine && row.status === 'draft' && { label: 'Submit', run: () => dlg.showConfirm({ title: 'Submit claim', description: `Send ${row.claim_number} (${money(row.amount)}) for approval?`, confirmLabel: 'Submit', message: 'Claim submitted for approval.', run: () => post(api, `expenses/${row.id}/submit`, {}) }) },
                mine && row.status === 'draft' && { icon: 'trash', tone: 'danger', label: 'Delete draft', run: () => dlg.showConfirm({ title: 'Delete draft', description: `Delete ${row.claim_number}?`, danger: true, confirmLabel: 'Delete', message: 'Draft deleted.', run: () => send(api, `expenses/${row.id}`, 'DELETE') }) },
                mine && row.status === 'submitted' && { label: 'Cancel', tone: 'danger', run: () => dlg.showConfirm({ title: 'Cancel claim', description: `Withdraw ${row.claim_number}?`, danger: true, confirmLabel: 'Cancel claim', message: 'Claim cancelled.', run: () => post(api, `expenses/${row.id}/cancel`, {}) }) },
                !mine && row.status === 'submitted' && (has('approve') || has('finance')) && noteAction(row, 'approve', 'Approve claim', 'Approve', 'Approval recorded.', false),
                !mine && row.status === 'submitted' && (has('approve') || has('finance')) && noteAction(row, 'reject', 'Reject claim', 'Reject', 'Claim rejected.', true),
                !mine && row.status === 'approved' && has('pay') && { label: 'Mark paid', run: () => dlg.showForm({ title: `Pay ${row.claim_number} · ${money(row.amount)}`, fields: payFields, initial: { paid_on: new Date().toISOString().slice(0, 10), method: 'bank_transfer' }, saveLabel: 'Record payment', message: 'Payment recorded.', submit: (payload) => post(api, `expenses/${row.id}/pay`, payload) }) },
            ].filter(Boolean)} />
        {openId && <ClaimDetail api={api} id={openId} permissions={permissions} onClose={() => setOpenId(null)} onChanged={() => dlg.done('')} />}
    </>;
}

function Payments({ api, dlg }) {
    return <ListPanel api={api} endpoint="expenses/payments" refreshKey={dlg.refreshKey} searchable={false} emptyTitle="No payments yet" emptyDescription="Reimbursements appear here once they are paid."
        columns={[
            { label: 'Claim', className: '', render: (row) => <><span className={STRONG}>{row.claim_number}</span><span className={SUB}>{row.category?.name} · {row.expense_date}</span></> },
            { label: 'Employee', render: nameCell },
            { label: 'Paid', render: (row) => <>{money(row.payment?.amount)}<span className={SUB}>{row.payment?.paid_on} · {label(row.payment?.method)}</span></> },
            { label: 'Reference', render: (row) => row.payment?.reference ?? '—' },
        ]} />;
}

/** Expenses: claims, multi-level approval, reimbursement payments and categories. */
export default function ExpensePage({ api, permissions }) {
    const [tab, setTab] = useState('My Claims');
    const dlg = useDialogs();
    const has = (code) => permissions.includes(`hrms.${code}`);
    const approver = has('expenses.approve') || has('expenses.finance') || has('expenses.pay');
    const tabs = ['My Claims', approver && 'Approvals', approver && 'Payment History', has('expense-categories.view') && 'Categories'].filter(Boolean);
    const active = tabs.includes(tab) ? tab : tabs[0];
    const panels = {
        'My Claims': <Claims api={api} permissions={permissions} dlg={dlg} mode="mine" />,
        Approvals: <Claims api={api} permissions={permissions} dlg={dlg} mode="approvals" />,
        'Payment History': <Payments api={api} dlg={dlg} />,
        Categories: <ResourceManager api={api} permissions={permissions} config={categoryConfig} />,
    };

    return <section className="space-y-5">
        <PageHeader breadcrumb={`HRMS / Expenses / ${active}`} title="Expenses & Reimbursement" description="Submit claims with receipts, approve them through manager, HR and finance, and track reimbursement." />
        {dlg.notice && <Alert tone="success">{dlg.notice}</Alert>}{dlg.error && <Alert>{dlg.error}</Alert>}
        <Tabs tabs={tabs} active={active} onChange={setTab} label="Expense sections" />
        {panels[active]}
        {dlg.render(api)}
    </section>;
}
