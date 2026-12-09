import React, { useEffect, useState } from 'react';
import { Alert, Button, FormModal, Icon, PageHeader, SelectField, Tabs } from '../../components/ui/index.jsx';
import ResourceManager, { HRMS_API } from './ResourceManager.jsx';
import { saveFile } from './employees/shared.jsx';
import { employeeLookup } from './recruitment/actions.jsx';
import { ListPanel, StatusPill, label, post, useDialogs } from './recruitment/shared.jsx';

const STRONG = 'font-semibold text-slate-900';
const SUB = 'mt-0.5 block text-xs text-slate-500';
const company = { endpoint: 'companies', label: (row) => `${row.name} (${row.code})` };
const BUILT_IN = ['resume', 'identity-proof', 'address-proof', 'education-certificate', 'experience-certificate', 'other'].map((value) => ({ value, label: label(value.replace(/-/g, '_')) }));
const WINDOWS = [{ value: '', label: 'Expiry: any' }, { value: '30', label: 'Expiring in 30 days' }, { value: '60', label: 'Expiring in 60 days' }, { value: '90', label: 'Expiring in 90 days' }, { value: 'expired', label: 'Expired' }];

const categoryConfig = {
    title: 'Document categories', singular: 'Document category', endpoint: 'document-categories', permission: 'document-categories', emptyDescription: 'Add company-specific categories such as Passport or Visa.',
    filters: [{ name: 'company_id', label: 'Company', lookup: company }],
    columns: [
        { label: 'Category', className: '', render: (row) => <><span className={STRONG}>{row.name}</span><span className={SUB}>{row.code} · {row.company?.name}</span></> },
        { label: 'Expiry', render: (row) => (row.requires_expiry ? 'Required' : 'Optional') },
    ],
    fields: [
        { name: 'company_id', label: 'Company', type: 'select', required: true, lookup: company, placeholder: 'Select a company' },
        { name: 'name', label: 'Name', required: true, maxLength: 120 },
        { name: 'code', label: 'Code', required: true, maxLength: 30, upper: true },
        { name: 'requires_expiry', label: 'Expiry date is required', type: 'checkbox' },
        { name: 'is_active', label: 'Active', type: 'checkbox' },
    ],
};

const upload = (api, path, form, names) => {
    const body = new FormData();
    names.forEach((name) => { if (form[name] !== '' && form[name] !== null && form[name] !== undefined) body.append(name, form[name]); });
    return api.request(`${HRMS_API}/${path}`, { method: 'POST', body });
};

/** Every version of one document, oldest first. */
function HistoryDialog({ api, row, onClose }) {
    const [versions, setVersions] = useState(null);
    const [error, setError] = useState('');
    useEffect(() => { api.request(`${HRMS_API}/documents/${row.id}/history`).then((response) => setVersions(response.data)).catch((exception) => setError(exception.message)); }, [api, row.id]);
    return <FormModal label="Document history" onClose={onClose}><div className="space-y-4">
        <h2 className="text-lg font-semibold text-slate-900">History · {row.title || label(row.category)}</h2>
        {error && <Alert>{error}</Alert>}
        <ol className="space-y-2">{(versions ?? []).map((version, index) => <li key={version.id} className="flex items-center justify-between gap-3 rounded-xl border border-slate-100 px-3 py-2 text-sm">
            <span><span className="font-medium text-slate-800">v{index + 1} · {version.original_name}</span><span className={SUB}>Expires {version.expiry_date ?? '—'}{version.verification_note ? ` · ${version.verification_note}` : ''}</span></span>
            <span className="flex items-center gap-2">{!version.is_current && <span className="text-xs text-slate-400">superseded</span>}<StatusPill status={version.status} /></span></li>)}</ol>
        <div className="flex justify-end"><Button variant="secondary" onClick={onClose}>Close</Button></div>
    </div></FormModal>;
}

function Register({ api, permissions, dlg }) {
    const has = (code) => permissions.includes(`hrms.${code}`);
    const [expiry, setExpiry] = useState('');
    const [history, setHistory] = useState(null);
    const [custom, setCustom] = useState([]);
    useEffect(() => { api.request(`${HRMS_API}/document-categories?per_page=100&is_active=1`).then((response) => setCustom(response.data.map((row) => ({ value: row.code, label: row.name })))).catch(() => {}); }, [api]);
    const extra = expiry === 'expired' ? { expired: 1 } : expiry ? { expiring_within: expiry } : {};
    const categories = [...BUILT_IN, ...custom];
    const download = (row) => saveFile(api, `${HRMS_API}/employees/${row.employee_id}/documents/${row.id}`, row.original_name).catch((exception) => dlg.setError(exception.message));

    return <>
        <ListPanel api={api} endpoint="documents" refreshKey={dlg.refreshKey} extraParams={extra} statuses={['pending', 'verified', 'rejected']} searchable={false} emptyTitle="No documents" emptyDescription="Uploaded employee documents appear here."
            filters={<SelectField aria-label="Expiry window" value={expiry} onChange={(event) => setExpiry(event.target.value)}>{WINDOWS.map((option) => <option key={option.value} value={option.value}>{option.label}</option>)}</SelectField>}
            toolbar={has('documents.create') && <Button onClick={() => dlg.showForm({ title: 'Upload document', saveLabel: 'Upload', message: 'Document uploaded for verification.',
                fields: [{ name: 'employee_id', label: 'Employee', type: 'select', required: true, lookup: employeeLookup }, { name: 'category', label: 'Category', type: 'select', numeric: false, required: true, choices: categories }, { name: 'title', label: 'Title', maxLength: 150 }, { name: 'expiry_date', label: 'Expiry date', type: 'date' }, { name: 'file', label: 'File (PDF, image or Word, up to 10 MB)', type: 'file', accept: '.pdf,.jpg,.jpeg,.png,.webp,.doc,.docx', wide: true }],
                submit: (payload, form) => upload(api, `employees/${form.employee_id}/documents`, form, ['category', 'title', 'expiry_date', 'file']) })}><Icon name="plus" size={16} />Upload</Button>}
            columns={[
                { label: 'Document', className: '', render: (row) => <><span className={STRONG}>{row.title || label(row.category)}</span><span className={SUB}>{row.employee?.full_name} · {row.employee?.employee_code} · {row.original_name}</span></> },
                { label: 'Category', render: (row) => label(String(row.category).replace(/-/g, '_').toLowerCase()) },
                { label: 'Expiry', render: (row) => (row.expiry_date ? <>{row.expiry_date}<span className={`${SUB} ${row.days_to_expiry < 0 ? 'text-rose-600' : row.days_to_expiry <= 30 ? 'text-amber-600' : ''}`}>{row.days_to_expiry < 0 ? `expired ${-row.days_to_expiry} day(s) ago` : `in ${row.days_to_expiry} day(s)`}</span></> : '—') },
                { label: 'Status', render: (row) => <><StatusPill status={row.status} />{row.verification_note && <span className={SUB}>{row.verification_note}</span>}</> },
            ]}
            rowActions={(row) => [
                has('documents.download') && { label: 'Download', run: () => download(row) },
                row.status === 'pending' && has('documents.verify') && { label: 'Verify', run: () => dlg.showNote({ title: `Verify · ${row.title || label(row.category)}`, confirmLabel: 'Verify', message: 'Document verified.', run: (note) => post(api, `documents/${row.id}/verify`, { note }) }) },
                row.status === 'pending' && has('documents.verify') && { label: 'Reject', tone: 'danger', run: () => dlg.showNote({ title: `Reject · ${row.title || label(row.category)}`, noteRequired: true, danger: true, confirmLabel: 'Reject', message: 'Document rejected.', run: (note) => post(api, `documents/${row.id}/reject`, { note }) }) },
                row.is_current && has('documents.create') && { label: 'Renew', run: () => dlg.showForm({ title: `Renew · ${row.title || label(row.category)}`, saveLabel: 'Upload new version', message: 'New version uploaded for verification.', fields: [{ name: 'expiry_date', label: 'New expiry date', type: 'date' }, { name: 'file', label: 'New file', type: 'file', accept: '.pdf,.jpg,.jpeg,.png,.webp,.doc,.docx', wide: true }], submit: (payload, form) => upload(api, `documents/${row.id}/renew`, form, ['expiry_date', 'file']) }) },
                { icon: 'eye', label: 'View history', run: () => setHistory(row) },
            ].filter(Boolean)} />
        {history && <HistoryDialog api={api} row={history} onClose={() => setHistory(null)} />}
    </>;
}

/** Employee document register: upload, verification, renewal, expiry tracking and history. */
export default function DocumentsPage({ api, permissions }) {
    const [tab, setTab] = useState('Documents');
    const dlg = useDialogs();
    const tabs = ['Documents', permissions.includes('hrms.document-categories.view') && 'Categories'].filter(Boolean);
    const active = tabs.includes(tab) ? tab : tabs[0];

    return <section className="space-y-5">
        <PageHeader breadcrumb={`HRMS / Documents / ${active}`} title="Employee Documents" description="Upload, verify and renew employee documents; expiring documents trigger reminders." />
        {dlg.notice && <Alert tone="success">{dlg.notice}</Alert>}{dlg.error && <Alert>{dlg.error}</Alert>}
        <Tabs tabs={tabs} active={active} onChange={setTab} label="Document sections" />
        {active === 'Documents' ? <Register api={api} permissions={permissions} dlg={dlg} /> : <ResourceManager api={api} permissions={permissions} config={categoryConfig} />}
        {dlg.render(api)}
    </section>;
}
