import React, { useEffect, useState } from 'react';
import { Alert, Badge, Button, Card, EmptyState, IconButton, LoadingState, PageHeader, Tabs } from '../../../components/ui/index.jsx';
import { HRMS_API } from '../ResourceManager.jsx';
import { Avatar, BLOOD_GROUPS, DOCUMENT_CATEGORIES, EMPLOYMENT_TYPES, EmployeeStatusBadge, GENDERS, MARITAL, firstError, labelOf, saveFile } from './shared.jsx';

const show = (value) => (value === null || value === undefined || value === '' ? '—' : value);

function Details({ items }) {
    return <dl className="grid gap-x-8 gap-y-4 sm:grid-cols-2 lg:grid-cols-3">{items.map(([label, value]) => <div key={label}><dt className="text-xs font-semibold uppercase tracking-wide text-slate-500">{label}</dt><dd className="mt-1 break-words text-sm text-slate-900">{show(value)}</dd></div>)}</dl>;
}

const addressText = (address) => (address ? [address.line, address.city, address.state, address.country, address.postal_code].filter(Boolean).join(', ') : null);

export default function EmployeeProfile({ api, employeeId, self = false, notice, onBack, onEdit, onChanged }) {
    const [employee, setEmployee] = useState(null);
    const [documents, setDocuments] = useState([]);
    const [history, setHistory] = useState([]);
    const [tab, setTab] = useState('Overview');
    const [error, setError] = useState('');
    const [message, setMessage] = useState(notice ?? '');
    const [busy, setBusy] = useState(false);

    async function load() {
        try {
            const response = await api.request(self ? `${HRMS_API}/employees/me` : `${HRMS_API}/employees/${employeeId}`);
            const data = response.data;
            setEmployee(data);
            if (data.abilities.view_documents) api.request(`${HRMS_API}/employees/${data.id}/documents`).then((result) => setDocuments(result.data ?? [])).catch(() => {});
            if (data.abilities.view_history) api.request(`${HRMS_API}/employees/${data.id}/history`).then((result) => setHistory(result.data ?? [])).catch(() => {});
        } catch (exception) {
            setError(exception.message);
        }
    }

    useEffect(() => { load(); }, [api, employeeId, self]);

    async function createLogin() {
        setBusy(true); setError(''); setMessage('');
        try {
            const response = await api.request(`${HRMS_API}/employees/${employee.id}/create-login`, { method: 'POST' });
            setMessage(response.data.reset_link_sent ? 'Login created. A password setup link was emailed to the employee.' : 'Login created, but the setup email could not be sent. Use "Forgot password" for this user.');
            await load();
            onChanged?.();
        } catch (exception) {
            setError(firstError(exception.errors) ?? exception.message);
        } finally { setBusy(false); }
    }

    if (error && !employee) return <Alert>{error}</Alert>;
    if (!employee) return <LoadingState label="Loading profile…" />;

    const tabs = ['Overview', 'Contact', ...(!employee.identity.restricted || employee.identity.pan_number || employee.identity.aadhaar_number ? ['Identity'] : []), ...(!employee.bank_restricted ? ['Bank'] : []), 'Emergency', 'Education & Experience', ...(employee.abilities.view_documents ? ['Documents'] : []), ...(employee.abilities.view_history ? ['History'] : [])];

    const panels = {
        Overview: <div className="space-y-6">
            <Details items={[['Employee ID', employee.employee_code], ['Company', employee.company?.name], ['Branch', employee.branch?.name], ['Department', employee.department?.name], ['Designation', employee.designation?.name], ['Grade', employee.grade ? `${employee.grade.name} (${employee.grade.code})` : null], ['Employment type', labelOf(EMPLOYMENT_TYPES, employee.employment_type)], ['Joining date', employee.joining_date], ['Probation (months)', employee.probation_months], ['Confirmation date', employee.confirmation_date], ['Work location', employee.work_location], ['Reporting manager', employee.reporting_manager?.name], ['Secondary manager', employee.secondary_manager?.name], ['Direct reports', employee.direct_reports_count]]} />
            <Details items={[['Gender', labelOf(GENDERS, employee.gender)], ['Date of birth', employee.date_of_birth], ['Marital status', labelOf(MARITAL, employee.marital_status)], ['Blood group', labelOf(BLOOD_GROUPS, employee.blood_group)]]} />
        </div>,
        Contact: <div className="space-y-6"><Details items={[['Work email', employee.email], ['Personal email', employee.personal_email], ['Mobile', employee.mobile]]} /><Details items={[['Current address', addressText(employee.addresses.current)], ['Permanent address', addressText(employee.addresses.permanent)]]} /></div>,
        Identity: <div className="space-y-4">{employee.identity.restricted && <Alert tone="warning">Identity numbers are masked because you do not have identity access.</Alert>}<Details items={[['PAN', employee.identity.pan_number], ['Aadhaar', employee.identity.aadhaar_number], ['Passport', employee.identity.passport_number], [employee.identity.other_id_type || 'Other ID', employee.identity.other_id_number]]} /></div>,
        Bank: employee.bank ? <Details items={[['Bank', employee.bank.bank_name], ['Account holder', employee.bank.account_holder_name], ['Account number', employee.bank.account_number], ['IFSC', employee.bank.ifsc_code], ['Branch', employee.bank.branch_name]]} /> : <EmptyState title="No bank details" description="Bank information has not been added." />,
        Emergency: employee.emergency_contacts.length ? <div className="grid gap-4 sm:grid-cols-2">{employee.emergency_contacts.map((contact, index) => <div key={index} className="rounded-xl border border-slate-100 p-4"><Details items={[['Contact', contact.name], ['Relationship', contact.relationship], ['Mobile', contact.mobile], ['Address', contact.address]]} /></div>)}</div> : <EmptyState title="No emergency contacts" description="Add contacts from the edit screen." />,
        'Education & Experience': <div className="space-y-6">
            <div><h3 className="mb-3 font-semibold text-slate-900">Education</h3>{employee.education.length ? <div className="grid gap-4 sm:grid-cols-2">{employee.education.map((row, index) => <div key={index} className="rounded-xl border border-slate-100 p-4"><Details items={[['Qualification', row.qualification], ['Institution', row.institution], ['Passing year', row.passing_year], ['Grade', row.grade]]} /></div>)}</div> : <p className="text-sm text-slate-500">No education recorded.</p>}</div>
            <div><h3 className="mb-3 font-semibold text-slate-900">Previous experience</h3>{employee.experiences.length ? <div className="grid gap-4 sm:grid-cols-2">{employee.experiences.map((row, index) => <div key={index} className="rounded-xl border border-slate-100 p-4"><Details items={[['Company', row.previous_company], ['Designation', row.previous_designation], ['From', row.from_date?.slice(0, 10)], ['To', row.to_date?.slice(0, 10)], ...('previous_salary' in row ? [['Previous salary', row.previous_salary]] : [])]} /></div>)}</div> : <p className="text-sm text-slate-500">No previous experience recorded.</p>}</div>
        </div>,
        Documents: documents.length ? <div className="space-y-2">{documents.map((document) => <div key={document.id} className="flex items-center justify-between rounded-xl border border-slate-100 px-4 py-3 text-sm"><span><span className="font-semibold text-slate-800">{labelOf(DOCUMENT_CATEGORIES, document.category)}</span><span className="ml-2 text-slate-500">{document.original_name}</span>{document.expiry_date && <Badge className="ml-2" tone="warning">Expires {document.expiry_date}</Badge>}</span>{employee.abilities.download_documents && <IconButton icon="copy" label={`Download ${document.original_name}`} onClick={() => saveFile(api, `${HRMS_API}/employees/${employee.id}/documents/${document.id}`, document.original_name).catch((exception) => setError(exception.message))} />}</div>)}</div> : <EmptyState title="No documents" description="Upload documents from the edit screen." />,
        History: history.length ? <ol className="space-y-3">{history.map((row) => <li key={row.id} className="rounded-xl border border-slate-100 px-4 py-3 text-sm"><div className="flex flex-wrap items-center gap-2"><Badge tone="brand">{row.change_type.replace('_', ' ')}</Badge><span className="font-semibold text-slate-800">{row.effective_date}</span>{row.reason && <span className="text-slate-500">{row.reason}</span>}</div><p className="mt-1 break-words text-xs text-slate-500">{Object.keys(row.new_values ?? {}).map((key) => `${key.replace(/_id$/, '').replace(/_/g, ' ')}: ${show(row.old_values?.[key])} → ${show(row.new_values[key])}`).join(' · ')}</p></li>)}</ol> : <EmptyState title="No history" description="Transfers, promotions and status changes appear here." />,
    };

    return <section className="space-y-5">
        <PageHeader breadcrumb={`HRMS / ${self ? 'My Profile' : 'Employees / Profile'}`} title={employee.full_name} description={`${employee.designation?.name ?? ''} · ${employee.department?.name ?? ''}`} actions={<>{!self && <Button variant="secondary" onClick={onBack}>Back to list</Button>}{employee.abilities.create_login && !employee.has_login && <Button variant="secondary" disabled={busy} onClick={createLogin}>Create login</Button>}{employee.abilities.update && !self && <Button onClick={() => onEdit(employee.id)}>Edit</Button>}</>} />
        {message && <Alert tone="success">{message}</Alert>}{error && <Alert>{error}</Alert>}
        <Card className="flex flex-wrap items-center gap-4"><Avatar api={api} employee={employee} size={64} /><div><div className="flex flex-wrap items-center gap-2"><h2 className="text-lg font-semibold text-slate-900">{employee.full_name}</h2><EmployeeStatusBadge status={employee.status} />{employee.has_login && <Badge tone="brand">Has login</Badge>}</div><p className="mt-1 text-sm text-slate-500">{employee.employee_code} · {employee.email || 'No work email'} · {employee.mobile}</p></div></Card>
        <Tabs tabs={tabs} active={tab} onChange={setTab} label="Profile sections" />
        <Card>{panels[tab]}</Card>
    </section>;
}
