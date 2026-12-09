import { EMPLOYMENT_TYPES, options, post, send } from './shared.jsx';

const lookup = (endpoint, text, params) => ({ endpoint, label: text, params });
const named = (row) => `${row.name} (${row.code ?? row.id})`;
export const employeeLookup = lookup('employees', (row) => `${row.employee_code} · ${row.full_name ?? `${row.first_name} ${row.last_name}`}`);

export const requisitionFields = [
    { name: 'company_id', label: 'Company', type: 'select', required: true, lookup: lookup('companies', named), resets: undefined },
    { name: 'branch_id', label: 'Branch', type: 'select', lookup: lookup('branches', named, (form) => ({ company_id: form.company_id })) },
    { name: 'department_id', label: 'Department', type: 'select', required: true, lookup: lookup('departments', named, (form) => ({ company_id: form.company_id })) },
    { name: 'designation_id', label: 'Designation', type: 'select', required: true, lookup: lookup('designations', (row) => row.name, (form) => ({ company_id: form.company_id, department_id: form.department_id })) },
    { name: 'title', label: 'Job title', required: true, maxLength: 150 },
    { name: 'vacancies', label: 'Vacancies', type: 'number', required: true, min: 1 },
    { name: 'employment_type', label: 'Employment type', type: 'select', required: true, choices: EMPLOYMENT_TYPES },
    { name: 'min_experience_years', label: 'Minimum experience (years)', type: 'number', min: 0 },
    { name: 'closing_date', label: 'Closing date', type: 'date' },
    { name: 'description', label: 'Description', type: 'textarea', maxLength: 5000, wide: true },
    { name: 'requirements', label: 'Requirements', type: 'textarea', maxLength: 5000, wide: true },
];

export const postingFields = [
    { name: 'requisition_id', label: 'Approved requisition', type: 'select', required: true, lookup: lookup('recruitment/requisitions', (row) => `${row.requisition_code} · ${row.title}`, () => ({ status: 'approved' })) },
    { name: 'title', label: 'Posting title', required: true, maxLength: 150 },
    { name: 'channel', label: 'Channel (website, LinkedIn…)', maxLength: 60 },
    { name: 'location', label: 'Location', maxLength: 150 },
    { name: 'closes_at', label: 'Closes on', type: 'date' },
    { name: 'description', label: 'Description', type: 'textarea', maxLength: 5000, wide: true },
];

export const candidateFields = [
    { name: 'requisition_id', label: 'Requisition', type: 'select', required: true, lookup: lookup('recruitment/requisitions', (row) => `${row.requisition_code} · ${row.title}`, () => ({ status: 'approved' })) },
    { name: 'first_name', label: 'First name', required: true, maxLength: 100 },
    { name: 'last_name', label: 'Last name', required: true, maxLength: 100 },
    { name: 'email', label: 'Email', type: 'email', required: true, maxLength: 190 },
    { name: 'mobile', label: 'Mobile', required: true, maxLength: 30 },
    { name: 'source', label: 'Source (referral, portal…)', maxLength: 60 },
    { name: 'total_experience_years', label: 'Total experience (years)', type: 'number', min: 0 },
    { name: 'current_company', label: 'Current company', maxLength: 150 },
    { name: 'current_designation', label: 'Current designation', maxLength: 150 },
    { name: 'notes', label: 'Notes', type: 'textarea', maxLength: 3000, wide: true },
    { name: 'resume', label: 'Resume (PDF or Word, up to 10 MB)', type: 'file', accept: '.pdf,.doc,.docx', wide: true },
];

export const interviewFields = [
    { name: 'round_name', label: 'Round name', required: true, maxLength: 80 },
    { name: 'mode', label: 'Mode', type: 'select', required: true, choices: options(['in_person', 'video', 'phone']) },
    { name: 'scheduled_at', label: 'Date and time', type: 'datetime-local', required: true },
    { name: 'duration_minutes', label: 'Duration (minutes)', type: 'number', min: 15 },
    { name: 'interviewer_id', label: 'Interviewer', type: 'select', lookup: employeeLookup },
    { name: 'location', label: 'Location or meeting link', maxLength: 255 },
];

export const feedbackFields = [
    { name: 'rating', label: 'Rating', type: 'select', required: true, choices: [1, 2, 3, 4, 5].map((value) => ({ value, label: `${value} / 5` })) },
    { name: 'recommendation', label: 'Recommendation', type: 'select', required: true, choices: [{ value: 'hire', label: 'Hire' }, { value: 'hold', label: 'Hold' }, { value: 'reject', label: 'Reject' }] },
    { name: 'feedback', label: 'Feedback', type: 'textarea', required: true, maxLength: 5000, wide: true },
];

export const offerFields = (companyId) => [
    { name: 'branch_id', label: 'Branch', type: 'select', required: true, lookup: lookup('branches', named, () => ({ company_id: companyId })) },
    { name: 'department_id', label: 'Department', type: 'select', required: true, lookup: lookup('departments', named, () => ({ company_id: companyId })) },
    { name: 'designation_id', label: 'Designation', type: 'select', required: true, lookup: lookup('designations', (row) => row.name, (form) => ({ company_id: companyId, department_id: form.department_id })) },
    { name: 'grade_id', label: 'Grade', type: 'select', lookup: lookup('grades', named, () => ({ company_id: companyId })) },
    { name: 'employment_type', label: 'Employment type', type: 'select', required: true, choices: EMPLOYMENT_TYPES },
    { name: 'joining_date', label: 'Joining date', type: 'date', required: true },
    { name: 'offered_ctc', label: 'Offered CTC (annual)', type: 'number', required: true, min: 0 },
    { name: 'expires_on', label: 'Offer valid until', type: 'date' },
    { name: 'notes', label: 'Notes', type: 'textarea', maxLength: 3000, wide: true },
];

export const convertFields = [
    { name: 'gender', label: 'Gender', type: 'select', required: true, choices: options(['male', 'female', 'other']) },
    { name: 'date_of_birth', label: 'Date of birth', type: 'date', required: true },
    { name: 'joining_date', label: 'Joining date (if no offer)', type: 'date' },
    { name: 'branch_id', label: 'Branch (if no offer)', type: 'select', lookup: lookup('branches', named) },
    { name: 'reporting_manager_id', label: 'Reporting manager', type: 'select', lookup: employeeLookup },
    { name: 'email', label: 'Work email', type: 'email', maxLength: 190 },
];

const local = (value) => (value ? String(value).slice(0, 16) : '');

export function requisitionActions(row, { api, can, dlg, edit }) {
    const base = `recruitment/requisitions/${row.id}`;
    const editable = ['draft', 'rejected'].includes(row.status);
    return [
        can('update') && editable && { label: 'Edit', run: () => edit(row) },
        can('update') && editable && { label: 'Submit', run: () => dlg.showNote({ title: `Submit ${row.requisition_code}`, description: 'Send this requisition for approval?', confirmLabel: 'Submit', message: 'Requisition submitted for approval.', run: () => post(api, `${base}/submit`) }) },
        can('approve') && row.status === 'pending_approval' && { label: 'Approve', run: () => dlg.showNote({ title: `Approve ${row.requisition_code}`, confirmLabel: 'Approve', message: 'Requisition approved.', run: (note) => post(api, `${base}/approve`, { note }) }) },
        can('reject') && row.status === 'pending_approval' && { label: 'Reject', tone: 'danger', run: () => dlg.showNote({ title: `Reject ${row.requisition_code}`, noteRequired: true, danger: true, confirmLabel: 'Reject', message: 'Requisition rejected.', run: (note) => post(api, `${base}/reject`, { note }) }) },
        can('update') && row.status === 'approved' && { label: 'Close', run: () => dlg.showNote({ title: `Close ${row.requisition_code}`, description: 'No more candidates can be added after closing.', confirmLabel: 'Close', message: 'Requisition closed.', run: (note) => post(api, `${base}/close`, { note }) }) },
        can('delete') && editable && { icon: 'trash', tone: 'danger', label: `Delete ${row.requisition_code}`, run: () => dlg.showConfirm({ title: 'Delete requisition', description: `Delete ${row.requisition_code}?`, danger: true, confirmLabel: 'Delete', message: 'Requisition deleted.', run: () => send(api, base, 'DELETE') }) },
    ].filter(Boolean);
}

export function interviewActions(row, { api, can, dlg }) {
    if (row.status !== 'scheduled') return [];
    return [
        { label: 'Feedback', run: () => dlg.showForm({ title: `Feedback · ${row.round_name}`, fields: feedbackFields, saveLabel: 'Submit feedback', message: 'Feedback recorded.', submit: (payload) => post(api, `recruitment/interviews/${row.id}/feedback`, payload) }) },
        can('update') && { label: 'Reschedule', run: () => dlg.showForm({ title: `Reschedule · ${row.round_name}`, fields: interviewFields, initial: { ...row, scheduled_at: local(row.scheduled_at) }, message: 'Interview updated.', submit: (payload) => send(api, `recruitment/interviews/${row.id}`, 'PUT', payload) }) },
        can('update') && { label: 'Cancel', tone: 'danger', run: () => dlg.showConfirm({ title: 'Cancel interview', description: `Cancel the ${row.round_name} interview?`, danger: true, confirmLabel: 'Cancel interview', message: 'Interview cancelled.', run: () => send(api, `recruitment/interviews/${row.id}`, 'DELETE') }) },
    ].filter(Boolean);
}

export function offerActions(row, { api, can, dlg, companyId }) {
    const path = (action) => `recruitment/offers/${row.id}/${action}`;
    const step = (action, text, message, extra = {}) => ({ label: text, run: () => dlg.showNote({ title: `${text} offer`, confirmLabel: text, message, run: (note) => post(api, path(action), { note }), ...extra }) });
    return [
        can('update') && row.status === 'draft' && { label: 'Edit', run: () => dlg.showForm({ title: 'Edit offer', fields: offerFields(companyId ?? row.candidate?.company_id), initial: row, message: 'Offer updated.', submit: (payload) => send(api, `recruitment/offers/${row.id}`, 'PUT', payload) }) },
        can('update') && row.status === 'draft' && step('submit', 'Submit', 'Offer submitted for approval.'),
        can('approve') && row.status === 'pending_approval' && step('approve', 'Approve', 'Offer approved.'),
        can('reject') && row.status === 'pending_approval' && step('reject', 'Reject', 'Offer rejected.', { noteRequired: true, danger: true }),
        can('update') && row.status === 'approved' && step('send', 'Send', 'Offer sent to the candidate.'),
        can('update') && row.status === 'sent' && step('accept', 'Mark accepted', 'Offer accepted.'),
        can('update') && row.status === 'sent' && step('decline', 'Mark declined', 'Offer declined.', { noteRequired: true, danger: true }),
        can('update') && ['draft', 'pending_approval', 'approved', 'sent'].includes(row.status) && step('withdraw', 'Withdraw', 'Offer withdrawn.', { danger: true }),
    ].filter(Boolean);
}
