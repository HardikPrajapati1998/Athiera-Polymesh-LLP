import React, { useState } from 'react';
import { ActiveBadge, Crud, Page, ResourceList, Tabs, activeField, companyField, formatDate, has, label } from './kit.js';

const employeeLookup = { endpoint: 'employees', label: (row) => `${row.full_name} (${row.employee_code})` };

/** Fields for one self or manager assessment, generated from the review's own items. */
const assessmentFields = (row) => [...(row.items ?? []).map((item) => ({ name: `item_${item.id}`, label: `${item.title} (rating)`, type: 'number' })),
    { name: 'overall_rating', label: 'Overall rating', type: 'number' }, { name: 'comment', label: 'Comment', type: 'textarea' }, { name: 'submit', label: 'Submit now (cannot be edited afterwards)', type: 'checkbox' }];
const assessmentBody = (payload, row) => ({ items: (row.items ?? []).filter((item) => payload[`item_${item.id}`] !== undefined).map((item) => ({ id: item.id, rating: payload[`item_${item.id}`] })), overall_rating: payload.overall_rating, comment: payload.comment, submit: Boolean(payload.submit) });

export default function PerformanceScreen({ api, permissions }) {
    const can = (code) => has(permissions, code);
    const tabs = ['Goals', 'Reviews', 'Feedback', can('performance-cycles.view') && 'Cycles', can('kpis.view') && 'KPIs', can('improvement-plans.view') && 'Improvement plans', can('rating-scales.view') && 'Rating scales'].filter(Boolean);
    const [tab, setTab] = useState('Goals');
    return <Page title="Performance" breadcrumb={`HRMS / Performance / ${tab}`} description="Goals, reviews, feedback and review cycles.">
        <Tabs tabs={tabs} value={tab} onChange={setTab} />
        {tab === 'Goals' ? <ResourceList api={api} endpoint="goals" params={{ mine: can('performance.update') ? undefined : 1 }} statuses={['proposed', 'active', 'achieved', 'cancelled']} emptyTitle="No goals"
            create={can('performance.create') ? { label: 'Add goal', title: 'Add goal', path: 'goals', done: 'Goal saved.', fields: [{ name: 'title', label: 'Title', required: true }, { name: 'target', label: 'Target' }, { name: 'weight', label: 'Weight (%)', type: 'number', required: true }, { name: 'due_date', label: 'Due date', type: 'date', required: true }, { name: 'description', label: 'Description', type: 'textarea' }] } : undefined}
            item={(row) => ({ title: row.title, subtitle: `${row.full_name ?? ''} · due ${formatDate(row.due_date)}`, meta: `Progress ${row.progress ?? 0}% · weight ${row.weight}`, status: row.status })}
            details={(row) => [['Employee', row.full_name], ['Cycle', row.cycle?.name], ['KPI', row.kpi?.name], ['Target', row.target], ['Weight', row.weight], ['Due', formatDate(row.due_date)], ['Progress', `${row.progress ?? 0}%`], ['Description', row.description]]}
            actions={(row) => [
                row.status === 'active' && { label: 'Update progress', path: (item) => `goals/${item.id}/progress`, done: 'Progress updated.', form: { title: 'Update progress', fields: [{ name: 'progress', label: 'Progress (0-100)', type: 'number', required: true }] } },
                row.status === 'proposed' && can('performance.update') && { label: 'Approve', path: (item) => `goals/${item.id}/approve`, note: { title: 'Approve goal' }, done: 'Goal approved.' },
                row.status === 'proposed' && can('performance.create') && { label: 'Delete goal', tone: 'danger', method: 'DELETE', path: (item) => `goals/${item.id}`, confirm: 'Delete this goal?', done: 'Goal deleted.' },
                row.status === 'proposed' && can('performance.update') && { label: 'Reject', tone: 'danger', path: (item) => `goals/${item.id}/reject`, note: { title: 'Reject goal', required: true }, done: 'Goal rejected.' },
            ]} /> : null}
        {tab === 'Reviews' ? <ResourceList api={api} endpoint="reviews" params={{ awaiting_me: can('performance.update') ? undefined : 1 }} statuses={['pending_self', 'self_submitted', 'manager_reviewed', 'completed']} emptyTitle="No reviews"
            item={(row) => ({ title: `${row.full_name ?? ''} · ${row.cycle?.name ?? ''}`, subtitle: row.action ? `Your action: ${row.action === 'hr' ? 'HR approval' : `${row.action} review`}` : undefined, meta: row.final_rating ? `Final rating ${row.final_rating}` : undefined, status: row.status })}
            detailPath={(row) => `reviews/${row.id}`}
            details={(row) => [['Employee', row.full_name], ['Cycle', row.cycle?.name], ['Self rating', row.self_rating], ['Self comment', row.self_comment], ['Manager rating', row.manager_rating], ['Manager comment', row.manager_comment], ['Final rating', row.final_rating], ['Decision note', row.decision_note], ...(row.items ?? []).map((item) => [item.title, `self ${item.self_rating ?? '—'} · mgr ${item.manager_rating ?? '—'}`])]}
            actions={(row) => [
                row.action === 'self' && { label: 'Write self assessment', method: 'PUT', path: (item) => `reviews/${item.id}/self`, form: { title: 'Self assessment', fields: assessmentFields }, transform: assessmentBody, done: 'Assessment saved.' },
                row.action === 'manager' && { label: 'Write manager review', method: 'PUT', path: (item) => `reviews/${item.id}/manager`, form: { title: 'Manager review', fields: assessmentFields }, transform: assessmentBody, done: 'Review saved.' },
                row.action === 'hr' && { label: 'Approve review', path: (item) => `reviews/${item.id}/approve`, note: { title: 'Approve review' }, done: 'Review approved.' },
                row.action === 'hr' && { label: 'Return to manager', tone: 'danger', path: (item) => `reviews/${item.id}/return`, note: { title: 'Return review', required: true }, done: 'Review returned.' },
            ]} /> : null}
        {tab === 'Feedback' ? <ResourceList api={api} endpoint="feedback" params={{ mine: can('performance.update') ? undefined : 1 }} searchable={false} emptyTitle="No feedback yet"
            create={can('performance.create') ? { label: 'Give feedback', title: 'Give feedback', path: 'feedback', done: 'Feedback sent.', fields: [{ name: 'employee_id', label: 'Employee', type: 'select', required: true, lookup: employeeLookup }, { name: 'type', label: 'Type', type: 'select', required: true, options: [{ value: 'praise', label: 'Praise' }, { value: 'constructive', label: 'Constructive' }] }, { name: 'message', label: 'Message', type: 'textarea', required: true }] } : undefined}
            item={(row) => ({ title: `${label(row.type)} · ${row.full_name ?? ''}`, subtitle: row.message, meta: `${row.given_by ?? ''} · ${formatDate(row.created_at)}` })} details={(row) => [['For', row.full_name], ['Type', label(row.type)], ['From', row.given_by], ['Message', row.message]]} /> : null}
        {tab === 'Cycles' ? <ResourceList api={api} endpoint="review-cycles" statuses={['draft', 'active', 'closed']} searchable={false} emptyTitle="No review cycles"
            item={(row) => ({ title: row.name, subtitle: `${formatDate(row.period_start)} → ${formatDate(row.period_end)}`, meta: `${row.reviews_count ?? 0} reviews`, status: row.status })}
            details={(row) => [['Company', row.company?.name], ['Period', `${formatDate(row.period_start)} → ${formatDate(row.period_end)}`], ['Self due', formatDate(row.self_due)], ['Manager due', formatDate(row.manager_due)], ['Approval', label(row.approval_flow)], ['Rating scale', row.rating_scale?.name ?? row.rating_scale]]}
            actions={(row) => [
                row.status === 'draft' && can('performance-cycles.launch') && { label: 'Launch cycle', path: (item) => `review-cycles/${item.id}/launch`, confirm: 'Launch this cycle and create reviews?', done: 'Cycle launched.' },
                row.status === 'active' && can('performance-cycles.close') && { label: 'Close cycle', tone: 'danger', path: (item) => `review-cycles/${item.id}/close`, confirm: 'Close this cycle?', done: 'Cycle closed.' },
            ]} /> : null}
        {tab === 'KPIs' ? <Crud api={api} permissions={permissions} resource="kpis" noun="KPI" fields={[companyField, { name: 'name', label: 'Name', required: true }, { name: 'code', label: 'Code', required: true }, { name: 'description', label: 'Description', type: 'textarea' }, activeField]}
            item={(row) => ({ title: `${row.name} (${row.code})`, subtitle: row.description, badge: ActiveBadge(row) })} details={(row) => [['Company', row.company?.name], ['Description', row.description]]} /> : null}
        {tab === 'Improvement plans' ? <ResourceList api={api} endpoint="improvement-plans" statuses={['active', 'completed', 'cancelled']} searchable={false} emptyTitle="No improvement plans"
            item={(row) => ({ title: `${row.full_name ?? ''} · ${row.title}`, subtitle: `${formatDate(row.start_date)} → ${formatDate(row.end_date)}`, status: row.status })} details={(row) => [['Employee', row.full_name], ['Reason', row.reason], ['Actions', row.actions], ['Outcome', row.outcome]]}
            actions={(row) => [row.status === 'active' && can('performance.update') && { label: 'Update plan', path: (item) => `improvement-plans/${item.id}/close`, done: 'Plan closed.', form: { title: 'Update plan', fields: [{ name: 'outcome', label: 'Outcome', type: 'select', required: true, options: [{ value: 'completed', label: 'Completed' }, { value: 'extended', label: 'Extend' }, { value: 'cancelled', label: 'Cancel' }] }, { name: 'end_date', label: 'New end date (for extension)', type: 'date' }, { name: 'note', label: 'Note', type: 'textarea', required: true }] } }]} /> : null}
        {tab === 'Rating scales' ? <Crud api={api} permissions={permissions} resource="rating-scales" noun="rating scale" readOnly fields={[]} item={(row) => ({ title: row.name, subtitle: `${row.min_value} – ${row.max_value}`, badge: ActiveBadge(row) })} details={(row) => [['Company', row.company?.name], ['Range', `${row.min_value} – ${row.max_value}`], ['Default', row.is_default ? 'Yes' : 'No']]} /> : null}
    </Page>;
}
