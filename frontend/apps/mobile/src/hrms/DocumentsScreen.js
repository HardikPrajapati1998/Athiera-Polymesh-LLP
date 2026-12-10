import React, { useState } from 'react';
import { ActiveBadge, Crud, Page, ResourceList, Tabs, activeField, companyField, formatDate, has, label } from './kit.js';

const employeeLookup = { endpoint: 'employees', label: (row) => `${row.full_name} (${row.employee_code})` };
const BUILT_IN = ['resume', 'identity-proof', 'address-proof', 'education-certificate', 'experience-certificate', 'other'].map((value) => ({ value, label: label(value) }));
const categoryLookup = { endpoint: 'document-categories', params: { is_active: 1 }, value: (row) => row.code, label: (row) => row.name };

export default function DocumentsScreen({ api, permissions }) {
    const can = (code) => has(permissions, code);
    const tabs = ['My documents', can('documents.verify') && 'Verification', can('document-categories.view') && 'Categories'].filter(Boolean);
    const [tab, setTab] = useState('My documents');
    const expiry = (row) => (row.expiry_date ? (row.days_to_expiry < 0 ? `Expired ${-row.days_to_expiry} day(s) ago` : `Expires ${formatDate(row.expiry_date)} (in ${row.days_to_expiry} days)`) : undefined);
    const item = (row) => ({ title: row.title || label(row.category), subtitle: `${row.full_name ?? ''} · ${row.original_name ?? ''}`, meta: expiry(row), status: row.status });
    const details = (row) => [['Employee', row.full_name], ['Category', label(row.category)], ['File', row.original_name], ['Expiry', formatDate(row.expiry_date)], ['Verification note', row.verification_note], ['Current version', row.is_current ? 'Yes' : 'Superseded']];
    const actions = (row) => [
        row.status === 'pending' && can('documents.verify') && { label: 'Verify', path: (record) => `documents/${record.id}/verify`, note: { title: 'Verify document' }, done: 'Document verified.' },
        row.status === 'pending' && can('documents.verify') && { label: 'Reject', tone: 'danger', path: (record) => `documents/${record.id}/reject`, note: { title: 'Reject document', required: true }, done: 'Document rejected.' },
        row.is_current && can('documents.create') && { label: 'Renew (upload new version)', path: (record) => `documents/${record.id}/renew`, uploadAfter: true, done: 'New version uploaded for verification.', form: { title: 'Renew document', fields: [{ name: 'title', label: 'Title' }, { name: 'expiry_date', label: 'New expiry date', type: 'date' }] } },
    ];
    return <Page title="Documents" breadcrumb={`HRMS / Documents / ${tab}`} description="Employee documents, verification and expiry.">
        <Tabs tabs={tabs} value={tab} onChange={setTab} />
        {tab === 'My documents' ? <ResourceList api={api} endpoint="documents" params={{ mine: 1 }} statuses={['pending', 'verified', 'rejected']} searchable={false} emptyTitle="No documents" emptyDescription="Upload a document to see it here."
            create={can('documents.create') ? { label: 'Upload document (photo / scan)', title: 'Upload document', upload: true, path: (payload) => `employees/${payload.employee_id}/documents`, done: 'Document uploaded for verification.', fields: [
                { name: 'employee_id', label: 'Employee', type: 'select', required: true, lookup: employeeLookup }, { name: 'category', label: 'Category', type: 'select', required: true, options: BUILT_IN, lookup: categoryLookup }, { name: 'title', label: 'Title' }, { name: 'expiry_date', label: 'Expiry date', type: 'date' }] } : undefined}
            item={item} details={details} actions={actions} /> : null}
        {tab === 'Verification' ? <ResourceList api={api} endpoint="documents" statuses={['pending', 'verified', 'rejected']} emptyTitle="No documents to review" item={item} details={details} actions={actions} /> : null}
        {tab === 'Categories' ? <Crud api={api} permissions={permissions} resource="document-categories" noun="category" fields={[companyField, { name: 'name', label: 'Name', required: true }, { name: 'code', label: 'Code', required: true }, { name: 'requires_expiry', label: 'Requires expiry date', type: 'checkbox' }, activeField]}
            item={(row) => ({ title: `${row.name} (${row.code})`, subtitle: row.requires_expiry ? 'Expiry date required' : undefined, badge: ActiveBadge(row) })} details={(row) => [['Company', row.company?.name], ['Expiry required', row.requires_expiry ? 'Yes' : 'No']]} /> : null}
    </Page>;
}
