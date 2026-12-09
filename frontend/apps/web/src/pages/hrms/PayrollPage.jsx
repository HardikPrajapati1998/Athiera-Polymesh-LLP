import React, { useCallback, useEffect, useState } from 'react';
import { Alert, Button, Card, EmptyState, FormActions, FormModal, Icon, PageHeader, SelectField, Tabs, TextField } from '../../components/ui/index.jsx';
import ResourceManager, { HRMS_API, useLookup } from './ResourceManager.jsx';
import { saveFile } from './employees/shared.jsx';
import { employeeLookup } from './recruitment/actions.jsx';
import { ListPanel, StatusPill, label, money, post, send, useDialogs } from './recruitment/shared.jsx';

const STRONG = 'font-semibold text-slate-900';
const SUB = 'mt-0.5 block text-xs text-slate-500';
const company = { endpoint: 'companies', label: (row) => `${row.name} (${row.code})` };
const nameCell = (row) => <><span className={STRONG}>{row.employee?.full_name}</span><span className={SUB}>{row.employee?.employee_code}{row.employee?.department ? ` · ${row.employee.department}` : ''}</span></>;
const num = (value) => (value === null || value === undefined ? '—' : Number(value).toLocaleString('en-IN', { maximumFractionDigits: 2 }));

const componentConfig = {
    title: 'Salary components', singular: 'Component', endpoint: 'salary-components', permission: 'salary', emptyDescription: 'Define earnings (basic, HRA, allowances) and deductions used in salary structures.',
    defaults: { type: 'earning', is_esi_wage: true, is_taxable: true },
    filters: [{ name: 'company_id', label: 'Company', lookup: company }],
    columns: [
        { label: 'Component', className: '', render: (row) => <><span className={STRONG}>{row.name}</span><span className={SUB}>{row.code} · {row.company?.name}</span></> },
        { label: 'Type', render: (row) => label(row.type) },
        { label: 'Counts towards', render: (row) => [row.is_basic && 'Basic', row.is_pf_wage && 'PF wage', row.is_esi_wage && 'ESI wage', row.is_taxable && 'Taxable'].filter(Boolean).join(' · ') || '—' },
    ],
    fields: [
        { name: 'company_id', label: 'Company', type: 'select', required: true, lookup: company, placeholder: 'Select a company' },
        { name: 'name', label: 'Name', required: true, maxLength: 100 },
        { name: 'code', label: 'Code', required: true, maxLength: 30, upper: true },
        { name: 'type', label: 'Type', type: 'select', numeric: false, required: true, choices: [{ value: 'earning', label: 'Earning' }, { value: 'deduction', label: 'Deduction' }] },
        { name: 'sort_order', label: 'Display order', type: 'number', min: 0 },
        { name: 'is_basic', label: 'This is the basic salary', type: 'checkbox' },
        { name: 'is_pf_wage', label: 'Counts as PF wage', type: 'checkbox' },
        { name: 'is_esi_wage', label: 'Counts as ESI wage', type: 'checkbox' },
        { name: 'is_taxable', label: 'Taxable earning', type: 'checkbox' },
        { name: 'is_active', label: 'Active', type: 'checkbox' },
    ],
};

const pretty = (value) => (value && typeof value === 'object' ? JSON.stringify(value, null, 2) : '');
const policyConfig = {
    title: 'Statutory rules', singular: 'Rule', endpoint: 'statutory-policies', permission: 'salary', emptyDescription: 'Add PF, ESI, professional tax, TDS and overtime rules. Each rule applies from its effective date.',
    defaults: { type: 'pf', config: '{\n  "employee_rate": 0,\n  "employer_rate": 0,\n  "wage_ceiling": null\n}' },
    filters: [{ name: 'company_id', label: 'Company', lookup: company }],
    columns: [
        { label: 'Rule', className: '', render: (row) => <><span className={STRONG}>{label(row.type)}</span><span className={SUB}>{row.company?.name}{row.note ? ` · ${row.note}` : ''}</span></> },
        { label: 'Effective from', render: (row) => row.effective_from },
        { label: 'Settings', render: (row) => <code className="text-xs text-slate-600">{JSON.stringify(row.config).slice(0, 90)}</code> },
    ],
    fields: [
        { name: 'company_id', label: 'Company', type: 'select', required: true, lookup: company, placeholder: 'Select a company' },
        { name: 'type', label: 'Rule', type: 'select', numeric: false, required: true, choices: [{ value: 'pf', label: 'Provident Fund' }, { value: 'esi', label: 'ESI' }, { value: 'pt', label: 'Professional tax' }, { value: 'tds', label: 'TDS (income tax)' }, { value: 'overtime', label: 'Overtime' }] },
        { name: 'effective_from', label: 'Effective from', type: 'date', required: true },
        { name: 'note', label: 'Note (e.g. notification reference)', maxLength: 255 },
        { name: 'config', label: 'Settings (JSON)', type: 'textarea', required: true, wide: true, fromApi: pretty, toApi: (value) => JSON.parse(value) },
        { name: 'is_active', label: 'Active', type: 'checkbox' },
    ],
};

const RULE_HELP = [
    ['PF', '{ "employee_rate", "employer_rate", "wage_ceiling" (optional) }'],
    ['ESI', '{ "employee_rate", "employer_rate", "gross_threshold", "round_up" }'],
    ['Professional tax', '{ "slabs": [ { "from", "to" (null = no limit), "amount" } ] }'],
    ['TDS', '{ "standard_deduction", "rebate_threshold", "cess_percent", "slabs": [ { "upto" (null = last), "rate" } ] }'],
    ['Overtime', '{ "multiplier", "hours_per_day" }'],
];

/** Lets payroll staff set or revise a salary: pick an employee, then enter an amount for each component. */
function SalaryDialog({ api, employee, onClose, onDone }) {
    const [employeeId, setEmployeeId] = useState(employee?.id ?? '');
    const [from, setFrom] = useState('');
    const [reason, setReason] = useState('');
    const [components, setComponents] = useState([]);
    const [amounts, setAmounts] = useState({});
    const [error, setError] = useState('');
    const [errors, setErrors] = useState({});
    const [saving, setSaving] = useState(false);
    const employees = useLookup(api, employee ? null : employeeLookup);
    const companyId = employee?.company_id ?? employees.find((option) => String(option.value) === String(employeeId))?.row.company_id;

    useEffect(() => {
        if (!companyId) { setComponents([]); return; }
        api.request(`${HRMS_API}/salary-components?company_id=${companyId}&is_active=1&per_page=100`).then((response) => setComponents(response.data)).catch(() => setComponents([]));
    }, [api, companyId]);

    async function save(event) {
        event.preventDefault();
        setSaving(true);
        setError('');
        setErrors({});
        try {
            const items = components.filter((component) => amounts[component.id] !== undefined && amounts[component.id] !== '').map((component) => ({ component_id: component.id, amount: Number(amounts[component.id]) }));
            await post(api, 'employee-salaries', { employee_id: Number(employeeId), effective_from: from, reason: reason || null, items });
            onDone();
        } catch (exception) {
            setError(exception.message);
            setErrors(exception.errors ?? {});
        } finally {
            setSaving(false);
        }
    }

    return <FormModal label="Set salary" onClose={onClose}><form onSubmit={save} className="grid gap-4 sm:grid-cols-2">
        <h2 className="text-lg font-semibold sm:col-span-2">{employee ? `Revise salary · ${employee.full_name ?? employee.employee_code}` : 'Set salary'}</h2>
        {error && <Alert className="sm:col-span-2">{error}</Alert>}
        {!employee && <SelectField label="Employee" required value={employeeId} onChange={(event) => setEmployeeId(event.target.value)} className="sm:col-span-2"><option value="">Select an employee</option>{employees.map((option) => <option key={option.value} value={option.value}>{option.label}</option>)}</SelectField>}
        <TextField label="Effective from" type="date" required value={from} onChange={(event) => setFrom(event.target.value)} error={errors.effective_from?.[0]} />
        <TextField label="Reason" value={reason} maxLength={255} onChange={(event) => setReason(event.target.value)} />
        <div className="grid gap-3 sm:col-span-2 sm:grid-cols-2">
            {components.map((component) => <TextField key={component.id} label={`${component.name}${component.is_basic ? ' (basic)' : ''} · ${label(component.type)} / month`} type="number" min={0} step="0.01" value={amounts[component.id] ?? ''} onChange={(event) => setAmounts((current) => ({ ...current, [component.id]: event.target.value }))} />)}
            {employeeId && !components.length && <p className="text-sm text-slate-500 sm:col-span-2">No salary components exist for this employee's company yet.</p>}
        </div>
        {errors.items?.[0] && <Alert className="sm:col-span-2">{errors.items[0]}</Alert>}
        <FormActions saving={saving} saveLabel="Save salary" onCancel={onClose} />
    </form></FormModal>;
}

function Salaries({ api, permissions, dlg }) {
    const [dialog, setDialog] = useState(null);
    const manage = permissions.includes('hrms.salary.manage');
    return <>
        <ListPanel api={api} endpoint="employee-salaries" refreshKey={dlg.refreshKey} extraParams={{ current: 1 }} searchable={false} emptyTitle="No salary structures" emptyDescription="Set a salary for each employee before running payroll."
            toolbar={manage && <Button onClick={() => setDialog({})}><Icon name="plus" size={16} />Set salary</Button>}
            columns={[
                { label: 'Employee', className: '', render: nameCell },
                { label: 'Monthly gross', render: (row) => money(row.monthly_gross) },
                { label: 'Structure', render: (row) => row.items.map((item) => `${item.name} ${num(item.amount)}`).join(' · ') },
                { label: 'Effective from', render: (row) => <>{row.effective_from}{row.reason && <span className={SUB}>{row.reason}</span>}</> },
            ]}
            rowActions={(row) => [
                manage && { icon: 'edit', label: 'Revise salary', run: () => setDialog({ employee: { id: row.employee_id, company_id: row.employee?.company_id, full_name: row.employee?.full_name, employee_code: row.employee?.employee_code } }) },
            ].filter(Boolean)} />
        {dialog && <SalaryDialog api={api} employee={dialog.employee} onClose={() => setDialog(null)} onDone={() => { setDialog(null); dlg.done('Salary saved.'); }} />}
    </>;
}

const adjustmentFields = [
    { name: 'employee_id', label: 'Employee', type: 'select', required: true, lookup: employeeLookup },
    { name: 'period', label: 'Payroll month', type: 'month', required: true },
    { name: 'type', label: 'Type', type: 'select', numeric: false, required: true, choices: [{ value: 'bonus', label: 'Bonus' }, { value: 'incentive', label: 'Incentive' }, { value: 'deduction', label: 'Deduction' }] },
    { name: 'amount', label: 'Amount', type: 'number', required: true, min: 0.01 },
    { name: 'description', label: 'Description', required: true, maxLength: 255, wide: true },
];
const advanceFields = [
    { name: 'employee_id', label: 'Employee', type: 'select', required: true, lookup: employeeLookup },
    { name: 'amount', label: 'Advance amount', type: 'number', required: true, min: 1 },
    { name: 'monthly_installment', label: 'Monthly recovery', type: 'number', required: true, min: 1 },
    { name: 'recovery_from', label: 'Recover from (month)', type: 'date', required: true },
    { name: 'reason', label: 'Reason', maxLength: 255, wide: true },
];

function Adjustments({ api, permissions, dlg }) {
    const manage = permissions.includes('hrms.salary.manage');
    return <div className="space-y-8">
        <ListPanel api={api} endpoint="payroll-adjustments" refreshKey={dlg.refreshKey} searchable={false} emptyTitle="No adjustments" emptyDescription="Bonuses, incentives and one-off deductions are added to the month's payroll."
            toolbar={manage && <Button onClick={() => dlg.showForm({ title: 'Add adjustment', fields: adjustmentFields, saveLabel: 'Add', message: 'Adjustment added.', submit: (payload) => post(api, 'payroll-adjustments', payload) })}><Icon name="plus" size={16} />Add adjustment</Button>}
            columns={[
                { label: 'Employee', className: '', render: nameCell },
                { label: 'Month', render: (row) => row.period },
                { label: 'Adjustment', render: (row) => <>{label(row.type)}<span className={SUB}>{row.description}</span></> },
                { label: 'Amount', render: (row) => money(row.amount) },
                { label: 'Status', render: (row) => (row.paid ? 'Paid' : 'Waiting for payroll') },
            ]}
            rowActions={(row) => (manage && !row.paid ? [{ icon: 'trash', tone: 'danger', label: 'Delete adjustment', run: () => dlg.showConfirm({ title: 'Delete adjustment', description: `Delete this ${row.type} for ${row.employee?.full_name}?`, danger: true, confirmLabel: 'Delete', message: 'Adjustment deleted.', run: () => send(api, `payroll-adjustments/${row.id}`, 'DELETE') })}] : [])} />
        <div><h2 className="mb-3 text-base font-semibold text-slate-900">Salary advances</h2>
            <ListPanel api={api} endpoint="salary-advances" refreshKey={dlg.refreshKey} statuses={['active', 'closed']} searchable={false} emptyTitle="No salary advances" emptyDescription="Advances are recovered in monthly instalments through payroll."
                toolbar={manage && <Button onClick={() => dlg.showForm({ title: 'Give salary advance', fields: advanceFields, saveLabel: 'Save', message: 'Advance recorded.', submit: (payload) => post(api, 'salary-advances', payload) })}><Icon name="plus" size={16} />New advance</Button>}
                columns={[
                    { label: 'Employee', className: '', render: nameCell },
                    { label: 'Advance', render: (row) => <>{money(row.amount)}<span className={SUB}>{money(row.monthly_installment)} / month from {row.recovery_from}</span></> },
                    { label: 'Recovered', render: (row) => <>{money(row.recovered)}<span className={SUB}>Balance {money(row.balance)}</span></> },
                    { label: 'Status', render: (row) => <StatusPill status={row.status} /> },
                ]}
                rowActions={(row) => (manage && row.status === 'active' ? [{ label: 'Close', tone: 'danger', run: () => dlg.showConfirm({ title: 'Close advance', description: `Stop recovering the remaining ${money(row.balance)}?`, confirmLabel: 'Close advance', message: 'Advance closed.', run: () => post(api, `salary-advances/${row.id}/close`, {}) })}] : [])} /></div>
    </div>;
}

function Breakdown({ row, period, onClose }) {
    const lines = (title, items) => <div><h3 className="text-sm font-semibold text-slate-800">{title}</h3><ul className="mt-2 divide-y divide-slate-100 text-sm">{items.length ? items.map((item, index) => <li key={`${item.code}${index}`} className="flex justify-between py-1.5"><span>{item.name}</span><span className="tabular-nums">{money(item.amount)}</span></li>) : <li className="py-1.5 text-slate-500">None</li>}</ul></div>;
    return <FormModal label="Pay breakdown" onClose={onClose}><div className="space-y-4">
        <h2 className="text-lg font-semibold">{row.employee?.full_name} · {period}</h2>
        <div className="grid gap-6 sm:grid-cols-2">{lines('Earnings', row.earnings)}{lines('Deductions', row.deductions)}</div>
        {row.employer?.length > 0 && lines('Employer contributions (not deducted)', row.employer)}
        <p className="text-sm font-semibold">Net pay {money(row.net)}</p>
        <div className="flex justify-end"><Button variant="secondary" onClick={onClose}>Close</Button></div></div></FormModal>;
}

function RunDetail({ api, permissions, runId, onBack, dlg }) {
    const [run, setRun] = useState(null);
    const [error, setError] = useState('');
    const [detail, setDetail] = useState(null);
    const can = (code) => permissions.includes(`hrms.payroll.${code}`);
    const load = useCallback(() => api.request(`${HRMS_API}/payroll-runs/${runId}`).then((response) => { setRun(response.data); setError(''); }).catch((exception) => setError(exception.message)), [api, runId]);
    useEffect(() => { load(); }, [load, dlg.refreshKey]);

    const act = (action, title, confirmLabel, message, extra = {}) => ({ label: title, ...extra, run: () => dlg.showConfirm({ title, description: `${title} for ${run.period}?`, confirmLabel, message, run: () => post(api, `payroll-runs/${runId}/${action}`, {}).then(load) }) });
    const status = run?.status;
    const actions = run ? [
        can('update') && ['draft', 'calculated', 'validated'].includes(status) && act('calculate', status === 'draft' ? 'Calculate payroll' : 'Recalculate payroll', 'Calculate', 'Payroll calculated.'),
        can('update') && ['calculated', 'validated'].includes(status) && act('validate', 'Validate payroll', 'Validate', 'Payroll validated.'),
        can('update') && status === 'validated' && act('review', 'Send for HR review', 'Send', 'Sent for HR review.'),
        can('update') && ['validated', 'hr_review'].includes(status) && { label: 'Send back', tone: 'secondary', run: () => dlg.showNote({ title: 'Send back for changes', confirmLabel: 'Send back', message: 'Payroll reopened for changes.', run: (note) => post(api, `payroll-runs/${runId}/reopen`, { note }).then(load) }) },
        can('approve') && status === 'hr_review' && act('approve', 'Approve payroll', 'Approve', 'Payroll approved and locked for changes.'),
        can('process') && status === 'approved' && act('process', 'Process payroll', 'Process', 'Payroll processed and payslips generated.'),
        can('lock') && status === 'processed' && act('lock', 'Lock period', 'Lock', 'Payroll period locked.'),
        can('export') && ['approved', 'processed', 'locked'].includes(status) && { label: 'Bank statement', tone: 'secondary', run: () => saveFile(api, `${HRMS_API}/payroll-runs/${runId}/bank-statement`, `bank-statement-${run.period}.csv`).catch((exception) => dlg.setError(exception.message)) },
    ].filter(Boolean) : [];
    const validation = run?.validation ?? {};

    return <div className="space-y-5">
        <button type="button" className="text-sm font-medium text-slate-500 hover:text-slate-800" onClick={onBack}>← All payroll runs</button>
        {error && <Alert tone="warning">{error}</Alert>}
        {run && <>
            <Card className="p-5"><div className="flex flex-wrap items-start justify-between gap-4">
                <div><h2 className="text-lg font-semibold text-slate-900">{run.company?.name} · {run.period}</h2><p className="mt-1 text-sm text-slate-500"><StatusPill status={status} /> {run.employee_count} employees</p></div>
                <div className="flex flex-wrap gap-2">{actions.map((action) => <Button key={action.label} variant={action.tone ?? 'primary'} onClick={action.run}>{action.label}</Button>)}</div></div>
                <div className="mt-5 grid gap-3 sm:grid-cols-4">{[['Gross pay', run.total_gross], ['Deductions', run.total_deductions], ['Net pay', run.total_net], ['Employer cost', run.total_employer_cost]].map(([title, value]) => <div key={title} className="rounded-xl bg-slate-50 p-4"><p className="text-xs text-slate-500">{title}</p><p className="mt-1 text-xl font-semibold tabular-nums text-slate-900">{money(value)}</p></div>)}</div>
            </Card>
            {(validation.errors?.length > 0 || validation.warnings?.length > 0) && <Card className="space-y-2 p-5 text-sm">
                {validation.errors?.map((message) => <p key={message} className="text-rose-700">⚠ {message}</p>)}
                {validation.warnings?.map((message) => <p key={message} className="text-amber-700">• {message}</p>)}</Card>}
            <ListPanel api={api} endpoint={`payroll-runs/${runId}/items`} refreshKey={dlg.refreshKey} searchLabel="Search name or employee ID…" emptyTitle="Nothing calculated yet" emptyDescription="Calculate the payroll to see each employee's pay."
                columns={[
                    { label: 'Employee', className: '', render: nameCell },
                    { label: 'Days', render: (row) => <>{num(row.payable_days)} / {row.calendar_days}<span className={SUB}>{row.lop_days > 0 ? `LOP ${num(row.lop_days)}` : 'No LOP'}</span></> },
                    { label: 'Gross', render: (row) => money(row.gross) },
                    { label: 'Deductions', render: (row) => money(row.total_deductions) },
                    { label: 'Net pay', className: 'font-semibold text-slate-900', render: (row) => <>{money(row.net)}{row.manual_adjustment !== 0 && <span className={SUB}>Corrected {num(row.manual_adjustment)}: {row.adjustment_reason}</span>}</> },
                    { label: 'Notes', render: (row) => (row.warnings?.length ? <span className="text-xs text-amber-700">{row.warnings.join(' ')}</span> : '—') },
                ]}
                rowActions={(row) => [
                    { icon: 'eye', label: 'Breakdown', run: () => setDetail(row) },
                    can('update') && ['calculated', 'validated', 'hr_review'].includes(status) && { icon: 'edit', label: 'Correct net pay', run: () => dlg.showForm({ title: `Correct net pay · ${row.employee?.full_name}`, fields: [{ name: 'amount', label: 'Correction (+ / −)', type: 'number', required: true, step: '0.01' }, { name: 'reason', label: 'Reason', required: true, maxLength: 255, wide: true }], initial: { amount: row.manual_adjustment, reason: row.adjustment_reason ?? '' }, saveLabel: 'Apply', message: 'Correction applied; the run needs validating again.', submit: (payload) => send(api, `payroll-items/${row.id}/adjust`, 'PATCH', payload).then(load) }) },
                ].filter(Boolean)} />
        </>}
        {detail && <Breakdown row={detail} period={run?.period} onClose={() => setDetail(null)} />}
    </div>;
}

function Runs({ api, permissions, dlg, onOpen }) {
    return <ListPanel api={api} endpoint="payroll-runs" refreshKey={dlg.refreshKey} statuses={['draft', 'calculated', 'validated', 'hr_review', 'approved', 'processed', 'locked']} searchable={false} emptyTitle="No payroll runs" emptyDescription="Create a run for a month that has ended to prepare payroll."
        toolbar={permissions.includes('hrms.payroll.create') && <Button onClick={() => dlg.showForm({ title: 'New payroll run', fields: [{ name: 'company_id', label: 'Company', type: 'select', required: true, lookup: company, placeholder: 'Select a company' }, { name: 'period', label: 'Payroll month', type: 'month', required: true }, { name: 'note', label: 'Note', maxLength: 255, wide: true }], saveLabel: 'Create', message: 'Payroll run created.', submit: (payload) => post(api, 'payroll-runs', payload) })}><Icon name="plus" size={16} />New run</Button>}
        columns={[
            { label: 'Period', className: '', render: (row) => <button type="button" className={`${STRONG} text-left hover:underline`} onClick={() => onOpen(row.id)}>{row.period}<span className={SUB}>{row.company?.name}</span></button> },
            { label: 'Status', render: (row) => <StatusPill status={row.status} /> },
            { label: 'Employees', render: (row) => row.employee_count },
            { label: 'Net pay', render: (row) => money(row.total_net) },
            { label: 'Employer cost', render: (row) => money(row.total_employer_cost) },
        ]}
        rowActions={(row) => [
            { icon: 'eye', label: `Open ${row.period}`, run: () => onOpen(row.id) },
            permissions.includes('hrms.payroll.update') && row.status === 'draft' && { icon: 'trash', tone: 'danger', label: 'Delete run', run: () => dlg.showConfirm({ title: 'Delete payroll run', description: `Delete the draft run for ${row.period}?`, danger: true, confirmLabel: 'Delete', message: 'Payroll run deleted.', run: () => send(api, `payroll-runs/${row.id}`, 'DELETE') }) },
        ].filter(Boolean)} />;
}

function Payslips({ api, permissions, dlg }) {
    const hr = permissions.includes('hrms.payroll.view') || permissions.includes('hrms.salary.view');
    return <ListPanel api={api} endpoint="payslips" refreshKey={dlg.refreshKey} extraParams={hr ? {} : { mine: 1 }} searchable={false} emptyTitle="No payslips" emptyDescription="Payslips appear here once a payroll run has been processed."
        columns={[
            { label: 'Payslip', className: '', render: (row) => <><span className={STRONG}>{row.number}</span><span className={SUB}>{row.period}</span></> },
            ...(hr ? [{ label: 'Employee', render: nameCell }] : []),
            { label: 'Gross', render: (row) => money(row.gross) },
            { label: 'Deductions', render: (row) => money(row.total_deductions) },
            { label: 'Net pay', className: 'font-semibold text-slate-900', render: (row) => money(row.net) },
        ]}
        rowActions={(row) => (permissions.includes('hrms.payslips.download') ? [{ label: 'Download', run: () => saveFile(api, `${HRMS_API}/payslips/${row.id}/download`, `${row.number}.pdf`).catch((exception) => dlg.setError(exception.message)) }] : [])} />;
}

/** Payroll: runs and their approval workflow, salary structures, statutory rules, adjustments and payslips. */
export default function PayrollPage({ api, permissions }) {
    const [tab, setTab] = useState(permissions.includes('hrms.payroll.view') ? 'Payroll Runs' : 'Payslips');
    const [runId, setRunId] = useState(null);
    const dlg = useDialogs();
    const has = (code) => permissions.includes(`hrms.${code}`);
    const tabs = [has('payroll.view') && 'Payroll Runs', has('salary.view') && 'Salary Structures', has('salary.view') && 'Components', has('salary.view') && 'Statutory Rules', (has('salary.view') || has('payroll.view')) && 'Adjustments & Advances', has('payslips.view') && 'Payslips'].filter(Boolean);
    const active = tabs.includes(tab) ? tab : tabs[0];
    const panels = {
        'Payroll Runs': runId ? <RunDetail api={api} permissions={permissions} runId={runId} onBack={() => setRunId(null)} dlg={dlg} /> : <Runs api={api} permissions={permissions} dlg={dlg} onOpen={setRunId} />,
        'Salary Structures': <Salaries api={api} permissions={permissions} dlg={dlg} />,
        Components: <ResourceManager api={api} permissions={permissions} config={componentConfig} />,
        'Statutory Rules': <div className="space-y-4">
            <Alert tone="warning">Rates and thresholds are not built in. Enter the figures currently notified for your company, and add a new rule with a later effective date when they change.</Alert>
            <ResourceManager api={api} permissions={permissions} config={policyConfig} />
            <Card className="p-5"><h3 className="text-sm font-semibold text-slate-800">Settings shape for each rule</h3><ul className="mt-2 space-y-1 text-xs text-slate-600">{RULE_HELP.map(([name, shape]) => <li key={name}><span className="font-medium">{name}:</span> <code>{shape}</code></li>)}</ul></Card></div>,
        'Adjustments & Advances': <Adjustments api={api} permissions={permissions} dlg={dlg} />,
        Payslips: <Payslips api={api} permissions={permissions} dlg={dlg} />,
    };

    return <section className="space-y-5">
        <PageHeader breadcrumb={`HRMS / Payroll / ${active}`} title="Payroll" description="Prepare, approve and process monthly payroll, and manage salary structures and payslips." />
        {dlg.notice && <Alert tone="success">{dlg.notice}</Alert>}{dlg.error && <Alert>{dlg.error}</Alert>}
        <Tabs tabs={tabs} active={active} onChange={(name) => { setTab(name); setRunId(null); }} label="Payroll sections" />
        {panels[active]}
        {dlg.render(api)}
    </section>;
}
