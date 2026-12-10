import React, { useState } from 'react';
import { ActiveBadge, Crud, Page, ResourceList, Tabs, activeField, companyField, formatDate, has, label } from './kit.js';

const shiftLookup = { endpoint: 'shifts', params: { is_active: 1 }, label: (row) => `${row.name} (${row.start_time}–${row.end_time})` };
const DAYS = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];

export default function ShiftsScreen({ api, permissions }) {
    const can = (code) => has(permissions, code);
    const tabs = ['My shift', can('shift-requests.view') && 'Change requests', can('rosters.view') && 'Roster', can('shifts.view') && 'Shifts', can('holidays.view') && 'Holidays'].filter(Boolean);
    const [tab, setTab] = useState('My shift');
    const decide = (row) => (row.status === 'pending' ? [
        can('shift-requests.approve') && { label: 'Approve', path: (item) => `shift-requests/${item.id}/approve`, note: { title: 'Approve shift change' }, done: 'Shift change approved.' },
        can('shift-requests.reject') && { label: 'Reject', tone: 'danger', path: (item) => `shift-requests/${item.id}/reject`, note: { title: 'Reject shift change', required: true }, done: 'Shift change rejected.' },
        { label: 'Cancel request', tone: 'danger', path: (item) => `shift-requests/${item.id}/cancel`, confirm: 'Cancel this request?', done: 'Request cancelled.' },
    ] : []);
    return <Page title="Shift & Roster" breadcrumb={`HRMS / Shifts / ${tab}`} description="Your schedule, shift change requests, rosters, shifts and holidays.">
        <Tabs tabs={tabs} value={tab} onChange={setTab} />
        {tab === 'My shift' ? <ResourceList api={api} endpoint="shift-calendar" params={{ mine: 1 }} searchable={false} emptyTitle="No schedule found"
            item={(row) => ({ title: `${row.employee?.full_name ?? 'My schedule'} · this month`, subtitle: `${Object.values(row.days ?? {}).filter((day) => !day.off).length} working days`, meta: 'Tap to see each day' })}
            details={(row) => Object.entries(row.days ?? {}).map(([date, day]) => [formatDate(date), day.off ? 'Day off' : `${day.shift?.name ?? 'Shift'} ${day.shift?.start_time ?? ''}–${day.shift?.end_time ?? ''}`])} /> : null}
        {tab === 'Change requests' ? <ResourceList api={api} endpoint="shift-requests" statuses={['pending', 'approved', 'rejected', 'cancelled']} searchable={false} emptyTitle="No shift change requests"
            create={can('shift-requests.create') ? { label: 'Request shift change', title: 'Request shift change', path: 'shift-requests', done: 'Request sent.', fields: [{ name: 'to_shift_id', label: 'New shift', type: 'select', required: true, lookup: shiftLookup }, { name: 'effective_from', label: 'From date', type: 'date', required: true }, { name: 'effective_to', label: 'To date', type: 'date' }, { name: 'reason', label: 'Reason', type: 'textarea', required: true }] } : undefined}
            item={(row) => ({ title: `${row.full_name ?? ''} → ${row.to_shift?.name ?? ''}`, subtitle: `From ${formatDate(row.effective_from)}${row.effective_to ? ` to ${formatDate(row.effective_to)}` : ''}`, meta: row.reason, status: row.status })}
            details={(row) => [['Employee', row.full_name], ['Current shift', row.from_shift?.name], ['Requested shift', row.to_shift?.name], ['From', formatDate(row.effective_from)], ['To', formatDate(row.effective_to)], ['Reason', row.reason], ['Decision note', row.decision_note]]} actions={decide} /> : null}
        {tab === 'Roster' ? <ResourceList api={api} endpoint="rosters" statuses={['draft', 'pending', 'approved', 'rejected']} emptyTitle="No roster entries"
            item={(row) => ({ title: `${row.full_name ?? ''} · ${formatDate(row.roster_date)}`, subtitle: row.is_off ? 'Day off' : `${row.shift?.name ?? ''} ${row.start_time ?? ''}–${row.end_time ?? ''}`, status: row.status })}
            details={(row) => [['Employee', row.full_name], ['Date', formatDate(row.roster_date)], ['Shift', row.is_off ? 'Day off' : row.shift?.name], ['Note', row.note]]}
            actions={(row) => (row.status === 'pending' ? [can('rosters.approve') && { label: 'Approve', path: (item) => `rosters/${item.id}/approve`, done: 'Roster approved.' }, can('rosters.reject') && { label: 'Reject', tone: 'danger', path: (item) => `rosters/${item.id}/reject`, note: { title: 'Reject roster', required: true }, done: 'Roster rejected.' }] : [])} /> : null}
        {tab === 'Shifts' ? <Crud api={api} permissions={permissions} resource="shifts" noun="shift"
            fields={[companyField, { name: 'name', label: 'Name', required: true }, { name: 'code', label: 'Code', required: true }, { name: 'start_time', label: 'Start (HH:MM)', type: 'time', required: true }, { name: 'end_time', label: 'End (HH:MM)', type: 'time', required: true }, { name: 'grace_minutes', label: 'Grace minutes', type: 'number' }, { name: 'break_minutes', label: 'Break minutes', type: 'number' }, { name: 'is_default', label: 'Default shift', type: 'checkbox' }, activeField]}
            item={(row) => ({ title: `${row.name} (${row.code})`, subtitle: `${row.start_time} – ${row.end_time}`, meta: row.is_default ? 'Default shift' : undefined, badge: ActiveBadge(row) })}
            details={(row) => [['Company', row.company?.name], ['Hours', `${row.start_time} – ${row.end_time}`], ['Grace', `${row.grace_minutes ?? 0} min`], ['Break', `${row.break_minutes ?? 0} min`], ['Weekly off', (row.weekly_offs ?? []).map((day) => DAYS[day]).join(', ') || '—']]} /> : null}
        {tab === 'Holidays' ? <Crud api={api} permissions={permissions} resource="holidays" noun="holiday"
            fields={[companyField, { name: 'name', label: 'Name', required: true }, { name: 'holiday_date', label: 'Date', type: 'date', required: true }, { name: 'type', label: 'Type', type: 'select', required: true, options: ['public', 'restricted', 'company'].map((value) => ({ value, label: label(value) })) }, { name: 'description', label: 'Description' }, activeField]}
            item={(row) => ({ title: row.name, subtitle: formatDate(row.holiday_date), meta: label(row.type), badge: ActiveBadge(row) })} details={(row) => [['Date', formatDate(row.holiday_date)], ['Type', label(row.type)], ['Branch', row.branch?.name ?? 'All branches'], ['Description', row.description]]} /> : null}
    </Page>;
}
