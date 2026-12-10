import React, { useState } from 'react';
import { Crud, Page, ResourceList, Tabs, formatDate, has, label, money } from './kit.js';

const FLOW = [['calculate', 'draft', 'update'], ['validate', 'calculated', 'update'], ['review', 'validated', 'update'], ['approve', 'hr_review', 'approve'], ['process', 'approved', 'process'], ['lock', 'processed', 'lock']];

export default function PayrollScreen({ api, permissions }) {
    const can = (code) => has(permissions, `payroll.${code}`);
    const tabs = ['Runs', has(permissions, 'salary-advances.view') && 'Advances', has(permissions, 'salary-components.view') && 'Components', has(permissions, 'statutory-policies.view') && 'Statutory'].filter(Boolean);
    const [tab, setTab] = useState('Runs');
    return <Page title="Payroll" breadcrumb={`HRMS / Payroll / ${tab}`} description="Run payroll step by step: calculate, validate, review, approve, process and lock.">
        <Tabs tabs={tabs} value={tab} onChange={setTab} />
        {tab === 'Runs' ? <ResourceList api={api} endpoint="payroll-runs" searchable={false} statuses={['draft', 'calculated', 'validated', 'hr_review', 'approved', 'processed', 'locked']} emptyTitle="No payroll runs"
            create={can('create') ? { label: 'New payroll run', title: 'New payroll run', path: 'payroll-runs', done: 'Payroll run created.', fields: [{ name: 'company_id', label: 'Company', type: 'select', required: true, lookup: { endpoint: 'companies', label: (row) => row.name } }, { name: 'period', label: 'Pay period', type: 'month', required: true }, { name: 'note', label: 'Note' }] } : undefined}
            item={(row) => ({ title: `${row.company?.name ?? ''} · ${String(row.period).slice(0, 7)}`, subtitle: `${row.employee_count} employees · Net ${money(row.total_net)}`, status: row.status })}
            details={(row) => [['Company', row.company?.name], ['Period', String(row.period).slice(0, 7)], ['Employees', row.employee_count], ['Gross', money(row.total_gross)], ['Deductions', money(row.total_deductions)], ['Net pay', money(row.total_net)], ['Employer cost', money(row.total_employer_cost)],
                ['Calculated', formatDate(row.calculated_at)], ['Approved', formatDate(row.approved_at)], ['Processed', formatDate(row.processed_at)], ['Warnings', row.validation?.length ? `${row.validation.length} issue(s)` : 'None'], ['Note', row.note]]}
            actions={(row) => [
                ...FLOW.filter(([, from, permission]) => row.status === from && can(permission)).map(([step]) => ({ label: label(step), path: (item) => `payroll-runs/${item.id}/${step}`, confirm: ['approve', 'process', 'lock'].includes(step) ? `${label(step)} this payroll run?` : undefined, done: `Run ${step === 'process' ? 'processed' : `${step}d`}.` })),
                ['calculated', 'validated', 'hr_review'].includes(row.status) && can('update') && { label: 'Reopen to draft', tone: 'danger', path: (item) => `payroll-runs/${item.id}/reopen`, note: { title: 'Reopen run', required: true }, done: 'Run reopened.' },
                row.status === 'draft' && can('create') && { label: 'Delete run', tone: 'danger', method: 'DELETE', path: (item) => `payroll-runs/${item.id}`, confirm: 'Delete this draft run?', done: 'Run deleted.' },
            ]} /> : null}
        {tab === 'Advances' ? <ResourceList api={api} endpoint="salary-advances" searchable={false} statuses={['active', 'closed']} emptyTitle="No salary advances"
            create={has(permissions, 'salary-advances.create') ? { label: 'Record advance', title: 'Record salary advance', path: 'salary-advances', done: 'Advance recorded.', fields: [{ name: 'employee_id', label: 'Employee', type: 'select', required: true, lookup: { endpoint: 'employees', label: (row) => `${row.full_name} (${row.employee_code})` } }, { name: 'amount', label: 'Amount', type: 'number', required: true }, { name: 'monthly_installment', label: 'Monthly installment', type: 'number', required: true }, { name: 'recovery_from', label: 'Recovery from', type: 'date', required: true }, { name: 'reason', label: 'Reason' }] } : undefined}
            item={(row) => ({ title: `${row.full_name ?? 'Employee'} · ${money(row.amount)}`, subtitle: `Recovered ${money(row.recovered)} · Balance ${money(row.balance)}`, status: row.status })}
            details={(row) => [['Amount', money(row.amount)], ['Recovered', money(row.recovered)], ['Installment', money(row.monthly_installment)], ['Recovery from', formatDate(row.recovery_from)], ['Reason', row.reason]]}
            actions={(row) => [row.status === 'active' && has(permissions, 'salary-advances.update') && { label: 'Close advance', tone: 'danger', path: (item) => `salary-advances/${item.id}/close`, confirm: 'Close this advance?', done: 'Advance closed.' }]} /> : null}
        {tab === 'Components' ? <Crud api={api} permissions={permissions} resource="salary-components" noun="component" readOnly
            item={(row) => ({ title: `${row.name} (${row.code})`, subtitle: label(row.type), badge: [row.is_active === false ? 'Inactive' : 'Active', row.is_active === false ? 'neutral' : 'success'] })} details={(row) => [['Company', row.company?.name], ['Type', label(row.type)], ['Basic pay', row.is_basic ? 'Yes' : 'No'], ['PF wage', row.is_pf_wage ? 'Yes' : 'No'], ['ESI wage', row.is_esi_wage ? 'Yes' : 'No'], ['Taxable', row.is_taxable ? 'Yes' : 'No']]} fields={[]} /> : null}
        {tab === 'Statutory' ? <Crud api={api} permissions={permissions} resource="statutory-policies" noun="policy" readOnly
            item={(row) => ({ title: row.name, subtitle: label(row.type), meta: row.effective_from ? `From ${formatDate(row.effective_from)}` : undefined, badge: [row.is_active === false ? 'Inactive' : 'Active', row.is_active === false ? 'neutral' : 'success'] })} details={(row) => [['Company', row.company?.name], ['Type', label(row.type)], ['Effective from', formatDate(row.effective_from)], ['Note', row.note]]} fields={[]} /> : null}
    </Page>;
}
