import React, { useCallback, useEffect, useState } from 'react';
import { Alert, Badge, Button, Card, EmptyState, Icon, PageHeader, SelectField, Tabs, TextField } from '../../components/ui/index.jsx';
import ResourceManager, { HRMS_API, useLookup } from './ResourceManager.jsx';
import { saveFile } from './employees/shared.jsx';
import { employeeLookup } from './recruitment/actions.jsx';
import { ListPanel, StatusPill, label, post, useDialogs } from './recruitment/shared.jsx';

const STRONG = 'font-semibold text-slate-900';
const SUB = 'mt-0.5 block text-xs text-slate-500';
const company = { endpoint: 'companies', label: (row) => `${row.name} (${row.code})` };
const typeLookup = { endpoint: 'leave-types', label: (row) => `${row.name} (${row.code})` };
const days = (value) => `${value} day${Number(value) === 1 ? '' : 's'}`;
const range = (row) => (row.from_date === row.to_date ? row.from_date : `${row.from_date} → ${row.to_date}`);
const nameCell = (row) => <><span className={STRONG}>{row.employee?.full_name}</span><span className={SUB}>{row.employee?.employee_code}</span></>;

const applyFields = [
    { name: 'leave_type_id', label: 'Leave type', type: 'select', required: true, lookup: typeLookup },
    { name: 'from_date', label: 'From', type: 'date', required: true },
    { name: 'to_date', label: 'To (blank = one day)', type: 'date' },
    { name: 'half_day_session', label: 'Half day', type: 'select', choices: [{ value: 'first', label: 'First half' }, { value: 'second', label: 'Second half' }], numeric: false, placeholder: 'Full day' },
    { name: 'reason', label: 'Reason', type: 'textarea', required: true, maxLength: 500, wide: true },
];
const allocateFields = [
    { name: 'leave_type_id', label: 'Leave type', type: 'select', required: true, lookup: typeLookup },
    { name: 'year', label: 'Year', type: 'number', required: true },
    { name: 'employee_id', label: 'Employee (blank = all eligible employees)', type: 'select', lookup: employeeLookup },
    { name: 'days', label: 'Days (blank = leave type entitlement)', type: 'number', min: 0 },
];
const adjustFields = (employeeId, year) => [
    { name: 'leave_type_id', label: 'Leave type', type: 'select', required: true, lookup: typeLookup },
    { name: 'kind', label: 'Kind', type: 'select', required: true, numeric: false, choices: [{ value: 'opening', label: 'Opening balance' }, { value: 'adjustment', label: 'Adjustment (+ / −)' }] },
    { name: 'days', label: 'Days', type: 'number', required: true },
    { name: 'note', label: 'Reason', required: true, maxLength: 255, wide: true },
];

const typeConfig = {
    title: 'Leave types', singular: 'Leave type', endpoint: 'leave-types', permission: 'leave-types', emptyDescription: 'Configure casual, sick, earned and other leave types.',
    defaults: { days_per_year: 12, accrual_type: 'yearly', max_carry_forward: 0, min_notice_days: 0, is_paid: true, allow_half_day: true, count_off_days: false },
    filters: [{ name: 'company_id', label: 'Company', lookup: company }],
    columns: [
        { label: 'Leave type', className: '', render: (row) => <><span className={STRONG}>{row.name}</span><span className={SUB}>{row.code} · {row.company?.name}</span></> },
        { label: 'Entitlement', render: (row) => `${row.days_per_year} / year · ${label(row.accrual_type)}` },
        { label: 'Paid', render: (row) => (row.is_paid ? 'Paid' : 'Unpaid') },
        { label: 'Rules', render: (row) => [row.min_notice_days ? `${row.min_notice_days}d notice` : null, row.max_consecutive_days ? `max ${row.max_consecutive_days}d` : null, row.gender_restriction ? label(row.gender_restriction) : null].filter(Boolean).join(' · ') || '—' },
    ],
    fields: [
        { name: 'company_id', label: 'Company', type: 'select', required: true, lookup: company, placeholder: 'Select a company' },
        { name: 'name', label: 'Name', required: true, maxLength: 100 },
        { name: 'code', label: 'Code', required: true, maxLength: 30, upper: true },
        { name: 'days_per_year', label: 'Days per year', type: 'number', min: 0 },
        { name: 'accrual_type', label: 'Credit', type: 'select', numeric: false, choices: [{ value: 'yearly', label: 'Full amount at allocation' }, { value: 'monthly', label: 'Accrue monthly' }] },
        { name: 'max_carry_forward', label: 'Max carry forward (days)', type: 'number', min: 0 },
        { name: 'max_consecutive_days', label: 'Max consecutive days', type: 'number', min: 1 },
        { name: 'min_notice_days', label: 'Notice required (days)', type: 'number', min: 0 },
        { name: 'gender_restriction', label: 'Applicable to', type: 'select', numeric: false, placeholder: 'Everyone', choices: [{ value: 'female', label: 'Female only' }, { value: 'male', label: 'Male only' }] },
        { name: 'policy_id', label: 'Approval policy', type: 'select', lookup: { endpoint: 'leave-policies', label: (row) => row.name, params: (form) => ({ company_id: form.company_id }) }, placeholder: 'Company default' },
        { name: 'is_paid', label: 'Paid leave (balance is enforced)', type: 'checkbox' },
        { name: 'allow_half_day', label: 'Allow half days', type: 'checkbox' },
        { name: 'count_off_days', label: 'Count weekly offs and holidays inside the leave', type: 'checkbox' },
        { name: 'is_active', label: 'Active', type: 'checkbox' },
    ],
};

const policyConfig = {
    title: 'Approval policies', singular: 'Policy', endpoint: 'leave-policies', permission: 'leave-types', emptyDescription: 'Define who must approve leave and in which order.',
    defaults: { levels: 'manager,hr', is_default: false },
    filters: [{ name: 'company_id', label: 'Company', lookup: company }],
    columns: [
        { label: 'Policy', className: '', render: (row) => <><span className={STRONG}>{row.name}</span><span className={SUB}>{row.company?.name}{row.is_default ? ' · default' : ''}</span></> },
        { label: 'Approval flow', render: (row) => ['Employee', ...row.levels.map((level) => (level === 'manager' ? 'Reporting manager' : 'HR'))].join(' → ') },
    ],
    fields: [
        { name: 'company_id', label: 'Company', type: 'select', required: true, lookup: company, placeholder: 'Select a company' },
        { name: 'name', label: 'Policy name', required: true, maxLength: 100 },
        { name: 'levels', label: 'Approval flow', type: 'select', numeric: false, required: true, wide: true, choices: [{ value: 'manager,hr', label: 'Employee → Reporting manager → HR' }, { value: 'manager', label: 'Employee → Reporting manager' }, { value: 'hr', label: 'Employee → HR' }], fromApi: (levels) => (levels ?? []).join(','), toApi: (value) => String(value).split(',').filter(Boolean) },
        { name: 'is_default', label: 'Default policy for the company', type: 'checkbox' },
        { name: 'is_active', label: 'Active', type: 'checkbox' },
    ],
};

function Balances({ api, employeeId, year, dlg }) {
    const [rows, setRows] = useState(null);
    const [error, setError] = useState('');
    const load = useCallback(() => api.request(`${HRMS_API}/leave-balances?year=${year}${employeeId ? `&employee_id=${employeeId}` : ''}`).then((response) => { setRows(response.data); setError(''); }).catch((exception) => setError(exception.message)), [api, employeeId, year]);
    useEffect(() => { load(); }, [load, dlg.refreshKey]);
    if (error) return <Alert tone="warning">{error}</Alert>;
    if (!rows) return null;
    if (!rows.length) return <EmptyState title="No leave types" description="No leave types apply to this employee yet." />;
    return <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">{rows.map((row) => <Card key={row.leave_type.id} className="p-4">
        <p className="text-sm font-semibold text-slate-800">{row.leave_type.name}{!row.leave_type.is_paid && <Badge className="ml-2">Unpaid</Badge>}</p>
        <p className="mt-2 text-3xl font-semibold tabular-nums text-slate-900">{row.available}<span className="ml-1 text-sm font-normal text-slate-500">available</span></p>
        <p className="mt-1 text-xs text-slate-500">Credited {row.credited} · Used {row.used} · Pending {row.pending}</p>
    </Card>)}</div>;
}

function MyLeave({ api, permissions, dlg }) {
    const year = new Date().getFullYear();
    const can = (code) => permissions.includes(`hrms.${code}`);
    return <div className="space-y-5">
        {can('leave-balances.view') && <Balances api={api} year={year} dlg={dlg} />}
        <ListPanel api={api} endpoint="leave-applications" refreshKey={dlg.refreshKey} extraParams={{ mine: 1 }} statuses={['pending', 'approved', 'rejected', 'cancelled']} searchable={false} emptyTitle="No leave applied" emptyDescription="Apply for leave to see it here."
            toolbar={can('leave-applications.create') && <Button onClick={() => dlg.showForm({ title: 'Apply for leave', fields: applyFields, saveLabel: 'Apply', message: 'Leave application submitted.', submit: (payload) => post(api, 'leave-applications', payload) })}><Icon name="plus" size={16} />Apply for leave</Button>}
            columns={leaveColumns(false, api, dlg)}
            rowActions={(row) => [
                ...(row.status === 'pending' && can('hrms.leave-applications.create') ? [{ label: 'Attach document', run: () => dlg.showForm({ title: 'Attach a supporting document', fields: [{ name: 'file', label: 'Document (PDF, JPG or PNG, up to 5 MB)', type: 'file', accept: '.pdf,.jpg,.jpeg,.png', required: true, wide: true }], saveLabel: 'Upload', message: 'Document attached.', submit: async (payload, form) => { const body = new FormData(); body.append('file', form.file); await api.request(`${HRMS_API}/leave-applications/${row.id}/attachments`, { method: 'POST', body }); } }) }] : []),
                ...(row.status === 'pending' ? (row.attachments ?? []).map((file) => ({ label: `Remove ${file.name}`, tone: 'danger', run: () => api.request(`${HRMS_API}/leave-applications/${row.id}/attachments/${file.id}`, { method: 'DELETE' }).then(() => dlg.done('Document removed.')).catch((exception) => dlg.setError(exception.message)) })) : []),
                ...(['pending', 'approved'].includes(row.status) ? [{ label: 'Cancel', tone: 'danger', run: () => dlg.showNote({ title: 'Cancel leave', description: `Cancel ${range(row)}?`, danger: true, confirmLabel: 'Cancel leave', message: 'Leave cancelled.', run: (note) => post(api, `leave-applications/${row.id}/cancel`, { note }) }) }] : []),
            ]} />
    </div>;
}

function leaveColumns(withEmployee, api, dlg) {
    return [
        ...(withEmployee ? [{ label: 'Employee', className: '', render: nameCell }] : []),
        { label: 'Leave', className: withEmployee ? 'text-slate-600' : '', render: (row) => <><span className={STRONG}>{row.leave_type?.name}</span><span className={SUB}>{row.reason}</span></> },
        { label: 'Dates', render: (row) => <>{range(row)}<span className={SUB}>{days(row.days)}{row.half_day_session ? ` · ${row.half_day_session} half` : ''}</span></> },
        ...(api ? [{ label: 'Documents', render: (row) => (row.attachments?.length ? <span className="flex flex-col items-start">{row.attachments.map((file) => <button key={file.id} type="button" className="text-xs font-medium text-[var(--erp-primary)] hover:underline" onClick={() => saveFile(api, `${HRMS_API}/leave-applications/${row.id}/attachments/${file.id}`, file.name).catch((exception) => dlg.setError(exception.message))}>{file.name}</button>)}</span> : '—') }] : []),
        { label: 'Status', render: (row) => <><StatusPill status={row.status} />{row.pending_with && <span className={SUB}>Waiting for {row.pending_with === 'manager' ? 'reporting manager' : 'HR'}</span>}</> },
    ];
}

function Applications({ api, permissions, dlg }) {
    const [awaiting, setAwaiting] = useState('');
    const can = (code) => permissions.includes(`hrms.leave-applications.${code}`);
    return <ListPanel api={api} endpoint="leave-applications" refreshKey={dlg.refreshKey} extraParams={{ awaiting_me: awaiting }} statuses={['pending', 'approved', 'rejected', 'cancelled']} searchable={false} emptyTitle="No leave applications" emptyDescription="Applications from your team appear here."
        filters={<SelectField aria-label="Queue" value={awaiting} onChange={(event) => setAwaiting(event.target.value)}><option value="">Queue: All</option><option value="1">Awaiting my approval</option></SelectField>}
        toolbar={can('update') && <Button onClick={() => dlg.showForm({ title: 'Apply leave on behalf', fields: [{ name: 'employee_id', label: 'Employee', type: 'select', required: true, lookup: employeeLookup }, ...applyFields], saveLabel: 'Apply', message: 'Leave application submitted.', submit: (payload) => post(api, 'leave-applications', payload) })}><Icon name="plus" size={16} />Apply on behalf</Button>}
        columns={leaveColumns(true, api, dlg)}
        rowActions={(row) => (row.status === 'pending' ? [
            can('approve') && { label: 'Approve', run: () => dlg.showNote({ title: `Approve leave · ${row.employee?.full_name}`, confirmLabel: 'Approve', message: 'Approval recorded.', run: (note) => post(api, `leave-applications/${row.id}/approve`, { note }) }) },
            can('reject') && { label: 'Reject', tone: 'danger', run: () => dlg.showNote({ title: `Reject leave · ${row.employee?.full_name}`, noteRequired: true, danger: true, confirmLabel: 'Reject', message: 'Leave rejected.', run: (note) => post(api, `leave-applications/${row.id}/reject`, { note }) }) },
        ] : []).concat(['pending', 'approved'].includes(row.status) && can('update') ? [{ label: 'Cancel', tone: 'danger', run: () => dlg.showNote({ title: 'Cancel leave', danger: true, confirmLabel: 'Cancel leave', message: 'Leave cancelled.', run: (note) => post(api, `leave-applications/${row.id}/cancel`, { note }) }) }] : []).filter(Boolean)} />;
}

function BalanceAdmin({ api, permissions, dlg }) {
    const [employeeId, setEmployeeId] = useState('');
    const [year, setYear] = useState(new Date().getFullYear());
    const [ledger, setLedger] = useState([]);
    const employees = useLookup(api, employeeLookup);
    const manage = permissions.includes('hrms.leave-balances.manage');

    useEffect(() => {
        if (!employeeId) { setLedger([]); return; }
        api.request(`${HRMS_API}/leave-balances/transactions?employee_id=${employeeId}&year=${year}`).then((response) => setLedger(response.data)).catch(() => setLedger([]));
    }, [api, employeeId, year, dlg.refreshKey]);

    return <div className="space-y-5">
        <div className="flex flex-wrap items-end gap-3">
            <SelectField aria-label="Employee" value={employeeId} onChange={(event) => setEmployeeId(event.target.value)}><option value="">Select an employee</option>{employees.map((option) => <option key={option.value} value={option.value}>{option.label}</option>)}</SelectField>
            <TextField aria-label="Year" type="number" value={year} onChange={(event) => setYear(Number(event.target.value) || new Date().getFullYear())} />
            {manage && <><Button onClick={() => dlg.showForm({ title: 'Allocate leave', fields: allocateFields, initial: { year, employee_id: employeeId }, saveLabel: 'Allocate', message: 'Leave allocated.', submit: (payload) => post(api, 'leave-balances/allocate', payload) })}>Allocate leave</Button>
                {employeeId && <Button variant="secondary" onClick={() => dlg.showForm({ title: 'Opening balance / adjustment', fields: adjustFields(employeeId, year), saveLabel: 'Save', message: 'Balance updated.', submit: (payload) => post(api, 'leave-balances/adjust', { ...payload, employee_id: Number(employeeId), year }) })}>Adjust balance</Button>}</>}
        </div>
        {employeeId ? <><Balances api={api} employeeId={employeeId} year={year} dlg={dlg} />
            <Card className="p-5"><h2 className="text-base font-semibold text-slate-900">Ledger</h2>{ledger.length ? <ul className="mt-3 divide-y divide-slate-100 text-sm">{ledger.map((row) => <li key={row.id} className="flex items-center justify-between py-2"><span><span className="font-medium text-slate-800">{row.leave_type?.name}</span> · {label(row.type)}<span className={SUB}>{row.note}</span></span><span className={`font-semibold tabular-nums ${row.days < 0 ? 'text-rose-700' : 'text-emerald-700'}`}>{row.days > 0 ? '+' : ''}{row.days}</span></li>)}</ul> : <p className="mt-3 text-sm text-slate-500">No transactions for {year}.</p>}</Card></>
            : <EmptyState title="Select an employee" description="Pick an employee to see balances and the leave ledger." />}
    </div>;
}

function LeaveCalendar({ api }) {
    const [month, setMonth] = useState(new Date().toISOString().slice(0, 7));
    const [data, setData] = useState({ applications: [], holidays: [] });
    useEffect(() => { api.request(`${HRMS_API}/leave-applications/calendar?month=${month}`).then((response) => setData(response.data)).catch(() => {}); }, [api, month]);
    const events = [...data.holidays.map((holiday) => ({ key: `h${holiday.id}`, date: holiday.holiday_date, title: holiday.name, tone: 'brand', text: 'Holiday' })),
        ...data.applications.map((application) => ({ key: `a${application.id}`, date: application.from_date, title: `${application.employee.full_name} · ${application.leave_type.name}`, tone: application.status === 'approved' ? 'success' : 'warning', text: `${range(application)} · ${days(application.days)}${application.status === 'pending' ? ' · pending' : ''}` }))]
        .sort((a, b) => a.date.localeCompare(b.date));
    return <div className="space-y-4"><TextField aria-label="Month" type="month" value={month} onChange={(event) => event.target.value && setMonth(event.target.value)} />
        {events.length ? <Card className="divide-y divide-slate-100">{events.map((event) => <div key={event.key} className="flex items-center justify-between gap-3 px-5 py-3 text-sm"><span><span className={STRONG}>{event.title}</span><span className={SUB}>{event.text}</span></span><Badge tone={event.tone}>{event.date}</Badge></div>)}</Card>
            : <EmptyState title="Nothing this month" description="No leave or holidays fall in this month." />}</div>;
}

/** Leave: balances, applications, approvals, team calendar, leave types and approval policies. */
export default function LeavePage({ api, permissions }) {
    const [tab, setTab] = useState('My Leave');
    const dlg = useDialogs();
    const has = (code) => permissions.includes(`hrms.${code}`);
    const tabs = ['My Leave', 'Applications', has('leave-balances.manage') && 'Balances', 'Calendar', has('leave-types.view') && 'Leave Types', has('leave-types.view') && 'Policies'].filter(Boolean);
    const active = tabs.includes(tab) ? tab : tabs[0];
    const panels = {
        'My Leave': <MyLeave api={api} permissions={permissions} dlg={dlg} />,
        Applications: <Applications api={api} permissions={permissions} dlg={dlg} />,
        Balances: <BalanceAdmin api={api} permissions={permissions} dlg={dlg} />,
        Calendar: <LeaveCalendar api={api} />,
        'Leave Types': <ResourceManager api={api} permissions={permissions} config={typeConfig} />,
        Policies: <ResourceManager api={api} permissions={permissions} config={policyConfig} />,
    };

    return <section className="space-y-5">
        <PageHeader breadcrumb={`HRMS / Leave / ${active}`} title="Leave" description="Balances, applications, approvals, team calendar and leave configuration." />
        {dlg.notice && <Alert tone="success">{dlg.notice}</Alert>}{dlg.error && <Alert>{dlg.error}</Alert>}
        <Tabs tabs={tabs} active={active} onChange={setTab} label="Leave sections" />
        {panels[active]}
        {dlg.render(api)}
    </section>;
}
