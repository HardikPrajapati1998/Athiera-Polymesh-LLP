import React, { useCallback, useEffect, useState } from 'react';
import { Alert, Button, LoadingState, PageHeader } from '../../components/ui/index.jsx';
import { HRMS_API } from './ResourceManager.jsx';
import { label, when } from './recruitment/shared.jsx';

const monthLabel = (value) => new Date(`${value}-01T00:00:00`).toLocaleString([], { month: 'short' });

function Panel({ title, children, className = '' }) {
    return <section className={`rounded-2xl border border-slate-100 bg-white p-5 shadow-sm ${className}`}><h2 className="mb-4 text-sm font-semibold text-slate-800">{title}</h2>{children}</section>;
}

function Stat({ title, value, hint, tone }) {
    return <div className="rounded-2xl border border-slate-100 bg-white p-4 shadow-sm">
        <p className="text-xs font-medium uppercase tracking-wide text-slate-500">{title}</p>
        <p className={`mt-2 text-3xl font-semibold ${tone ?? 'text-slate-900'}`}>{value ?? '—'}</p>
        {hint && <p className="mt-1 text-xs text-slate-500">{hint}</p>}
    </div>;
}

/** Vertical bars over time with the value printed above each bar. */
function Columns({ data, name }) {
    const max = Math.max(...data.map((row) => row.count), 1);
    return <div role="img" aria-label={`${name}: ${data.map((row) => `${row.month} ${row.count}`).join(', ')}`} className="flex h-44 items-end gap-1.5">
        {data.map((row) => <div key={row.month} className="flex h-full flex-1 flex-col items-center justify-end gap-1" title={`${row.month}: ${row.count}`}>
            <span className="text-[11px] text-slate-600">{row.count}</span>
            <div className="w-full max-w-8 rounded-t bg-[var(--erp-primary)]" style={{ height: `${Math.max((row.count / max) * 100, row.count ? 3 : 0)}%` }} />
            <span className="text-[11px] text-slate-500">{monthLabel(row.month)}</span>
        </div>)}
    </div>;
}

/** Horizontal bars with a label and value per row. */
function Bars({ rows, empty = 'No data yet.' }) {
    const max = Math.max(...rows.map((row) => row.value), 1);
    if (!rows.length) return <p className="text-sm text-slate-500">{empty}</p>;
    return <ul className="space-y-2.5">{rows.map((row) => <li key={row.name} className="text-sm" title={`${row.name}: ${row.value}`}>
        <div className="mb-1 flex justify-between text-slate-700"><span>{row.name}</span><span className="font-medium text-slate-900">{row.value}</span></div>
        <div className="h-2 overflow-hidden rounded-full bg-slate-100"><div className="h-full rounded-full bg-[var(--erp-primary)]" style={{ width: `${(row.value / max) * 100}%` }} /></div>
    </li>)}</ul>;
}

function People({ rows, suffix }) {
    if (!rows.length) return <p className="text-sm text-slate-500">Nothing in the next 30 days.</p>;
    return <ul className="divide-y divide-slate-100 text-sm">{rows.map((row) => <li key={`${row.employee_id}-${row.date}`} className="flex items-center justify-between gap-3 py-2">
        <span><span className="font-medium text-slate-800">{row.full_name}</span><span className="ml-2 text-xs text-slate-500">{row.employee_code}</span></span>
        <span className="text-xs text-slate-500">{row.date}{row.in_days === 0 ? ' · today' : ` · in ${row.in_days}d`}{suffix?.(row)}</span></li>)}</ul>;
}

/** HRMS dashboard: headline numbers, approvals and charts, all from live records within the user's access. */
export default function DashboardPage({ api, onNavigate }) {
    const [data, setData] = useState(null);
    const [error, setError] = useState('');
    const load = useCallback(() => api.request(`${HRMS_API}/dashboard`).then((response) => { setData(response.data); setError(''); }).catch((exception) => setError(exception.message)), [api]);
    useEffect(() => { load(); }, [load]);

    const org = data?.organization;
    const me = data?.me;
    const cards = org?.cards;

    return <section className="space-y-5">
        <PageHeader breadcrumb="HRMS / Dashboard" title="HRMS Dashboard" description="Live workforce figures within your access." actions={<Button variant="secondary" onClick={load}>Refresh</Button>} />
        {error && <Alert>{error}</Alert>}
        {!data && !error && <LoadingState />}
        {me?.employee && <Panel title={`Welcome, ${me.employee.full_name}`}>
            <div className="grid gap-4 text-sm sm:grid-cols-3">
                <p><span className="text-slate-500">Today:</span> {me.today ? `${label(me.today.status)}${me.today.check_in_at ? ` · in ${when(me.today.check_in_at)}` : ''}` : 'No attendance recorded yet'}</p>
                <p><span className="text-slate-500">Pending leave requests:</span> {me.pending_leave} · <span className="text-slate-500">Claims awaiting approval:</span> {me.pending_expenses}</p>
                <p><span className="text-slate-500">Next holidays:</span> {me.upcoming_holidays.length ? me.upcoming_holidays.map((holiday) => `${holiday.name} (${holiday.date})`).join(', ') : '—'}</p>
            </div>
        </Panel>}
        {org && <>
            <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <Stat title="Total employees" value={cards.total_employees} />
                <Stat title="Active" value={cards.active_employees} hint="Including those serving notice" />
                <Stat title="Inactive" value={cards.inactive_employees} hint="Inactive and separated" />
                <Stat title="New joinings" value={cards.new_joinings} hint="Last 30 days" />
                <Stat title="On leave today" value={cards.on_leave} />
                <Stat title="Present today" value={cards.present_today} tone="text-emerald-700" />
                <Stat title="Absent / not in" value={cards.absent_today} hint="Expected today, no record" tone={cards.absent_today ? 'text-rose-600' : undefined} />
                <Stat title="Pending leave requests" value={cards.pending_leave_requests} />
            </div>
            <Panel title={`Pending HR approvals · ${cards.pending_approvals}`}>
                {org.approvals.length ? <ul className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">{org.approvals.map((item) => <li key={item.key}><button type="button" className="w-full rounded-xl border border-slate-100 p-3 text-left hover:bg-slate-50" onClick={() => onNavigate?.({ leave: 'HRMS Leave', expenses: 'HRMS Expenses', attendance: 'HRMS Attendance', shifts: 'HRMS Shifts', requisitions: 'HRMS Recruitment', separations: 'HRMS Separation', documents: 'HRMS Documents' }[item.key])}>
                    <span className="block text-2xl font-semibold text-slate-900">{item.count}</span><span className="text-xs text-slate-500">{item.label}</span></button></li>)}</ul>
                    : <p className="text-sm text-slate-500">You have no approval queues.</p>}
            </Panel>
            <div className="grid gap-5 lg:grid-cols-2">
                <Panel title="Employee headcount (month end)"><Columns data={org.headcount_trend} name="Headcount" /></Panel>
                <Panel title="Monthly joining trend"><Columns data={org.joining_trend} name="Joinings" /></Panel>
                <Panel title="Department-wise distribution"><Bars rows={org.departments.map((row) => ({ name: row.name, value: row.count }))} /></Panel>
                <Panel title="Employee status"><Bars rows={org.status_distribution.map((row) => ({ name: label(row.status), value: row.count }))} /></Panel>
                <Panel title="Attendance this month"><Bars rows={[['Present', 'present'], ['Half day', 'half_day'], ['Absent', 'absent'], ['Incomplete', 'incomplete']].map(([name, key]) => ({ name, value: org.attendance_summary[key] }))} /></Panel>
                <Panel title="Leave this month">
                    <Bars rows={org.leave_statistics.by_type.map((row) => ({ name: `${row.name} (days approved)`, value: row.days }))} empty="No approved leave this month." />
                    <p className="mt-3 text-xs text-slate-500">Requests: {Object.entries(org.leave_statistics.requests).map(([status, count]) => `${label(status)} ${count}`).join(' · ') || 'none'}</p>
                </Panel>
                <Panel title="Upcoming birthdays"><People rows={org.birthdays} /></Panel>
                <Panel title="Work anniversaries"><People rows={org.anniversaries} suffix={(row) => ` · ${row.years} yr`} /></Panel>
            </div>
            {org.recent_activities.length > 0 && <Panel title="Recent HR activities"><ul className="divide-y divide-slate-100 text-sm">{org.recent_activities.map((item, index) => <li key={index} className="flex justify-between gap-3 py-2"><span>{item.action}{item.actor && <span className="text-slate-500"> · {item.actor}</span>}</span><span className="text-xs text-slate-500">{when(item.at)}</span></li>)}</ul></Panel>}
        </>}
    </section>;
}
