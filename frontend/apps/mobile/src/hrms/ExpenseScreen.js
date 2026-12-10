import React, { useState } from 'react';
import { HRMS, Page, ResourceList, Tabs, formatDate, has, label, money } from './kit.js';

const categoryLookup = { endpoint: 'expense-categories', params: { is_active: 1 }, label: (row) => row.name };
const statuses = ['draft', 'submitted', 'approved', 'rejected', 'paid', 'cancelled'];

export default function ExpenseScreen({ api, permissions }) {
    const can = (code) => has(permissions, `expenses.${code}`);
    const tabs = ['My claims', can('approve') && 'Approvals', can('view') && 'All claims', has(permissions, 'expense-categories.view') && 'Categories'].filter(Boolean);
    const [tab, setTab] = useState('My claims');
    const claim = (row) => ({ title: `${row.claim_number} · ${money(row.amount)}`, subtitle: `${row.category?.name ?? ''} · ${formatDate(row.expense_date)}`, meta: row.pending_with ? `Waiting for ${label(row.pending_with)}` : row.full_name, status: row.status });
    const detail = (row) => [['Claim', row.claim_number], ['Employee', row.full_name], ['Category', row.category?.name], ['Date', formatDate(row.expense_date)], ['Amount', money(row.amount)], ['Description', row.description],
        ['Receipts', row.receipts?.length ? row.receipts.map((receipt) => receipt.name).join(', ') : 'None'], ...(row.approvals ?? []).map((item) => [`${label(item.level)} ${item.action}`, `${item.approver ?? ''}${item.note ? ` — ${item.note}` : ''}`]),
        row.payment ? ['Paid', `${money(row.payment.amount)} on ${row.payment.paid_on} (${label(row.payment.method)})`] : null];
    const decide = (row) => (row.status === 'submitted' ? [
        can('approve') && { label: 'Approve', path: (item) => `expenses/${item.id}/approve`, note: { title: 'Approve claim' }, done: 'Approval recorded.' },
        can('reject') && { label: 'Reject', tone: 'danger', path: (item) => `expenses/${item.id}/reject`, note: { title: 'Reject claim', required: true }, done: 'Claim rejected.' },
    ] : []).concat(row.status === 'approved' && can('pay') ? [{ label: 'Record payment', path: (item) => `expenses/${item.id}/pay`, done: 'Payment recorded.', form: { title: 'Record payment', fields: [
        { name: 'paid_on', label: 'Paid on', type: 'date', required: true }, { name: 'method', label: 'Method', type: 'select', required: true, options: ['bank_transfer', 'upi', 'cheque', 'cash', 'payroll'].map((value) => ({ value, label: label(value) })) }, { name: 'reference', label: 'Reference' }] } }] : []);

    return <Page title="Expenses & Reimbursement" breadcrumb={`HRMS / Expenses / ${tab}`} description="Submit claims with receipts and track reimbursement.">
        <Tabs tabs={tabs} value={tab} onChange={setTab} />
        {tab === 'My claims' ? <ResourceList api={api} endpoint="expenses" params={{ mine: 1 }} statuses={statuses} searchLabel="Search claims" emptyTitle="No expense claims"
            create={can('create') ? { label: 'New claim', title: 'New expense claim', path: 'expenses', done: 'Draft saved. Attach receipts and submit it.', fields: [
                { name: 'category_id', label: 'Category', type: 'select', required: true, lookup: categoryLookup }, { name: 'expense_date', label: 'Expense date', type: 'date', required: true }, { name: 'amount', label: 'Amount', type: 'number', required: true }, { name: 'description', label: 'Description', type: 'textarea', required: true }] } : undefined}
            item={claim} details={detail}
            actions={(row) => (row.status === 'draft' ? [
                { label: 'Attach receipt (photo)', upload: { path: (item) => `expenses/${item.id}/receipts` } },
                { label: 'Submit for approval', path: (item) => `expenses/${item.id}/submit`, confirm: 'Submit this claim?', done: 'Claim submitted.' },
                { label: 'Delete draft', tone: 'danger', method: 'DELETE', path: (item) => `expenses/${item.id}`, confirm: 'Delete this draft?', done: 'Draft deleted.' },
            ] : ['submitted', 'approved'].includes(row.status) ? [{ label: 'Cancel claim', tone: 'danger', path: (item) => `expenses/${item.id}/cancel`, note: { title: 'Cancel claim' }, done: 'Claim cancelled.' }] : [])} /> : null}
        {tab === 'Approvals' ? <ResourceList api={api} endpoint="expenses" params={{ awaiting_me: 1 }} statuses={statuses} emptyTitle="Nothing awaiting your approval" item={claim} details={detail} actions={decide} /> : null}
        {tab === 'All claims' ? <ResourceList api={api} endpoint="expenses" statuses={statuses} emptyTitle="No claims" item={claim} details={detail} actions={decide} /> : null}
        {tab === 'Categories' ? <ResourceList api={api} endpoint="expense-categories"
            create={has(permissions, 'expense-categories.create') ? { label: 'Add category', title: 'Add expense category', path: 'expense-categories', done: 'Category created.', fields: [
                { name: 'company_id', label: 'Company', type: 'select', required: true, lookup: { endpoint: 'companies', label: (row) => row.name } }, { name: 'name', label: 'Name', required: true }, { name: 'code', label: 'Code', required: true }, { name: 'max_amount', label: 'Limit per claim', type: 'number' }, { name: 'requires_receipt', label: 'Receipt required', type: 'checkbox' }] } : undefined}
            item={(row) => ({ title: `${row.name} (${row.code})`, subtitle: `${row.max_amount ? `Limit ${money(row.max_amount)}` : 'No limit'} · Receipt ${row.requires_receipt ? 'required' : 'optional'}`, badge: [row.is_active ? 'Active' : 'Inactive', row.is_active ? 'success' : 'neutral'] })}
            details={(row) => [['Name', row.name], ['Code', row.code], ['Limit', row.max_amount ? money(row.max_amount) : 'None']]}
            actions={(row) => [has(permissions, 'expense-categories.delete') && { label: 'Delete', tone: 'danger', method: 'DELETE', path: (item) => `expense-categories/${item.id}`, confirm: `Delete ${row.name}?`, done: 'Category deleted.' }]} /> : null}
    </Page>;
}
