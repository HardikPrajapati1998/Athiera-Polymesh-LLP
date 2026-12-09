import React, { useCallback, useEffect, useState } from 'react';
import { Alert, Badge, Button, Card, Icon, Modal, PageHeader, SelectField, Tabs, TextField } from '../../components/ui/index.jsx';
import ResourceManager, { HRMS_API } from './ResourceManager.jsx';
import { saveFile } from './employees/shared.jsx';
import { employeeLookup } from './recruitment/actions.jsx';
import { ListPanel, StatusPill, label, post, send, useDialogs, when } from './recruitment/shared.jsx';

const STRONG = 'font-semibold text-slate-900';
const SUB = 'mt-0.5 block text-xs text-slate-500';
const hours = (minutes) => `${Math.floor((minutes ?? 0) / 60)}h ${String((minutes ?? 0) % 60).padStart(2, '0')}m`;
const clock = (value) => (value ? new Date(value).toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' }) : '—');
const localInput = (value) => (value ? String(value).slice(0, 16) : '');
const company = { endpoint: 'companies', label: (row) => `${row.name} (${row.code})` };
const branch = { endpoint: 'branches', label: (row) => `${row.name} (${row.code})`, params: (form) => ({ company_id: form.company_id }) };

const nameCell = (row) => <><span className={STRONG}>{row.employee?.full_name}</span><span className={SUB}>{row.employee?.employee_code}</span></>;

const manualFields = [
    { name: 'employee_id', label: 'Employee', type: 'select', required: true, lookup: employeeLookup },
    { name: 'attendance_date', label: 'Date', type: 'date', required: true },
    { name: 'check_in_at', label: 'Check-in', type: 'datetime-local', required: true },
    { name: 'check_out_at', label: 'Check-out', type: 'datetime-local' },
    { name: 'remarks', label: 'Remarks', maxLength: 255, wide: true },
];
const editFields = manualFields.filter((field) => field.name !== 'employee_id' && field.name !== 'attendance_date');
const correctionFields = [
    { name: 'attendance_date', label: 'Date', type: 'date', required: true },
    { name: 'requested_check_in', label: 'Correct check-in', type: 'datetime-local', required: true },
    { name: 'requested_check_out', label: 'Correct check-out', type: 'datetime-local' },
    { name: 'reason', label: 'Reason', type: 'textarea', required: true, maxLength: 500, wide: true },
];

const holidayConfig = {
    title: 'Holidays', singular: 'Holiday', endpoint: 'holidays', permission: 'holidays', emptyDescription: 'Add the company holiday calendar.', defaults: { type: 'public' },
    filters: [{ name: 'company_id', label: 'Company', lookup: company }],
    columns: [
        { label: 'Holiday', className: '', render: (row) => <><span className={STRONG}>{row.name}</span><span className={SUB}>{row.company?.name}{row.branch ? ` · ${row.branch.name}` : ' · all branches'}</span></> },
        { label: 'Date', render: (row) => row.holiday_date },
        { label: 'Type', render: (row) => label(row.type) },
    ],
    fields: [
        { name: 'company_id', label: 'Company', type: 'select', required: true, lookup: company, placeholder: 'Select a company' },
        { name: 'branch_id', label: 'Branch (blank = all branches)', type: 'select', lookup: branch },
        { name: 'name', label: 'Holiday name', required: true, maxLength: 150 },
        { name: 'holiday_date', label: 'Date', type: 'date', required: true },
        { name: 'type', label: 'Type', type: 'select', choices: [{ value: 'public', label: 'Public' }, { value: 'restricted', label: 'Restricted' }, { value: 'company', label: 'Company' }] },
        { name: 'description', label: 'Description', maxLength: 255, wide: true },
        { name: 'is_active', label: 'Active', type: 'checkbox' },
    ],
};

function MyAttendance({ api, permissions, dlg }) {
    const [today, setToday] = useState(null);
    const [month, setMonth] = useState(new Date().toISOString().slice(0, 7));
    const [days, setDays] = useState([]);
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState('');
    const [now, setNow] = useState(new Date());
    const canCorrect = permissions.includes('hrms.attendance-corrections.create');

    const load = useCallback(async () => {
        try {
            const state = await api.request(`${HRMS_API}/attendance/today`);
            setToday(state.data);
            if (state.data.employee_id) {
                const summary = await api.request(`${HRMS_API}/attendance/summary?month=${month}&employee_id=${state.data.employee_id}`);
                setDays(summary.data?.[0]?.days ?? []);
            }
            setError('');
        } catch (exception) { setError(exception.message); }
    }, [api, month]);

    useEffect(() => { load(); }, [load, dlg.refreshKey]);
    useEffect(() => { const timer = setInterval(() => setNow(new Date()), 30000); return () => clearInterval(timer); }, []);

    async function punch(action) {
        setBusy(true);
        try { await post(api, `attendance/${action}`); await load(); } catch (exception) { setError(exception.errors ? Object.values(exception.errors).flat()[0] : exception.message); } finally { setBusy(false); }
    }

    if (!today) return <Alert tone="info">{error || 'Loading…'}</Alert>;
    if (!today.linked) return <Alert tone="warning">Your login is not linked to an employee record, so you cannot mark attendance. Ask HR to link it.</Alert>;
    const record = today.record;
    const open = record && !record.check_out_at;

    return <div className="space-y-5">
        {error && <Alert>{error}</Alert>}
        <Card className="flex flex-wrap items-center justify-between gap-4 p-6">
            <div><p className="text-3xl font-semibold tabular-nums text-slate-900">{now.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' })}</p>
                <p className="mt-1 text-sm text-slate-500">{now.toLocaleDateString([], { dateStyle: 'full' })}{today.shift && ` · Shift ${today.shift.name} (${String(today.shift.start_time).slice(0, 5)}–${String(today.shift.end_time).slice(0, 5)})`}</p>
                {record && <p className="mt-2 text-sm text-slate-700">In {clock(record.check_in_at)}{record.check_out_at && ` · Out ${clock(record.check_out_at)} · ${hours(record.worked_minutes)} worked`} <StatusPill status={record.status} /></p>}</div>
            <div className="flex gap-2"><Button disabled={busy || open || (record && record.attendance_date === new Date().toISOString().slice(0, 10))} onClick={() => punch('check-in')}>Check in</Button><Button variant="secondary" disabled={busy || !open} onClick={() => punch('check-out')}>Check out</Button></div>
        </Card>
        <div className="flex items-center justify-between"><h2 className="text-base font-semibold text-slate-900">My month</h2><TextField aria-label="Month" type="month" value={month} onChange={(event) => setMonth(event.target.value)} /></div>
        <div className="grid gap-2 sm:grid-cols-2 lg:grid-cols-4">{days.map((day) => <div key={day.date} className="rounded-xl border border-slate-200 bg-white p-3 text-sm">
            <div className="flex items-center justify-between"><span className="font-semibold text-slate-800">{new Date(`${day.date}T00:00`).toLocaleDateString([], { day: '2-digit', month: 'short', weekday: 'short' })}</span><StatusPill status={day.status} /></div>
            <p className="mt-1 text-xs text-slate-500">{day.holiday ?? (day.check_in_at ? `${clock(day.check_in_at)} – ${clock(day.check_out_at)} · ${hours(day.worked_minutes)}` : label(day.day_type))}{day.late_minutes > 0 && ` · late ${day.late_minutes}m`}</p>
            {canCorrect && ['absent', 'incomplete', 'half_day'].includes(day.status) && <button type="button" className="mt-2 text-xs font-semibold text-indigo-700 hover:underline" onClick={() => dlg.showForm({ title: 'Request attendance correction', fields: correctionFields, initial: { attendance_date: day.date, requested_check_in: `${day.date}T09:00`, requested_check_out: `${day.date}T18:00` }, saveLabel: 'Send request', message: 'Correction request sent.', submit: (payload) => post(api, 'attendance-corrections', payload) })}>Request correction</button>}
        </div>)}</div>
    </div>;
}

function Logs({ api, row, onClose }) {
    const [logs, setLogs] = useState(null);
    useEffect(() => { api.request(`${HRMS_API}/attendance/${row.id}/logs`).then((response) => setLogs(response.data)).catch(() => setLogs([])); }, [api, row.id]);
    return <Modal title={`History · ${row.employee?.full_name} · ${row.attendance_date}`} onClose={onClose} footer={<Button variant="secondary" onClick={onClose}>Close</Button>}>
        {logs === null ? 'Loading…' : logs.length ? <ol className="space-y-3 text-sm">{logs.map((log) => <li key={log.id}><Badge tone="brand">{label(log.action)}</Badge><span className="ml-2 text-xs text-slate-500">{when(log.created_at)}{log.note ? ` · ${log.note}` : ''}</span></li>)}</ol> : 'No history.'}
    </Modal>;
}

/** Attendance: self check-in/out, daily records, corrections, monthly summary, and holidays. */
export default function AttendancePage({ api, permissions }) {
    const [tab, setTab] = useState('My Attendance');
    const [from, setFrom] = useState('');
    const [to, setTo] = useState('');
    const [approval, setApproval] = useState('');
    const [month, setMonth] = useState(new Date().toISOString().slice(0, 7));
    const [logsFor, setLogsFor] = useState(null);
    const dlg = useDialogs();
    const has = (code) => permissions.includes(`hrms.${code}`);
    const tabs = ['My Attendance', 'Daily Attendance', has('attendance-corrections.view') && 'Corrections', 'Monthly Summary', has('holidays.view') && 'Holidays'].filter(Boolean);
    const active = tabs.includes(tab) ? tab : tabs[0];

    const panels = {
        'My Attendance': <MyAttendance api={api} permissions={permissions} dlg={dlg} />,
        'Daily Attendance': <ListPanel api={api} endpoint="attendance" refreshKey={dlg.refreshKey} statuses={['present', 'half_day', 'absent', 'incomplete']} searchable={false} extraParams={{ from, to, approval_status: approval }} emptyTitle="No attendance records" emptyDescription="Records appear when employees check in or are entered manually."
            filters={<><TextField aria-label="From date" type="date" value={from} onChange={(event) => setFrom(event.target.value)} /><TextField aria-label="To date" type="date" value={to} onChange={(event) => setTo(event.target.value)} />
                <SelectField aria-label="Approval" value={approval} onChange={(event) => setApproval(event.target.value)}><option value="">Approval: All</option><option value="pending">Pending</option><option value="approved">Approved</option><option value="rejected">Rejected</option></SelectField></>}
            toolbar={<>{has('attendance.create') && <Button onClick={() => dlg.showForm({ title: 'Manual attendance entry', fields: manualFields, message: 'Attendance recorded.', submit: (payload) => post(api, 'attendance', payload) })}><Icon name="plus" size={16} />Manual entry</Button>}{has('attendance.export') && <Button variant="secondary" onClick={() => saveFile(api, `${HRMS_API}/attendance/export?${new URLSearchParams(Object.entries({ from, to, approval_status: approval }).filter(([, value]) => value)).toString()}`, 'attendance.csv').catch((exception) => dlg.setError(exception.message))}>Export CSV</Button>}</>}
            columns={[
                { label: 'Employee', className: '', render: nameCell },
                { label: 'Date', render: (row) => <>{row.attendance_date}<span className={SUB}>{row.shift?.name ?? 'No shift'}</span></> },
                { label: 'In / out', render: (row) => `${clock(row.check_in_at)} – ${clock(row.check_out_at)}` },
                { label: 'Worked', render: (row) => <>{hours(row.worked_minutes)}<span className={SUB}>{row.late_minutes > 0 && `late ${row.late_minutes}m `}{row.early_minutes > 0 && `early ${row.early_minutes}m `}{row.overtime_minutes > 0 && `OT ${hours(row.overtime_minutes)}`}</span></> },
                { label: 'Status', render: (row) => <StatusPill status={row.status} /> },
                { label: 'Approval', render: (row) => <><StatusPill status={row.approval_status} /><span className={SUB}>{label(row.source)}</span></> },
            ]}
            rowActions={(row) => [
                has('attendance.approve') && row.approval_status === 'pending' && { label: 'Approve', run: () => dlg.showNote({ title: 'Approve attendance', confirmLabel: 'Approve', message: 'Attendance approved.', run: (note) => post(api, `attendance/${row.id}/approve`, { note }) }) },
                has('attendance.reject') && row.approval_status === 'pending' && { label: 'Reject', tone: 'danger', run: () => dlg.showNote({ title: 'Reject attendance', noteRequired: true, danger: true, confirmLabel: 'Reject', message: 'Attendance rejected.', run: (note) => post(api, `attendance/${row.id}/reject`, { note }) }) },
                has('attendance.update') && { icon: 'edit', label: `Edit ${row.attendance_date}`, run: () => dlg.showForm({ title: `Edit ${row.attendance_date}`, fields: editFields, initial: { check_in_at: localInput(row.check_in_at), check_out_at: localInput(row.check_out_at), remarks: row.remarks }, message: 'Attendance updated.', submit: (payload) => send(api, `attendance/${row.id}`, 'PUT', payload) }) },
                { icon: 'audit', label: 'History', run: () => setLogsFor(row) },
                has('attendance.delete') && { icon: 'trash', tone: 'danger', label: `Delete ${row.attendance_date}`, run: () => dlg.showConfirm({ title: 'Delete attendance', description: `Delete the ${row.attendance_date} record for ${row.employee?.full_name}?`, danger: true, confirmLabel: 'Delete', message: 'Attendance deleted.', run: () => send(api, `attendance/${row.id}`, 'DELETE') }) },
            ].filter(Boolean)} />,
        Corrections: <ListPanel api={api} endpoint="attendance-corrections" refreshKey={dlg.refreshKey} statuses={['pending', 'approved', 'rejected']} searchable={false} emptyTitle="No correction requests" emptyDescription="Employees can request a correction from their month view."
            toolbar={has('attendance-corrections.create') && <Button onClick={() => dlg.showForm({ title: 'Request attendance correction', fields: correctionFields, saveLabel: 'Send request', message: 'Correction request sent.', submit: (payload) => post(api, 'attendance-corrections', payload) })}><Icon name="plus" size={16} />Request correction</Button>}
            columns={[
                { label: 'Employee', className: '', render: nameCell },
                { label: 'Date', render: (row) => row.attendance_date },
                { label: 'Requested', render: (row) => `${clock(row.requested_check_in)} – ${clock(row.requested_check_out)}` },
                { label: 'Reason', render: (row) => <>{row.reason}{row.decision_note && <span className={SUB}>Decision: {row.decision_note}</span>}</> },
                { label: 'Status', render: (row) => <StatusPill status={row.status} /> },
            ]}
            rowActions={(row) => row.status !== 'pending' ? [] : [
                has('attendance-corrections.approve') && { label: 'Approve', run: () => dlg.showNote({ title: 'Approve correction', confirmLabel: 'Approve', message: 'Correction approved and attendance updated.', run: (note) => post(api, `attendance-corrections/${row.id}/approve`, { note }) }) },
                has('attendance-corrections.reject') && { label: 'Reject', tone: 'danger', run: () => dlg.showNote({ title: 'Reject correction', noteRequired: true, danger: true, confirmLabel: 'Reject', message: 'Correction rejected.', run: (note) => post(api, `attendance-corrections/${row.id}/reject`, { note }) }) },
            ].filter(Boolean)} />,
        'Monthly Summary': <ListPanel api={api} endpoint="attendance/summary" refreshKey={dlg.refreshKey} searchLabel="Search name or employee ID…" extraParams={{ month }} emptyTitle="No employees" emptyDescription="No employees are visible to you for this month."
            filters={<TextField aria-label="Month" type="month" value={month} onChange={(event) => event.target.value && setMonth(event.target.value)} />}
            columns={[
                { label: 'Employee', className: '', render: (row) => <><span className={STRONG}>{row.employee.full_name}</span><span className={SUB}>{row.employee.employee_code} · {row.employee.department}</span></> },
                { label: 'Present', render: (row) => row.totals.present },
                { label: 'Half day', render: (row) => row.totals.half_day },
                { label: 'Absent', render: (row) => <span className={row.totals.absent ? 'font-semibold text-rose-700' : ''}>{row.totals.absent}</span> },
                { label: 'Off / holiday / leave', render: (row) => `${row.totals.weekly_off} / ${row.totals.holiday} / ${row.totals.leave}` },
                { label: 'Late', render: (row) => row.totals.late_count },
                { label: 'Overtime', render: (row) => hours(row.totals.overtime_minutes) },
                { label: 'Payable days', className: 'font-semibold text-slate-900', render: (row) => row.totals.payable_days },
            ]} />,
        Holidays: <ResourceManager api={api} permissions={permissions} config={holidayConfig} />,
    };

    return <section className="space-y-5">
        <PageHeader breadcrumb={`HRMS / Attendance / ${active}`} title="Attendance" description="Check in and out, review records, corrections, monthly summary, and holidays." />
        {dlg.notice && <Alert tone="success">{dlg.notice}</Alert>}{dlg.error && <Alert>{dlg.error}</Alert>}
        <Tabs tabs={tabs} active={active} onChange={setTab} label="Attendance sections" />
        {panels[active]}
        {dlg.render(api)}
        {logsFor && <Logs api={api} row={logsFor} onClose={() => setLogsFor(null)} />}
    </section>;
}
