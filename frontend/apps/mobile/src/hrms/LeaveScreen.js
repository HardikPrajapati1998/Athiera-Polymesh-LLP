import React, { useEffect, useState } from 'react';
import { ActivityIndicator, Text, View } from 'react-native';
import { Notice, Select, errorMessage } from '../components.js';
import { useTheme } from '../theme.js';
import { HRMS, KeyValues, Page, ResourceList, Section, Tabs, formatDate, has, label } from './kit.js';

const typeLookup = { endpoint: 'leave-types', params: { is_active: 1 }, label: (row) => `${row.name} (${row.code})` };
const range = (row) => (row.from_date === row.to_date ? row.from_date : `${row.from_date} → ${row.to_date}`);
const applyFields = [
    { name: 'leave_type_id', label: 'Leave type', type: 'select', required: true, lookup: typeLookup },
    { name: 'from_date', label: 'From date', type: 'date', required: true }, { name: 'to_date', label: 'To date (blank for one day)', type: 'date' },
    { name: 'half_day_session', label: 'Half day', type: 'select', options: [{ value: 'first', label: 'First half' }, { value: 'second', label: 'Second half' }] },
    { name: 'reason', label: 'Reason', type: 'textarea', required: true },
];

function Balances({ api }) {
    const { colors } = useTheme();
    const [year, setYear] = useState(new Date().getFullYear());
    const [rows, setRows] = useState(null);
    const [error, setError] = useState('');
    useEffect(() => { api.request(`${HRMS}/leave-balances?year=${year}`).then((response) => { setRows(response.data); setError(''); }).catch((exception) => { setRows([]); setError(errorMessage(exception)); }); }, [api, year]);
    const years = [year + 1, year, year - 1];
    return <View style={{ gap: 12 }}>
        <Select label="Year" value={year} options={years.map((value) => ({ value, label: String(value) }))} onChange={setYear} />
        <Notice>{error}</Notice>
        {rows === null ? <ActivityIndicator /> : rows.map((row) => <Section key={row.leave_type.id} title={`${row.leave_type.name} (${row.leave_type.code})`}>
            <Text style={{ color: colors.primary, fontSize: 28, fontWeight: '800' }}>{row.available}<Text style={{ color: colors.muted, fontSize: 13, fontWeight: '600' }}> days available</Text></Text>
            <KeyValues rows={[['Credited', row.credited], ['Used', row.used], ['Pending approval', row.pending], ['Balance', row.balance]]} />
        </Section>)}
    </View>;
}

function Calendar({ api }) {
    const [month, setMonth] = useState(new Date().toISOString().slice(0, 7));
    const [data, setData] = useState({ applications: [], holidays: [] });
    const [error, setError] = useState('');
    const months = Array.from({ length: 5 }, (_, index) => { const date = new Date(); date.setMonth(date.getMonth() + index - 1); return date.toISOString().slice(0, 7); });
    useEffect(() => { api.request(`${HRMS}/leave-applications/calendar?month=${month}`).then((response) => { setData(response.data); setError(''); }).catch((exception) => setError(errorMessage(exception))); }, [api, month]);
    return <View style={{ gap: 12 }}>
        <Select label="Month" value={month} options={months.map((value) => ({ value, label: value }))} onChange={setMonth} />
        <Notice>{error}</Notice>
        <Section title="Holidays"><KeyValues rows={data.holidays.length ? data.holidays.map((holiday) => [holiday.name, formatDate(holiday.holiday_date ?? holiday.date)]) : [['None', '—']]} /></Section>
        <Section title="Team leave"><KeyValues rows={data.applications.length ? data.applications.map((item) => [`${item.employee.full_name} · ${item.leave_type.name}`, `${range(item)}${item.status === 'pending' ? ' (pending)' : ''}`]) : [['No leave this month', '—']]} /></Section>
    </View>;
}

export default function LeaveScreen({ api, permissions }) {
    const can = (code) => has(permissions, code);
    const tabs = ['Balances', 'My leave', can('leave-applications.approve') && 'Approvals', 'Calendar', can('leave-types.view') && 'Leave types'].filter(Boolean);
    const [tab, setTab] = useState('Balances');
    const application = (row) => ({ title: `${row.leave_type?.name ?? 'Leave'} · ${range(row)}`, subtitle: `${row.employee?.full_name ?? ''} · ${row.days} day(s)`, meta: row.pending_with ? `Waiting for ${row.pending_with === 'manager' ? 'reporting manager' : 'HR'}` : undefined, status: row.status });
    const detail = (row) => [['Employee', row.employee?.full_name], ['Type', row.leave_type?.name], ['Dates', range(row)], ['Days', row.days], ['Half day', row.half_day_session ? label(row.half_day_session) : null], ['Reason', row.reason],
        ['Documents', row.attachments?.length ? row.attachments.map((file) => file.name).join(', ') : '—'], ...(row.approvals ?? []).map((approval) => [`${label(approval.level_role)} ${approval.action}`, `${approval.approver ?? ''}${approval.note ? ` — ${approval.note}` : ''}`])];
    const statuses = ['pending', 'approved', 'rejected', 'cancelled'];

    return <Page title="Leave" breadcrumb={`HRMS / Leave / ${tab}`} description="Balances, applications, approvals, team calendar and leave types.">
        <Tabs tabs={tabs} value={tab} onChange={setTab} />
        {tab === 'Balances' ? <Balances api={api} /> : null}
        {tab === 'My leave' ? <ResourceList api={api} endpoint="leave-applications" params={{ mine: 1 }} statuses={statuses} searchable={false} emptyTitle="No leave applied" emptyDescription="Apply for leave to see it here."
            create={can('leave-applications.create') ? { label: 'Apply for leave', title: 'Apply for leave', fields: applyFields, path: 'leave-applications', done: 'Leave application submitted.' } : undefined}
            item={application} details={detail}
            actions={(row) => [
                row.status === 'pending' && can('leave-applications.create') && { label: 'Attach document', upload: { path: (item) => `leave-applications/${item.id}/attachments` } },
                ...(row.status === 'pending' ? (row.attachments ?? []).map((file) => ({ label: `Remove ${file.name}`, tone: 'danger', method: 'DELETE', path: (item) => `leave-applications/${item.id}/attachments/${file.id}`, confirm: 'Remove this document?', done: 'Document removed.' })) : []),
                ['pending', 'approved'].includes(row.status) && { label: 'Cancel leave', tone: 'danger', path: (item) => `leave-applications/${item.id}/cancel`, note: { title: 'Cancel leave' }, done: 'Leave cancelled.' },
            ]} /> : null}
        {tab === 'Approvals' ? <ResourceList api={api} endpoint="leave-applications" params={{ awaiting_me: 1 }} statuses={statuses} searchable={false} emptyTitle="Nothing awaiting your approval"
            create={can('leave-applications.update') ? { label: 'Apply on behalf', title: 'Apply leave on behalf', fields: [{ name: 'employee_id', label: 'Employee', type: 'select', required: true, lookup: { endpoint: 'employees', label: (row) => `${row.full_name} (${row.employee_code})` } }, ...applyFields], path: 'leave-applications', done: 'Leave application submitted.' } : undefined}
            item={application} details={detail}
            actions={(row) => (row.status === 'pending' ? [
                can('leave-applications.approve') && { label: 'Approve', path: (item) => `leave-applications/${item.id}/approve`, note: { title: 'Approve leave' }, done: 'Approval recorded.' },
                can('leave-applications.reject') && { label: 'Reject', tone: 'danger', path: (item) => `leave-applications/${item.id}/reject`, note: { title: 'Reject leave', required: true }, done: 'Leave rejected.' },
            ] : [])} /> : null}
        {tab === 'Calendar' ? <Calendar api={api} /> : null}
        {tab === 'Leave types' ? <ResourceList api={api} endpoint="leave-types"
            create={can('leave-types.create') ? { label: 'Add leave type', title: 'Add leave type', path: 'leave-types', done: 'Leave type created.', fields: [
                { name: 'company_id', label: 'Company', type: 'select', required: true, lookup: { endpoint: 'companies', label: (row) => row.name } }, { name: 'name', label: 'Name', required: true }, { name: 'code', label: 'Code', required: true },
                { name: 'days_per_year', label: 'Days per year', type: 'number' }, { name: 'accrual_type', label: 'Accrual', type: 'select', required: true, options: [{ value: 'yearly', label: 'Yearly' }, { value: 'monthly', label: 'Monthly' }] }, { name: 'is_paid', label: 'Paid leave', type: 'checkbox' }, { name: 'allow_half_day', label: 'Allow half day', type: 'checkbox' }] } : undefined}
            item={(row) => ({ title: `${row.name} (${row.code})`, subtitle: `${row.days_per_year ?? 0} days/year · ${row.is_paid ? 'Paid' : 'Unpaid'}`, badge: [row.is_active ? 'Active' : 'Inactive', row.is_active ? 'success' : 'neutral'] })}
            details={(row) => [['Accrual', label(row.accrual_type)], ['Carry forward', row.max_carry_forward], ['Max consecutive days', row.max_consecutive_days], ['Min notice days', row.min_notice_days], ['Half day', row.allow_half_day ? 'Yes' : 'No']]}
            actions={(row) => [can('leave-types.delete') && { label: 'Delete', tone: 'danger', method: 'DELETE', path: (item) => `leave-types/${item.id}`, confirm: `Delete ${row.name}?`, done: 'Leave type deleted.' }]} /> : null}
    </Page>;
}
