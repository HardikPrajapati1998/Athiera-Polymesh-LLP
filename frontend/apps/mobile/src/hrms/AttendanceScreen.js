import React, { useCallback, useEffect, useState } from 'react';
import { ActivityIndicator, Text, View } from 'react-native';
import { Button, Notice, Select, errorMessage } from '../components.js';
import { useTheme } from '../theme.js';
import { HRMS, KeyValues, Page, ResourceList, Section, StatusPill, Tabs, call, formatDate, formatTime, has, label, minutes } from './kit.js';

function Today({ api, can }) {
    const { colors } = useTheme();
    const [state, setState] = useState(null);
    const [error, setError] = useState('');
    const [busy, setBusy] = useState(false);
    const load = useCallback(() => api.request(`${HRMS}/attendance/today`).then((response) => setState(response.data)).catch((exception) => setError(errorMessage(exception))), [api]);
    useEffect(() => { load(); }, [load]);

    async function punch(path) {
        setBusy(true);
        try { await call(api, path); setError(''); await load(); } catch (exception) { setError(errorMessage(exception)); } finally { setBusy(false); }
    }

    if (!state) return error ? <Notice>{error}</Notice> : <ActivityIndicator style={{ margin: 24 }} />;
    if (!state.linked) return <Notice tone="info">Your login is not linked to an employee record, so you cannot check in.</Notice>;
    const record = state.record;
    const open = record && !record.check_out_at;

    return <View style={{ gap: 12 }}>
        <Notice>{error}</Notice>
        <Section title="Today">
            <Text style={{ color: colors.textSecondary }}>{state.shift ? `Shift ${state.shift.name}: ${state.shift.start_time} – ${state.shift.end_time}` : 'No shift assigned'}</Text>
            <KeyValues rows={[['Check in', formatTime(record?.check_in_at)], ['Check out', formatTime(record?.check_out_at)], ['Worked', record ? minutes(record.worked_minutes) : '—'], ['Status', record ? <StatusPill status={record.status} /> : '—'], ['Late by', record?.late_minutes ? `${record.late_minutes} min` : '—']]} />
            {can('attendance.create') ? (open ? <Button title="Check out" variant="danger" busy={busy} onPress={() => punch('attendance/check-out')} /> : <Button title={record ? 'Checked out for today' : 'Check in'} busy={busy} disabled={Boolean(record)} onPress={() => punch('attendance/check-in')} />) : null}
        </Section>
    </View>;
}

function Summary({ api }) {
    const [month, setMonth] = useState(new Date().toISOString().slice(0, 7));
    const [rows, setRows] = useState([]);
    const [error, setError] = useState('');
    const months = Array.from({ length: 6 }, (_, index) => { const date = new Date(); date.setMonth(date.getMonth() - index); return date.toISOString().slice(0, 7); });
    useEffect(() => { api.request(`${HRMS}/attendance/summary?month=${month}&per_page=50`).then((response) => { setRows(response.data ?? []); setError(''); }).catch((exception) => setError(errorMessage(exception))); }, [api, month]);
    return <View style={{ gap: 12 }}>
        <Select label="Month" value={month} options={months.map((value) => ({ value, label: value }))} onChange={setMonth} />
        <Notice>{error}</Notice>
        {rows.map((row) => <Section key={row.id} title={`${row.employee.full_name} · ${row.employee.employee_code}`}><KeyValues rows={Object.entries(row.totals).map(([key, value]) => [label(key), value])} /></Section>)}
    </View>;
}

export default function AttendanceScreen({ api, permissions }) {
    const can = (code) => has(permissions, code);
    const tabs = ['Today', 'Records', can('attendance-corrections.view') && 'Corrections', 'Summary'].filter(Boolean);
    const [tab, setTab] = useState('Today');
    const decide = (action, required) => (row) => ({ label: action === 'approve' ? 'Approve' : 'Reject', tone: action === 'reject' ? 'danger' : undefined, path: (item) => `attendance-corrections/${item.id}/${action}`, note: { title: `${label(action)} correction`, required }, done: `Correction ${action}d.` });

    return <Page title="Attendance" breadcrumb={`HRMS / Attendance / ${tab}`} description="Check in and out, review records, corrections and your monthly summary.">
        <Tabs tabs={tabs} value={tab} onChange={setTab} />
        {tab === 'Today' ? <Today api={api} can={can} /> : null}
        {tab === 'Records' ? <ResourceList api={api} endpoint="attendance" statuses={['present', 'half_day', 'absent', 'incomplete']} searchable={false} emptyTitle="No attendance records"
            item={(row) => ({ title: `${row.full_name ?? row.employee?.full_name ?? ''} · ${formatDate(row.attendance_date)}`, subtitle: `${formatTime(row.check_in_at)} → ${formatTime(row.check_out_at)} · ${minutes(row.worked_minutes)}`, meta: row.approval_status === 'pending' ? 'Awaiting approval' : undefined, status: row.status })}
            details={(row) => [['Employee', row.full_name ?? row.employee?.full_name], ['Date', formatDate(row.attendance_date)], ['Shift', row.shift?.name ?? row.shift], ['Check in', formatTime(row.check_in_at)], ['Check out', formatTime(row.check_out_at)], ['Worked', minutes(row.worked_minutes)], ['Late', `${row.late_minutes ?? 0} min`], ['Overtime', minutes(row.overtime_minutes)], ['Source', label(row.source)], ['Approval', label(row.approval_status)], ['Remarks', row.remarks]]}
            actions={(row) => (row.approval_status === 'pending' && can('attendance.approve') ? [{ label: 'Approve', path: (item) => `attendance/${item.id}/approve`, done: 'Approved.' }, can('attendance.reject') && { label: 'Reject', tone: 'danger', path: (item) => `attendance/${item.id}/reject`, note: { title: 'Reject attendance', required: true } }] : [])} /> : null}
        {tab === 'Corrections' ? <ResourceList api={api} endpoint="attendance-corrections" statuses={['pending', 'approved', 'rejected']} searchable={false} emptyTitle="No correction requests"
            create={can('attendance-corrections.create') ? { label: 'Request correction', title: 'Request attendance correction', fields: [
                { name: 'attendance_date', label: 'Date', type: 'date', required: true }, { name: 'requested_check_in', label: 'Correct check-in', type: 'datetime', required: true }, { name: 'requested_check_out', label: 'Correct check-out', type: 'datetime' }, { name: 'reason', label: 'Reason', type: 'textarea', required: true }], path: 'attendance-corrections', done: 'Correction request sent.' } : undefined}
            item={(row) => ({ title: `${row.full_name ?? ''} · ${formatDate(row.attendance_date)}`, subtitle: row.reason, meta: `${formatTime(row.requested_check_in)} → ${formatTime(row.requested_check_out)}`, status: row.status })}
            details={(row) => [['Employee', row.full_name], ['Date', formatDate(row.attendance_date)], ['Requested in', formatTime(row.requested_check_in)], ['Requested out', formatTime(row.requested_check_out)], ['Reason', row.reason], ['Decision note', row.decision_note]]}
            actions={(row) => (row.status === 'pending' ? [can('attendance-corrections.approve') && decide('approve', false)(row), can('attendance-corrections.reject') && decide('reject', true)(row)] : [])} /> : null}
        {tab === 'Summary' ? <Summary api={api} /> : null}
    </Page>;
}
