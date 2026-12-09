import React, { useCallback, useEffect, useState } from 'react';
import { Alert, Button, Card, EmptyState, Icon, PageHeader, Pagination, SelectField, Tabs, TextField } from '../../components/ui/index.jsx';
import ResourceManager, { HRMS_API } from './ResourceManager.jsx';
import { employeeLookup } from './recruitment/actions.jsx';
import { ListPanel, StatusPill, label, post, useDialogs } from './recruitment/shared.jsx';

const STRONG = 'font-semibold text-slate-900';
const SUB = 'mt-0.5 block text-xs text-slate-500';
const hours = (minutes) => `${Math.floor((minutes ?? 0) / 60)}h ${String((minutes ?? 0) % 60).padStart(2, '0')}m`;
const company = { endpoint: 'companies', label: (row) => `${row.name} (${row.code})` };
const shiftLookup = { endpoint: 'shifts', label: (row) => `${row.name} (${row.start_time}–${row.end_time})` };
const departmentLookup = { endpoint: 'departments', label: (row) => row.name };
const nameCell = (row) => <><span className={STRONG}>{row.employee?.full_name}</span><span className={SUB}>{row.employee?.employee_code}{row.employee?.department ? ` · ${row.employee.department}` : ''}</span></>;
const shiftCell = (shift) => (shift ? <>{shift.name}<span className={SUB}>{shift.start_time} – {shift.end_time}</span></> : '—');
const period = (row) => `${row.effective_from} → ${row.effective_to ?? 'ongoing'}`;

const shiftConfig = {
    title: 'Shifts', singular: 'Shift', endpoint: 'shifts', permission: 'shifts', emptyDescription: 'Define working hours, grace period and weekly offs.', defaults: { grace_minutes: 10, break_minutes: 60, full_day_minutes: 480, half_day_minutes: 240, overtime_after_minutes: 30, weekly_offs: [0], is_default: false },
    filters: [{ name: 'company_id', label: 'Company', lookup: company }],
    columns: [
        { label: 'Shift', className: '', render: (row) => <><span className={STRONG}>{row.name}</span><span className={SUB}>{row.code} · {row.company?.name}{row.is_default ? ' · default' : ''}</span></> },
        { label: 'Timing', render: (row) => `${row.start_time} – ${row.end_time}` },
        { label: 'Grace / break', render: (row) => `${row.grace_minutes} / ${row.break_minutes} min` },
        { label: 'Full / half day', render: (row) => `${hours(row.full_day_minutes)} / ${hours(row.half_day_minutes)}` },
    ],
    fields: [
        { name: 'company_id', label: 'Company', type: 'select', required: true, lookup: company, placeholder: 'Select a company' },
        { name: 'name', label: 'Shift name', required: true, maxLength: 100 },
        { name: 'code', label: 'Shift code', required: true, maxLength: 30, upper: true },
        { name: 'start_time', label: 'Start time', type: 'time', required: true },
        { name: 'end_time', label: 'End time (earlier than start = overnight)', type: 'time', required: true },
        { name: 'grace_minutes', label: 'Grace period (min)', type: 'number', min: 0 },
        { name: 'break_minutes', label: 'Break (min)', type: 'number', min: 0 },
        { name: 'full_day_minutes', label: 'Full day (min worked)', type: 'number', min: 60 },
        { name: 'half_day_minutes', label: 'Half day (min worked)', type: 'number', min: 30 },
        { name: 'overtime_after_minutes', label: 'Overtime after (min beyond full day)', type: 'number', min: 0 },
        { name: 'weekly_offs', label: 'Weekly offs', type: 'weekdays' },
        { name: 'is_default', label: 'Default shift for the company', type: 'checkbox' },
        { name: 'is_active', label: 'Active', type: 'checkbox' },
    ],
};


const assignFields = [
    { name: 'shift_id', label: 'Shift', type: 'select', required: true, lookup: shiftLookup },
    { name: 'department_id', label: 'Department (assigns every active employee in it)', type: 'select', lookup: departmentLookup },
    { name: 'employee_id', label: 'Or a single employee', type: 'select', lookup: employeeLookup },
    { name: 'effective_from', label: 'From', type: 'date', required: true },
    { name: 'effective_to', label: 'Until (blank = ongoing)', type: 'date' },
];
const rosterFields = [
    { name: 'employee_id', label: 'Employee', type: 'select', lookup: employeeLookup },
    { name: 'department_id', label: 'Or a whole department', type: 'select', lookup: departmentLookup },
    { name: 'from_date', label: 'From', type: 'date', required: true },
    { name: 'to_date', label: 'To', type: 'date', required: true },
    { name: 'shift_id', label: 'Shift (blank = day off)', type: 'select', lookup: shiftLookup, placeholder: 'Day off' },
    { name: 'note', label: 'Note', maxLength: 255, wide: true },
];
const requestFields = [
    { name: 'to_shift_id', label: 'Shift you want', type: 'select', required: true, lookup: shiftLookup },
    { name: 'effective_from', label: 'From', type: 'date', required: true },
    { name: 'effective_to', label: 'Until (blank = ongoing)', type: 'date' },
    { name: 'reason', label: 'Reason', type: 'textarea', required: true, maxLength: 500, wide: true },
];

function Assignments({ api, permissions, dlg }) {
    const [current, setCurrent] = useState('');
    const can = permissions.includes('hrms.shifts.update');
    return <ListPanel api={api} endpoint="shift-assignments" refreshKey={dlg.refreshKey} extraParams={{ current }} searchable={false} emptyTitle="No assignments" emptyDescription="Assign a shift to an employee or a whole department."
        filters={<SelectField aria-label="Show" value={current} onChange={(event) => setCurrent(event.target.value)}><option value="">Show: All history</option><option value="1">Current only</option></SelectField>}
        toolbar={can && <Button onClick={() => dlg.showForm({ title: 'Assign shift', fields: assignFields, saveLabel: 'Assign', message: 'Shift assigned.', submit: (payload) => {
            const { employee_id: employeeId, ...rest } = payload;
            return employeeId ? post(api, 'shift-assignments', { ...rest, employee_id: employeeId }) : post(api, 'shift-assignments/bulk', rest);
        } })}><Icon name="plus" size={16} />Assign shift</Button>}
        columns={[
            { label: 'Employee', className: '', render: nameCell },
            { label: 'Shift', render: (row) => shiftCell(row.shift) },
            { label: 'Period', render: period },
            { label: 'Source', render: (row) => label(row.source) },
        ]}
        rowActions={(row) => (can && new Date(row.effective_from) > new Date() ? [{ icon: 'trash', tone: 'danger', label: 'Delete assignment', run: () => dlg.showConfirm({ title: 'Delete assignment', description: `Delete the future assignment for ${row.employee?.full_name}?`, confirmLabel: 'Delete', message: 'Assignment deleted.', run: () => api.request(`${HRMS_API}/shift-assignments/${row.id}`, { method: 'DELETE' }) })}] : [])} />;
}

function Roster({ api, permissions, dlg }) {
    const [status, setStatus] = useState('');
    const has = (code) => permissions.includes(`hrms.rosters.${code}`);
    return <ListPanel api={api} endpoint="rosters" refreshKey={dlg.refreshKey} extraParams={{ status }} statuses={['pending', 'approved', 'rejected']} searchable={false} emptyTitle="No roster entries" emptyDescription="Roster entries override the regular shift for specific days."
        toolbar={has('create') && <Button onClick={() => dlg.showForm({ title: 'Create roster', fields: rosterFields, saveLabel: 'Save roster', message: 'Roster saved.', submit: (payload) => {
            const { employee_id: employeeId, shift_id: shiftId, ...rest } = payload;
            return post(api, 'rosters/bulk', { ...rest, ...(employeeId ? { employee_ids: [employeeId] } : {}), ...(shiftId ? { shift_id: shiftId } : { is_off: true }) });
        } })}><Icon name="plus" size={16} />Create roster</Button>}
        columns={[
            { label: 'Employee', className: '', render: nameCell },
            { label: 'Date', render: (row) => row.roster_date },
            { label: 'Shift', render: (row) => (row.is_off ? 'Day off' : shiftCell(row.shift)) },
            { label: 'Status', render: (row) => <><StatusPill status={row.status} />{row.note && <span className={SUB}>{row.note}</span>}</> },
        ]}
        rowActions={(row) => [
            has('approve') && row.status === 'pending' && { label: 'Approve', run: () => dlg.showNote({ title: 'Approve roster', confirmLabel: 'Approve', message: 'Roster approved.', run: (note) => post(api, `rosters/${row.id}/approve`, { note }) }) },
            has('approve') && row.status === 'pending' && { label: 'Reject', tone: 'danger', run: () => dlg.showNote({ title: 'Reject roster', noteRequired: true, danger: true, confirmLabel: 'Reject', message: 'Roster rejected.', run: (note) => post(api, `rosters/${row.id}/reject`, { note }) }) },
            has('delete') && new Date(row.roster_date) >= new Date(new Date().toDateString()) && { icon: 'trash', tone: 'danger', label: 'Delete roster entry', run: () => dlg.showConfirm({ title: 'Delete roster entry', description: `Delete ${row.roster_date} for ${row.employee?.full_name}?`, confirmLabel: 'Delete', message: 'Roster entry deleted.', run: () => api.request(`${HRMS_API}/rosters/${row.id}`, { method: 'DELETE' }) }) },
        ].filter(Boolean)} />;
}

function Requests({ api, permissions, dlg }) {
    const has = (code) => permissions.includes(`hrms.shift-requests.${code}`);
    return <ListPanel api={api} endpoint="shift-requests" refreshKey={dlg.refreshKey} statuses={['pending', 'approved', 'rejected', 'cancelled']} searchable={false} emptyTitle="No shift change requests" emptyDescription="Employees can ask for a different shift for a period."
        toolbar={has('create') && <Button onClick={() => dlg.showForm({ title: 'Request shift change', fields: requestFields, saveLabel: 'Send request', message: 'Shift change request sent.', submit: (payload) => post(api, 'shift-requests', payload) })}><Icon name="plus" size={16} />Request change</Button>}
        columns={[
            { label: 'Employee', className: '', render: nameCell },
            { label: 'Change', render: (row) => <>{row.from_shift?.name ?? '—'} → <span className={STRONG}>{row.to_shift?.name}</span><span className={SUB}>{period(row)}</span></> },
            { label: 'Reason', render: (row) => <>{row.reason}{row.decision_note && <span className={SUB}>Decision: {row.decision_note}</span>}</> },
            { label: 'Status', render: (row) => <StatusPill status={row.status} /> },
        ]}
        rowActions={(row) => (row.status !== 'pending' ? [] : [
            has('approve') && { label: 'Approve', run: () => dlg.showNote({ title: `Approve shift change · ${row.employee?.full_name}`, confirmLabel: 'Approve', message: 'Request approved and shift assigned.', run: (note) => post(api, `shift-requests/${row.id}/approve`, { note }) }) },
            has('reject') && { label: 'Reject', tone: 'danger', run: () => dlg.showNote({ title: 'Reject shift change', noteRequired: true, danger: true, confirmLabel: 'Reject', message: 'Request rejected.', run: (note) => post(api, `shift-requests/${row.id}/reject`, { note }) }) },
            has('create') && { label: 'Cancel', tone: 'danger', run: () => dlg.showConfirm({ title: 'Cancel request', description: 'Cancel this shift change request?', confirmLabel: 'Cancel request', message: 'Request cancelled.', run: () => post(api, `shift-requests/${row.id}/cancel`, {}) }) },
        ].filter(Boolean))} />;
}

function ShiftCalendar({ api }) {
    const [month, setMonth] = useState(new Date().toISOString().slice(0, 7));
    const [page, setPage] = useState(1);
    const [result, setResult] = useState(null);
    const [error, setError] = useState('');
    useEffect(() => {
        api.request(`${HRMS_API}/shift-calendar?month=${month}&page=${page}&per_page=15`).then((response) => { setResult(response); setError(''); }).catch((exception) => setError(exception.message));
    }, [api, month, page]);
    const dates = result?.data[0] ? Object.keys(result.data[0].days) : [];
    const cell = (day) => {
        if (day.off) return <span className="rounded bg-slate-100 px-1.5 py-0.5 text-slate-500">OFF</span>;
        const tone = day.source === 'roster' ? 'bg-amber-100 text-amber-800' : day.source === 'assignment' ? 'bg-brand-50 text-brand-700' : 'bg-emerald-50 text-emerald-700';
        return <span className={`rounded px-1.5 py-0.5 ${tone}`} title={day.shift ? `${day.shift.name} ${day.shift.start_time}–${day.shift.end_time}` : ''}>{day.shift?.code ?? '—'}</span>;
    };
    return <div className="space-y-4">
        <div className="flex flex-wrap items-center gap-3"><TextField aria-label="Month" type="month" value={month} onChange={(event) => { if (event.target.value) { setMonth(event.target.value); setPage(1); } }} />
            <p className="text-xs text-slate-500"><span className="rounded bg-emerald-50 px-1.5 py-0.5 text-emerald-700">Default</span> <span className="rounded bg-brand-50 px-1.5 py-0.5 text-brand-700">Assigned</span> <span className="rounded bg-amber-100 px-1.5 py-0.5 text-amber-800">Roster</span> <span className="rounded bg-slate-100 px-1.5 py-0.5 text-slate-500">Off</span></p></div>
        {error && <Alert tone="warning">{error}</Alert>}
        {result && (result.data.length ? <Card className="overflow-x-auto">
            <table className="min-w-full text-xs"><thead><tr className="border-b border-slate-100 text-left text-slate-500"><th className="sticky left-0 bg-white px-4 py-2 font-medium">Employee</th>{dates.map((date) => <th key={date} className="px-1.5 py-2 text-center font-medium">{Number(date.slice(8))}</th>)}</tr></thead>
                <tbody>{result.data.map((row) => <tr key={row.id} className="border-b border-slate-50"><td className="sticky left-0 whitespace-nowrap bg-white px-4 py-2">{nameCell(row)}</td>{dates.map((date) => <td key={date} className="px-1 py-2 text-center">{cell(row.days[date])}</td>)}</tr>)}</tbody></table>
            <Pagination page={result.meta.current_page} lastPage={result.meta.last_page} total={result.meta.total} perPage={result.meta.per_page} count={result.data.length} onPageChange={setPage} />
        </Card> : <EmptyState title="No employees" description="No employees are visible to you for this month." />)}
    </div>;
}

/** Shift & Roster: shift master, assignments, rosters, calendar and change requests. */
export default function ShiftsPage({ api, permissions }) {
    const [tab, setTab] = useState('Shift Calendar');
    const dlg = useDialogs();
    const has = (code) => permissions.includes(`hrms.${code}`);
    const tabs = ['Shift Calendar', has('shifts.view') && 'Shifts', has('shifts.view') && 'Assignments', has('rosters.view') && 'Roster', has('shift-requests.view') && 'Change Requests'].filter(Boolean);
    const active = tabs.includes(tab) ? tab : tabs[0];
    const panels = {
        'Shift Calendar': <ShiftCalendar api={api} />,
        Shifts: <ResourceManager api={api} permissions={permissions} config={shiftConfig} />,
        Assignments: <Assignments api={api} permissions={permissions} dlg={dlg} />,
        Roster: <Roster api={api} permissions={permissions} dlg={dlg} />,
        'Change Requests': <Requests api={api} permissions={permissions} dlg={dlg} />,
    };

    return <section className="space-y-5">
        <PageHeader breadcrumb={`HRMS / Shift & Roster / ${active}`} title="Shift & Roster" description="Shifts, employee and department assignments, rosters, calendar and change requests." />
        {dlg.notice && <Alert tone="success">{dlg.notice}</Alert>}{dlg.error && <Alert>{dlg.error}</Alert>}
        <Tabs tabs={tabs} active={active} onChange={setTab} label="Shift sections" />
        {panels[active]}
        {dlg.render(api)}
    </section>;
}
