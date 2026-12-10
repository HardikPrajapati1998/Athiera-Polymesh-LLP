import React, { useState } from 'react';
import { ActiveBadge, Crud, Page, ResourceList, Tabs, activeField, companyField, formatDate, has, label } from './kit.js';

const employeeLookup = { endpoint: 'employees', label: (row) => `${row.full_name} (${row.employee_code})` };
const programFields = [companyField, { name: 'category_id', label: 'Category', type: 'select', required: true, lookup: { endpoint: 'training-categories', label: (row) => row.name } }, { name: 'trainer_id', label: 'Trainer', type: 'select', lookup: { endpoint: 'trainers', label: (row) => row.name } },
    { name: 'title', label: 'Title', required: true }, { name: 'mode', label: 'Mode', type: 'select', required: true, options: ['classroom', 'online', 'hybrid'].map((value) => ({ value, label: label(value) })) },
    { name: 'location', label: 'Location / link' }, { name: 'start_date', label: 'Start date', type: 'date', required: true }, { name: 'end_date', label: 'End date', type: 'date', required: true }, { name: 'capacity', label: 'Capacity', type: 'number' },
    { name: 'description', label: 'Description', type: 'textarea' }, { name: 'is_mandatory', label: 'Mandatory', type: 'checkbox' }, { name: 'issues_certificate', label: 'Issues certificate', type: 'checkbox' }];
const dates = (row) => (row.start_date === row.end_date ? formatDate(row.start_date) : `${formatDate(row.start_date)} → ${formatDate(row.end_date)}`);

export default function TrainingScreen({ api, permissions }) {
    const can = (code) => has(permissions, code);
    const tabs = ['Programs', 'My training', can('training-categories.view') && 'Categories', can('trainers.view') && 'Trainers'].filter(Boolean);
    const [tab, setTab] = useState('Programs');
    return <Page title="Training" breadcrumb={`HRMS / Training / ${tab}`} description="Programs, enrollments, outcomes and certificates.">
        <Tabs tabs={tabs} value={tab} onChange={setTab} />
        {tab === 'Programs' ? <ResourceList api={api} endpoint="training-programs" statuses={['draft', 'published', 'completed', 'cancelled']} emptyTitle="No training programs"
            create={can('training-programs.create') ? { label: 'New program', title: 'New training program', fields: programFields, defaults: { mode: 'classroom', issues_certificate: true }, path: 'training-programs', done: 'Program created.' } : undefined}
            item={(row) => ({ title: row.title, subtitle: `${row.category?.name ?? ''} · ${dates(row)}`, meta: `${row.enrolled_count ?? 0} enrolled${row.seats_left !== null && row.seats_left !== undefined ? ` · ${row.seats_left} seats left` : ''}${row.is_mandatory ? ' · mandatory' : ''}`, status: row.status })}
            details={(row) => [['Category', row.category?.name], ['Trainer', row.trainer?.name], ['Mode', label(row.mode)], ['Location', row.location], ['Dates', dates(row)], ['Capacity', row.capacity], ['Enrolled', row.enrolled_count], ['Certificate', row.issues_certificate ? 'Yes' : 'No'], ['Description', row.description]]}
            actions={(row) => [
                row.status === 'published' && can('training.create') && { label: 'Enroll me', path: () => 'training-enrollments', body: (item) => ({ program_id: item.id }), confirm: `Join ${row.title}?`, done: 'You are enrolled.' },
                row.status === 'published' && can('training.update') && { label: 'Nominate an employee', path: () => 'training-enrollments', done: 'Employee enrolled.', form: { title: `Nominate for ${row.title}`, fields: [{ name: 'employee_id', label: 'Employee', type: 'select', required: true, lookup: employeeLookup }] }, transform: (payload, item) => ({ program_id: item.id, employee_ids: [payload.employee_id] }) },
                row.status === 'draft' && can('training-programs.publish') && { label: 'Publish', path: (item) => `training-programs/${item.id}/publish`, confirm: `Open ${row.title} for enrollment?`, done: 'Program published.' },
                row.status === 'published' && can('training-programs.close') && { label: 'Complete program', path: (item) => `training-programs/${item.id}/complete`, confirm: 'Every enrolled employee needs a recorded outcome first.', done: 'Program completed.' },
                ['draft', 'published'].includes(row.status) && can('training-programs.close') && { label: 'Cancel program', tone: 'danger', path: (item) => `training-programs/${item.id}/cancel`, confirm: `Cancel ${row.title}? All enrollments are cancelled.`, done: 'Program cancelled.' },
                ['draft', 'published'].includes(row.status) && can('training-programs.update') && { label: 'Edit program', method: 'PUT', path: (item) => `training-programs/${item.id}`, done: 'Program updated.', form: { title: 'Edit program', fields: programFields, initial: (item) => Object.fromEntries(programFields.map((field) => [field.name, item[field.name]])) } },
                row.status === 'draft' && can('training-programs.delete') && { label: 'Delete program', tone: 'danger', method: 'DELETE', path: (item) => `training-programs/${item.id}`, confirm: 'Delete this program?', done: 'Program deleted.' },
            ]} /> : null}
        {tab === 'My training' ? <ResourceList api={api} endpoint="training-enrollments" params={{ mine: 1 }} statuses={['enrolled', 'completed', 'failed', 'cancelled']} searchable={false} emptyTitle="Not enrolled in any program"
            item={(row) => ({ title: row.program?.title ?? 'Program', subtitle: row.start_date ? dates(row) : undefined, meta: row.certificate ? `Certificate ${row.certificate.number}` : row.score !== null && row.score !== undefined ? `Score ${row.score}` : undefined, status: row.status })}
            details={(row) => [['Program', row.program?.title], ['Dates', row.start_date ? dates(row) : null], ['Days attended', row.attended_days], ['Score', row.score], ['Remarks', row.remarks], ['Completed', formatDate(row.completed_at)], ['Certificate', row.certificate?.number], ['Your feedback', row.feedback ? `${row.feedback.rating}/5` : 'Not given']]}
            actions={(row) => [
                row.status === 'completed' && !row.feedback && { label: 'Give feedback', path: (item) => `training-enrollments/${item.id}/feedback`, done: 'Thanks for your feedback.', form: { title: 'Program feedback', fields: [{ name: 'rating', label: 'Rating (1-5)', type: 'number', required: true }, { name: 'comments', label: 'Comments', type: 'textarea' }] } },
                row.status === 'enrolled' && { label: 'Cancel enrollment', tone: 'danger', path: (item) => `training-enrollments/${item.id}/cancel`, confirm: 'Cancel your enrollment?', done: 'Enrollment cancelled.' },
            ]} /> : null}
        {tab === 'Categories' ? <Crud api={api} permissions={permissions} resource="training-categories" noun="category" fields={[companyField, { name: 'name', label: 'Name', required: true }, { name: 'code', label: 'Code', required: true }, { name: 'description', label: 'Description' }, activeField]}
            item={(row) => ({ title: `${row.name} (${row.code})`, subtitle: row.description, badge: ActiveBadge(row) })} details={(row) => [['Company', row.company?.name], ['Description', row.description]]} /> : null}
        {tab === 'Trainers' ? <Crud api={api} permissions={permissions} resource="trainers" noun="trainer" fields={[companyField, { name: 'name', label: 'Name' }, { name: 'employee_id', label: 'Internal employee', type: 'select', lookup: employeeLookup }, { name: 'email', label: 'Email', type: 'email' }, { name: 'phone', label: 'Phone' }, { name: 'expertise', label: 'Expertise' }, { name: 'is_external', label: 'External trainer', type: 'checkbox' }, activeField]}
            item={(row) => ({ title: row.name, subtitle: row.expertise, meta: row.is_external ? 'External' : 'Internal', badge: ActiveBadge(row) })} details={(row) => [['Email', row.email], ['Phone', row.phone], ['Expertise', row.expertise], ['Type', row.is_external ? 'External' : 'Internal']]} /> : null}
    </Page>;
}
