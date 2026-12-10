import React from 'react';
import { Page, ResourceList, formatDate, has, label } from './kit.js';

export default function OnboardingScreen({ api, permissions }) {
    const can = has(permissions, 'onboarding.update');
    return <Page title="Onboarding" breadcrumb="HRMS / Onboarding" description="New joiner checklists.">
        <ResourceList api={api} endpoint="onboarding" statuses={['pending', 'in_progress', 'completed']} emptyTitle="No onboarding in progress"
            item={(row) => ({ title: row.full_name, subtitle: `${row.designation ?? ''} · ${row.department ?? ''}`, meta: `${row.done_count ?? 0}/${row.tasks_count ?? 0} tasks done · joining ${formatDate(row.joining_date)}`, status: row.status })}
            detailPath={(row) => `onboarding/${row.id}`}
            details={(row) => [['Employee', row.full_name], ['Joining date', formatDate(row.joining_date)], ['Progress', `${row.done_count ?? 0}/${row.tasks_count ?? 0}`], ...(row.tasks ?? []).map((task) => [`${task.title}${task.is_required ? ' *' : ''}`, label(task.status)])]}
            actions={(row) => (can ? (row.tasks ?? []).filter((task) => task.status === 'pending').flatMap((task) => [
                { label: `Done: ${task.title}`, method: 'PATCH', path: () => `onboarding/tasks/${task.id}`, body: () => ({ status: 'done' }), done: 'Task completed.' },
                { label: `Waive: ${task.title}`, tone: 'danger', method: 'PATCH', path: () => `onboarding/tasks/${task.id}`, form: { title: `Waive ${task.title}`, fields: [{ name: 'notes', label: 'Reason', type: 'textarea', required: true }] }, transform: (payload) => ({ status: 'waived', notes: payload.notes }), done: 'Task waived.' },
            ]) : [])} />
    </Page>;
}
