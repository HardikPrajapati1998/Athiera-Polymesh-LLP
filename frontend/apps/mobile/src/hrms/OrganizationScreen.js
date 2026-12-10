import React, { useState } from 'react';
import { ActiveBadge, Crud, Page, Tabs, activeField, companyField } from './kit.js';

const code = { name: 'code', label: 'Code (capitals, digits)', required: true };
const name = { name: 'name', label: 'Name', required: true };
const departmentLookup = { endpoint: 'departments', label: (row) => row.name };

const TABS = {
    Companies: { resource: 'companies', noun: 'company', fields: [name, code, { name: 'registration_number', label: 'Registration number' }, { name: 'tax_number', label: 'Tax number' }, { name: 'email', label: 'Email', type: 'email' }, { name: 'phone', label: 'Phone' }, { name: 'city', label: 'City' }, { name: 'state', label: 'State' }, { name: 'country', label: 'Country' }, activeField],
        item: (row) => ({ title: `${row.name} (${row.code})`, subtitle: [row.city, row.country].filter(Boolean).join(', '), badge: ActiveBadge(row) }), details: (row) => [['Registration', row.registration_number], ['Tax number', row.tax_number], ['Email', row.email], ['Phone', row.phone], ['Branches', row.branches_count], ['Departments', row.departments_count]] },
    Branches: { resource: 'branches', noun: 'branch', fields: [companyField, name, code, { name: 'city', label: 'City' }, { name: 'state', label: 'State' }, { name: 'contact_person', label: 'Contact person' }, { name: 'contact_number', label: 'Contact number' }, activeField],
        item: (row) => ({ title: `${row.name} (${row.code})`, subtitle: [row.city, row.state].filter(Boolean).join(', '), meta: row.company?.name, badge: ActiveBadge(row) }), details: (row) => [['Company', row.company?.name], ['Contact', row.contact_person], ['Phone', row.contact_number], ['Address', row.address]] },
    Departments: { resource: 'departments', noun: 'department', fields: [companyField, name, code, { name: 'description', label: 'Description', type: 'textarea' }, activeField],
        item: (row) => ({ title: `${row.name} (${row.code})`, subtitle: row.head?.full_name ? `Head: ${row.head.full_name}` : undefined, meta: row.company?.name, badge: ActiveBadge(row) }), details: (row) => [['Company', row.company?.name], ['Head', row.head?.full_name], ['Employees', row.employees_count], ['Description', row.description]] },
    Designations: { resource: 'designations', noun: 'designation', fields: [companyField, { name: 'department_id', label: 'Department', type: 'select', lookup: departmentLookup }, name, { name: 'description', label: 'Description', type: 'textarea' }, activeField],
        item: (row) => ({ title: row.name, subtitle: row.department?.name, meta: row.company?.name, badge: ActiveBadge(row) }), details: (row) => [['Company', row.company?.name], ['Department', row.department?.name], ['Description', row.description]] },
    Grades: { resource: 'grades', endpoint: 'grades', noun: 'grade', fields: [name, code, { name: 'level', label: 'Level', type: 'number' }, { name: 'description', label: 'Description', type: 'textarea' }, activeField],
        item: (row) => ({ title: `${row.name} (${row.code})`, subtitle: row.level !== null && row.level !== undefined ? `Level ${row.level}` : undefined, badge: ActiveBadge(row) }), details: (row) => [['Level', row.level], ['Description', row.description]] },
};

export default function OrganizationScreen({ api, permissions }) {
    const available = Object.entries(TABS).filter(([, config]) => permissions.includes(`hrms.${config.resource}.view`)).map(([title]) => title);
    const [tab, setTab] = useState(available[0]);
    const config = TABS[tab];
    return <Page title="Organization" breadcrumb={`HRMS / Organization / ${tab}`} description="Companies, branches, departments, designations and grades.">
        <Tabs tabs={available} value={tab} onChange={setTab} />
        {config ? <Crud key={tab} api={api} permissions={permissions} {...config} statuses={undefined} /> : null}
    </Page>;
}
