import React from 'react';
import { Page, ResourceList, StatusPill, formatDate, has, label } from './kit.js';

const lookup = (endpoint) => ({ endpoint, label: (row) => row.name });
const createFields = [
    { name: 'first_name', label: 'First name', required: true }, { name: 'last_name', label: 'Last name', required: true },
    { name: 'gender', label: 'Gender', type: 'select', required: true, options: ['male', 'female', 'other'].map((value) => ({ value, label: label(value) })) },
    { name: 'date_of_birth', label: 'Date of birth', type: 'date', required: true }, { name: 'mobile', label: 'Mobile', required: true }, { name: 'email', label: 'Work email', type: 'email' },
    { name: 'company_id', label: 'Company', type: 'select', required: true, lookup: lookup('companies') }, { name: 'branch_id', label: 'Branch', type: 'select', required: true, lookup: lookup('branches') },
    { name: 'department_id', label: 'Department', type: 'select', required: true, lookup: lookup('departments') }, { name: 'designation_id', label: 'Designation', type: 'select', required: true, lookup: lookup('designations') },
    { name: 'employment_type', label: 'Employment type', type: 'select', required: true, options: ['full_time', 'part_time', 'contract', 'intern', 'consultant'].map((value) => ({ value, label: label(value) })) },
    { name: 'joining_date', label: 'Joining date', type: 'date', required: true },
];

export default function EmployeesScreen({ api, permissions }) {
    const can = (code) => has(permissions, `employees.${code}`);
    return <Page title="Employees" breadcrumb="HRMS / Employees" description="People within your access.">
        <ResourceList api={api} endpoint="employees" statuses={['active', 'on_notice', 'inactive', 'separated']} emptyTitle="No employees found"
            create={can('create') ? { label: 'Add employee', title: 'Add employee', fields: createFields, path: 'employees', done: 'Employee created.' } : undefined}
            item={(row) => ({ title: row.full_name, subtitle: `${row.employee_code} · ${row.designation?.name ?? ''}`, meta: row.department?.name, status: row.status })}
            details={(row) => [['Employee ID', row.employee_code], ['Status', <StatusPill status={row.status} />], ['Company', row.company?.name], ['Branch', row.branch?.name], ['Department', row.department?.name], ['Designation', row.designation?.name], ['Grade', row.grade?.name],
                ['Reporting manager', row.reporting_manager?.full_name], ['Employment', label(row.employment_type)], ['Joined', formatDate(row.joining_date)], ['Email', row.email], ['Mobile', row.mobile]]}
            actions={(row) => [
                can('bulk-action') && can('update') && row.status === 'active' && { label: 'Deactivate', tone: 'danger', path: () => 'employees/bulk', body: (item) => ({ action: 'deactivate', ids: [item.id] }), confirm: `Deactivate ${row.full_name}?`, done: 'Employee deactivated.' },
                can('bulk-action') && can('update') && row.status === 'inactive' && { label: 'Activate', path: () => 'employees/bulk', body: (item) => ({ action: 'activate', ids: [item.id] }), done: 'Employee activated.' },
            ]} />
    </Page>;
}
