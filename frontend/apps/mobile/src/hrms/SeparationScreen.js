import React from 'react';
import { Page, ResourceList, formatDate, has, label, money } from './kit.js';

const TYPES = ['resignation', 'termination', 'retirement', 'end_of_contract'].map((value) => ({ value, label: label(value) }));
const plus = (days) => { const date = new Date(); date.setDate(date.getDate() + days); return date.toISOString().slice(0, 10); };

export default function SeparationScreen({ api, permissions }) {
    const can = (code) => has(permissions, `separation.${code}`);
    const create = can('update')
        ? { label: 'Initiate separation', title: 'Initiate separation', path: 'separations', done: 'Separation recorded for approval.', fields: [
            { name: 'employee_id', label: 'Employee', type: 'select', required: true, lookup: { endpoint: 'employees', label: (row) => `${row.full_name} (${row.employee_code})` } }, { name: 'type', label: 'Type', type: 'select', required: true, options: TYPES.filter((type) => type.value !== 'resignation') },
            { name: 'reason', label: 'Reason', type: 'textarea', required: true }, { name: 'requested_last_day', label: 'Last working day', type: 'date', required: true }] }
        : can('create') ? { label: 'Submit resignation', title: 'Submit resignation', path: 'separations', done: 'Resignation submitted.', defaults: { requested_last_day: plus(30) }, fields: [{ name: 'reason', label: 'Reason', type: 'textarea', required: true }, { name: 'requested_last_day', label: 'Requested last working day', type: 'date', required: true }] } : undefined;

    return <Page title="Separation" breadcrumb="HRMS / Separation" description="Resignations, notice period, clearance and final settlement.">
        <ResourceList api={api} endpoint="separations" statuses={['submitted', 'approved', 'rejected', 'completed', 'withdrawn']} searchable={false} emptyTitle="No separations" create={create}
            item={(row) => ({ title: `${row.employee?.full_name ?? ''} · ${label(row.type)}`, subtitle: `Last day ${formatDate(row.approved_last_day ?? row.requested_last_day)}`, meta: row.days_remaining !== null && row.days_remaining !== undefined ? `${row.days_remaining} day(s) remaining` : undefined, status: row.status })}
            detailPath={(row) => `separations/${row.id}`}
            details={(row) => [['Employee', row.employee?.full_name], ['Department', row.employee?.department], ['Type', label(row.type)], ['Reason', row.reason], ['Submitted', formatDate(row.submitted_on)], ['Notice days', row.notice_days], ['Requested last day', formatDate(row.requested_last_day)], ['Approved last day', formatDate(row.approved_last_day)], ['Notice shortfall', row.notice_shortfall_days ? `${row.notice_shortfall_days} day(s)` : 'None'], ['Decision note', row.decision_note],
                ...(row.clearances ?? []).map((item) => [`Clearance · ${label(item.department)}`, label(item.status)]), ...(row.assets ?? []).map((item) => [`Asset · ${item.name}`, label(item.status)]),
                ['Exit interview', row.exit_interview_done ? 'Done' : 'Pending'], ['Settlement', row.settlement_status ? `${label(row.settlement_status)}${row.settlement_net !== null && row.settlement_net !== undefined ? ` · net ${money(row.settlement_net)}` : ''}` : '—'],
                ...(row.settlement_items ?? []).map((item) => [`${item.kind === 'deduction' ? '−' : '+'} ${item.label}`, money(item.amount)])]}
            actions={(row) => [
                row.status === 'submitted' && can('approve') && { label: 'Approve', path: (item) => `separations/${item.id}/approve`, done: 'Approved; clearance has started.', form: { title: 'Approve separation', fields: [{ name: 'approved_last_day', label: 'Last working day', type: 'date' }, { name: 'note', label: 'Note' }], initial: (item) => ({ approved_last_day: item.requested_last_day }) } },
                row.status === 'submitted' && can('reject') && { label: 'Reject', tone: 'danger', path: (item) => `separations/${item.id}/reject`, note: { title: 'Reject separation', required: true }, done: 'Separation rejected.' },
                ['submitted', 'approved'].includes(row.status) && { label: 'Withdraw', tone: 'danger', path: (item) => `separations/${item.id}/withdraw`, confirm: 'Withdraw this separation?', done: 'Separation withdrawn.' },
                ...(row.status === 'approved' && can('clear') ? (row.clearances ?? []).filter((item) => item.status !== 'cleared').map((item) => ({ label: `Clear: ${label(item.department)}`, path: (record) => `separations/${record.id}/clear`, body: () => ({ department: item.department }), done: 'Clearance recorded.' })) : []),
                row.status === 'approved' && can('update') && !row.exit_interview_done && { label: 'Record exit interview', path: (item) => `separations/${item.id}/exit-interview`, done: 'Exit interview saved.', form: { title: 'Exit interview', fields: [{ name: 'conducted_on', label: 'Conducted on', type: 'date', required: true }, { name: 'primary_reason', label: 'Primary reason', required: true }, { name: 'would_rehire', label: 'Would rehire', type: 'checkbox' }, { name: 'feedback', label: 'Feedback', type: 'textarea' }] } },
                row.status === 'approved' && can('update') && { label: 'Add asset to return', path: (item) => `separations/${item.id}/assets`, done: 'Asset added.', form: { title: 'Asset to return', fields: [{ name: 'name', label: 'Asset', required: true }, { name: 'asset_tag', label: 'Tag' }] } },
                row.status === 'approved' && can('update') && { label: 'Calculate settlement', path: (item) => `separations/${item.id}/calculate`, confirm: 'Calculate the final settlement?', done: 'Settlement calculated.' },
                row.status === 'approved' && can('settle') && { label: 'Approve settlement', path: (item) => `separations/${item.id}/approve-settlement`, confirm: 'Approve the final settlement? The figures are fixed afterwards.', done: 'Settlement approved.' },
                row.status === 'approved' && can('update') && { label: 'Complete separation', tone: 'danger', path: (item) => `separations/${item.id}/complete`, confirm: 'Marks the employee as separated and deactivates their login. Continue?', done: 'Separation completed.' },
            ]} />
    </Page>;
}
