import React, { useEffect, useState } from 'react';
import { Alert, Button, Card, FormSection, IconButton, LoadingState, PageHeader, Tabs, TextField } from '../../../components/ui/index.jsx';
import { HRMS_API, useLookup } from '../ResourceManager.jsx';
import { BLOOD_GROUPS, DOCUMENT_CATEGORIES, EMPLOYMENT_TYPES, GENDERS, MARITAL, STATUSES, firstError, labelOf, saveFile } from './shared.jsx';

const emptyAddress = { line: '', city: '', state: '', country: '', postal_code: '' };
const emptyForm = {
    first_name: '', middle_name: '', last_name: '', gender: '', date_of_birth: '', marital_status: '', blood_group: '', email: '', personal_email: '', mobile: '',
    company_id: '', branch_id: '', department_id: '', designation_id: '', grade_id: '', shift_id: '', reporting_manager_id: '', secondary_manager_id: '',
    employment_type: 'full_time', joining_date: '', probation_months: 0, confirmation_date: '', work_location: '', status: 'active', effective_date: '', change_reason: '',
    addresses: { current: { ...emptyAddress }, permanent: { ...emptyAddress } },
    pan_number: '', aadhaar_number: '', passport_number: '', other_id_type: '', other_id_number: '',
    bank: { bank_name: '', account_holder_name: '', account_number: '', ifsc_code: '', branch_name: '' },
    emergency_contacts: [], education: [], experiences: [],
};

const TAB_OF = (field) => {
    if (/^(first_name|middle_name|last_name|gender|date_of_birth|marital_status|blood_group|email|personal_email|mobile)$/.test(field)) return 'Personal';
    if (/^addresses/.test(field)) return 'Address';
    if (/^(pan_number|aadhaar_number|passport_number|other_id)/.test(field)) return 'Identity';
    if (/^bank/.test(field)) return 'Bank';
    if (/^emergency/.test(field)) return 'Emergency';
    if (/^(education|experiences)/.test(field)) return 'Education & Experience';
    return 'Employment';
};

const nullable = (value) => (value === '' || value === undefined ? null : value);
const isBlank = (object) => Object.values(object ?? {}).every((value) => value === '' || value == null);

function hydrate(employee) {
    return {
        ...emptyForm,
        ...Object.fromEntries(Object.keys(emptyForm).filter((key) => employee[key] != null && typeof emptyForm[key] !== 'object').map((key) => [key, employee[key]])),
        addresses: { current: { ...emptyAddress, ...(employee.addresses?.current ?? {}) }, permanent: { ...emptyAddress, ...(employee.addresses?.permanent ?? {}) } },
        pan_number: employee.identity?.restricted ? '' : employee.identity?.pan_number ?? '',
        aadhaar_number: employee.identity?.restricted ? '' : employee.identity?.aadhaar_number ?? '',
        passport_number: employee.identity?.restricted ? '' : employee.identity?.passport_number ?? '',
        other_id_type: employee.identity?.other_id_type ?? '',
        other_id_number: employee.identity?.restricted ? '' : employee.identity?.other_id_number ?? '',
        bank: { ...emptyForm.bank, ...(employee.bank ?? {}) },
        emergency_contacts: employee.emergency_contacts ?? [],
        education: employee.education ?? [],
        experiences: employee.experiences ?? [],
    };
}

function Select({ label, name, value, onChange, options, required, error, placeholder = 'Select', wide }) {
    return <label className={`block text-sm font-medium text-slate-700 ${wide ? 'sm:col-span-2' : ''}`}>{label}{required && <span className="text-rose-600"> *</span>}
        <select className={`field ${error ? 'border-rose-500' : ''}`} name={name} required={required} value={value ?? ''} onChange={(event) => onChange(event.target.value)}><option value="">{placeholder}</option>{options.map((option) => <option key={option.value} value={option.value}>{option.label}</option>)}</select>
        {error && <span className="mt-1 block text-xs text-rose-600">{error}</span>}</label>;
}

export default function EmployeeForm({ api, permissions, employeeId, onDone, onCancel }) {
    const editing = Boolean(employeeId);
    const canBank = permissions.includes('hrms.employees.view-bank');
    const canIdentity = permissions.includes('hrms.employees.view-identity');
    const canSalary = permissions.includes('hrms.salary.view');
    const canDocuments = permissions.includes('hrms.documents.create');
    const tabs = ['Personal', 'Employment', 'Address', ...(canIdentity ? ['Identity'] : []), ...(canBank ? ['Bank'] : []), 'Emergency', 'Education & Experience', ...(canDocuments ? ['Documents'] : [])];
    const [tab, setTab] = useState('Personal');
    const [form, setForm] = useState(emptyForm);
    const [original, setOriginal] = useState(null);
    const [queue, setQueue] = useState([]);
    const [existingDocuments, setExistingDocuments] = useState([]);
    const [errors, setErrors] = useState({});
    const [error, setError] = useState('');
    const [loading, setLoading] = useState(editing);
    const [saving, setSaving] = useState(false);
    const [photo, setPhoto] = useState(null);

    const companies = useLookup(api, { endpoint: 'companies', label: (row) => `${row.name} (${row.code})` });
    const branches = useLookup(api, { endpoint: 'branches', label: (row) => row.name, params: () => ({ company_id: form.company_id || 0 }) });
    const departments = useLookup(api, { endpoint: 'departments', label: (row) => row.name, params: () => ({ company_id: form.company_id || 0 }) });
    const designations = useLookup(api, { endpoint: 'designations', label: (row) => row.name, params: () => ({ company_id: form.company_id || 0, department_id: form.department_id || '' }) });
    const shifts = useLookup(api, { endpoint: 'shifts', label: (row) => `${row.name} (${row.start_time}–${row.end_time})`, params: () => ({ company_id: form.company_id }) }, form);
    const grades = useLookup(api, { endpoint: 'grades', label: (row) => `${row.name} (${row.code})` });
    const managers = useLookup(api, { endpoint: 'employees', label: (row) => `${row.full_name} (${row.employee_code})`, params: () => ({ company_id: form.company_id || 0, status: 'active' }) });

    useEffect(() => {
        if (!editing) return;
        api.request(`${HRMS_API}/employees/${employeeId}`).then((response) => { setForm(hydrate(response.data)); setOriginal(response.data); })
            .catch((exception) => setError(exception.message)).finally(() => setLoading(false));
        if (permissions.includes('hrms.documents.view')) api.request(`${HRMS_API}/employees/${employeeId}/documents`).then((response) => setExistingDocuments(response.data ?? [])).catch(() => {});
    }, [api, employeeId]);

    const set = (name, value) => setForm((current) => ({ ...current, [name]: value }));
    const setNested = (group, name, value) => setForm((current) => ({ ...current, [group]: { ...current[group], [name]: value } }));
    const setAddress = (type, name, value) => setForm((current) => ({ ...current, addresses: { ...current.addresses, [type]: { ...current.addresses[type], [name]: value } } }));
    const setRow = (group, index, name, value) => setForm((current) => ({ ...current, [group]: current[group].map((row, position) => (position === index ? { ...row, [name]: value } : row)) }));
    const addRow = (group, row) => setForm((current) => ({ ...current, [group]: [...current[group], row] }));
    const removeRow = (group, index) => setForm((current) => ({ ...current, [group]: current[group].filter((_, position) => position !== index) }));
    const err = (name) => errors[name]?.[0];
    const text = (label, name, extra = {}) => <TextField label={label} name={name} value={form[name] ?? ''} error={err(name)} onChange={(event) => set(name, extra.upper ? event.target.value.toUpperCase() : event.target.value)} {...extra} upper={undefined} />;

    function changeCompany(value) {
        setForm((current) => ({ ...current, company_id: value, branch_id: '', department_id: '', designation_id: '', reporting_manager_id: '', secondary_manager_id: '' }));
    }

    function buildPayload() {
        const payload = {
            first_name: form.first_name, middle_name: nullable(form.middle_name), last_name: form.last_name, gender: form.gender, date_of_birth: form.date_of_birth,
            marital_status: nullable(form.marital_status), blood_group: nullable(form.blood_group), email: nullable(form.email), personal_email: nullable(form.personal_email), mobile: form.mobile,
            company_id: Number(form.company_id), branch_id: Number(form.branch_id), department_id: Number(form.department_id), designation_id: Number(form.designation_id),
            grade_id: form.grade_id ? Number(form.grade_id) : null, shift_id: form.shift_id ? Number(form.shift_id) : null, reporting_manager_id: form.reporting_manager_id ? Number(form.reporting_manager_id) : null, secondary_manager_id: form.secondary_manager_id ? Number(form.secondary_manager_id) : null,
            employment_type: form.employment_type, joining_date: form.joining_date, probation_months: Number(form.probation_months) || 0, confirmation_date: nullable(form.confirmation_date),
            work_location: nullable(form.work_location), status: form.status,
            addresses: { current: isBlank(form.addresses.current) ? null : form.addresses.current, permanent: isBlank(form.addresses.permanent) ? null : form.addresses.permanent },
            emergency_contacts: form.emergency_contacts,
            education: form.education.map((row) => ({ ...row, passing_year: row.passing_year ? Number(row.passing_year) : null })),
            experiences: form.experiences.map((row) => ({ previous_company: row.previous_company, previous_designation: nullable(row.previous_designation), from_date: nullable(row.from_date), to_date: nullable(row.to_date), ...(canSalary ? { previous_salary: nullable(row.previous_salary) } : {}) })),
        };
        if (editing) { payload.effective_date = nullable(form.effective_date); payload.change_reason = nullable(form.change_reason); }
        if (canIdentity) Object.assign(payload, { pan_number: nullable(form.pan_number), aadhaar_number: nullable(form.aadhaar_number), passport_number: nullable(form.passport_number), other_id_type: nullable(form.other_id_type), other_id_number: nullable(form.other_id_number) });
        if (canBank) payload.bank = isBlank(form.bank) ? null : { ...form.bank, branch_name: nullable(form.bank.branch_name) };
        return payload;
    }

    async function save(event) {
        event.preventDefault();
        setSaving(true);
        setError('');
        setErrors({});
        let savedId = employeeId;
        try {
            const response = await api.request(editing ? `${HRMS_API}/employees/${employeeId}` : `${HRMS_API}/employees`, { method: editing ? 'PUT' : 'POST', body: JSON.stringify(buildPayload()) });
            savedId = response.data.id;
        } catch (exception) {
            const fields = exception.errors ?? {};
            setErrors(fields);
            setError(firstError(fields) ?? exception.message);
            const first = Object.keys(fields)[0];
            if (first) setTab(TAB_OF(first));
            setSaving(false);
            return;
        }

        const problems = [];
        if (photo) {
            try { const body = new FormData(); body.append('photo', photo); await api.request(`${HRMS_API}/employees/${savedId}/photo`, { method: 'POST', body }); } catch (exception) { problems.push(`Photo: ${firstError(exception.errors) ?? exception.message}`); }
        }
        for (const item of queue) {
            try {
                const body = new FormData();
                body.append('file', item.file); body.append('category', item.category);
                if (item.expiry_date) body.append('expiry_date', item.expiry_date);
                await api.request(`${HRMS_API}/employees/${savedId}/documents`, { method: 'POST', body });
            } catch (exception) { problems.push(`${item.file.name}: ${firstError(exception.errors) ?? exception.message}`); }
        }
        setSaving(false);
        onDone(savedId, editing ? 'Employee updated.' : 'Employee created.', problems);
    }

    async function removeDocument(document) {
        try {
            await api.request(`${HRMS_API}/employees/${employeeId}/documents/${document.id}`, { method: 'DELETE' });
            setExistingDocuments((current) => current.filter((item) => item.id !== document.id));
        } catch (exception) { setError(exception.message); }
    }

    if (loading) return <LoadingState label="Loading employee…" />;

    const personal = <FormSection title="Personal information">
        {editing ? <TextField label="Employee ID" value={original?.employee_code ?? ''} readOnly disabled /> : <TextField label="Employee ID" value="Generated automatically on save" readOnly disabled />}
        {text('First name', 'first_name', { required: true, maxLength: 100 })}
        {text('Middle name', 'middle_name', { maxLength: 100 })}
        {text('Last name', 'last_name', { required: true, maxLength: 100 })}
        <Select label="Gender" name="gender" required value={form.gender} onChange={(value) => set('gender', value)} options={GENDERS} error={err('gender')} />
        {text('Date of birth', 'date_of_birth', { type: 'date', required: true })}
        <Select label="Marital status" name="marital_status" value={form.marital_status} onChange={(value) => set('marital_status', value)} options={MARITAL} />
        <Select label="Blood group" name="blood_group" value={form.blood_group} onChange={(value) => set('blood_group', value)} options={BLOOD_GROUPS} />
        {text('Work email', 'email', { type: 'email', maxLength: 190 })}
        {text('Personal email', 'personal_email', { type: 'email', maxLength: 190 })}
        {text('Mobile number', 'mobile', { required: true, maxLength: 30 })}
        <label className="block text-sm font-medium text-slate-700 sm:col-span-2">Profile photo (PNG, JPG or WebP, up to 2 MB)<input className="field" type="file" accept="image/png,image/jpeg,image/webp" onChange={(event) => setPhoto(event.target.files?.[0] ?? null)} /></label>
    </FormSection>;

    const employment = <FormSection title="Employment information">
        <Select label="Company" name="company_id" required value={form.company_id} onChange={changeCompany} options={companies} error={err('company_id')} placeholder="Select a company" />
        <Select label="Branch" name="branch_id" required value={form.branch_id} onChange={(value) => set('branch_id', value)} options={branches} error={err('branch_id')} placeholder={form.company_id ? 'Select a branch' : 'Choose a company first'} />
        <Select label="Department" name="department_id" required value={form.department_id} onChange={(value) => setForm((current) => ({ ...current, department_id: value, designation_id: '' }))} options={departments} error={err('department_id')} placeholder={form.company_id ? 'Select a department' : 'Choose a company first'} />
        <Select label="Designation" name="designation_id" required value={form.designation_id} onChange={(value) => set('designation_id', value)} options={designations} error={err('designation_id')} placeholder={form.company_id ? 'Select a designation' : 'Choose a company first'} />
        <Select label="Shift" name="shift_id" value={form.shift_id} onChange={(value) => set('shift_id', value)} options={shifts} placeholder="Company default shift" />
        <Select label="Employee grade" name="grade_id" value={form.grade_id} onChange={(value) => set('grade_id', value)} options={grades} placeholder="No grade" />
        <Select label="Employment type" name="employment_type" required value={form.employment_type} onChange={(value) => set('employment_type', value)} options={EMPLOYMENT_TYPES} error={err('employment_type')} />
        <Select label="Reporting manager" name="reporting_manager_id" value={form.reporting_manager_id} onChange={(value) => set('reporting_manager_id', value)} options={managers.filter((option) => option.value !== employeeId)} error={err('reporting_manager_id')} placeholder="No reporting manager" />
        <Select label="Secondary reporting manager" name="secondary_manager_id" value={form.secondary_manager_id} onChange={(value) => set('secondary_manager_id', value)} options={managers.filter((option) => option.value !== employeeId)} error={err('secondary_manager_id')} placeholder="None" />
        {text('Joining date', 'joining_date', { type: 'date', required: true })}
        {text('Probation period (months)', 'probation_months', { type: 'number', min: 0, max: 36 })}
        {text('Confirmation date', 'confirmation_date', { type: 'date' })}
        {text('Work location', 'work_location', { maxLength: 150 })}
        <Select label="Employee status" name="status" value={form.status} onChange={(value) => set('status', value)} options={STATUSES} error={err('status')} />
        {editing && <><TextField label="Effective date of change" type="date" value={form.effective_date} onChange={(event) => set('effective_date', event.target.value)} /><TextField label="Reason for change" maxLength={255} value={form.change_reason} onChange={(event) => set('change_reason', event.target.value)} /></>}
    </FormSection>;

    const addressBlock = (type, title) => <FormSection title={title}>
        <label className="block text-sm font-medium text-slate-700 sm:col-span-2">Address<textarea className="field min-h-20" maxLength={1000} value={form.addresses[type].line} onChange={(event) => setAddress(type, 'line', event.target.value)} /></label>
        <TextField label="City" value={form.addresses[type].city} onChange={(event) => setAddress(type, 'city', event.target.value)} />
        <TextField label="State" value={form.addresses[type].state} onChange={(event) => setAddress(type, 'state', event.target.value)} />
        <TextField label="Country" value={form.addresses[type].country} onChange={(event) => setAddress(type, 'country', event.target.value)} />
        <TextField label="Postal code" maxLength={20} value={form.addresses[type].postal_code} onChange={(event) => setAddress(type, 'postal_code', event.target.value)} />
    </FormSection>;

    const rowEditor = (group, title, blank, fields, noun) => <FormSection title={title}>
        {form[group].map((row, index) => <div key={index} className="grid gap-3 rounded-xl border border-slate-100 p-4 sm:col-span-2 sm:grid-cols-2">
            {fields.filter((field) => !field.hidden).map((field) => <TextField key={field.name} label={field.label} type={field.type ?? 'text'} required={field.required} maxLength={field.maxLength} value={row[field.name] ?? ''} error={err(`${group}.${index}.${field.name}`)} onChange={(event) => setRow(group, index, field.name, event.target.value)} />)}
            <div className="sm:col-span-2"><Button type="button" variant="secondary" size="small" onClick={() => removeRow(group, index)}>Remove {noun}</Button></div>
        </div>)}
        <div className="sm:col-span-2"><Button type="button" variant="secondary" onClick={() => addRow(group, blank)}>Add {noun}</Button></div>
    </FormSection>;

    const documents = <FormSection title="Documents" description="PDF, image or Word files up to 10 MB. Files are stored privately.">
        {existingDocuments.map((document) => <div key={document.id} className="flex items-center justify-between rounded-xl border border-slate-100 px-4 py-3 text-sm sm:col-span-2"><span><span className="font-semibold text-slate-800">{labelOf(DOCUMENT_CATEGORIES, document.category)}</span><span className="ml-2 text-slate-500">{document.original_name}</span></span><span className="flex gap-1">{original?.abilities?.download_documents && <IconButton icon="copy" label={`Download ${document.original_name}`} onClick={() => saveFile(api, `${HRMS_API}/employees/${employeeId}/documents/${document.id}`, document.original_name).catch((exception) => setError(exception.message))} />}{original?.abilities?.manage_documents && <IconButton icon="trash" tone="danger" label={`Delete ${document.original_name}`} onClick={() => removeDocument(document)} />}</span></div>)}
        {queue.map((item, index) => <div key={index} className="flex items-center justify-between rounded-xl border border-dashed border-blue-200 bg-blue-50/50 px-4 py-3 text-sm sm:col-span-2"><span><span className="font-semibold text-slate-800">{labelOf(DOCUMENT_CATEGORIES, item.category)}</span><span className="ml-2 text-slate-500">{item.file.name} · uploads when you save</span></span><IconButton icon="trash" tone="danger" label={`Remove ${item.file.name}`} onClick={() => setQueue((current) => current.filter((_, position) => position !== index))} /></div>)}
        <DocumentAdder onAdd={(item) => setQueue((current) => [...current, item])} />
    </FormSection>;

    const panels = {
        Personal: personal,
        Employment: employment,
        Address: <div className="space-y-6">{addressBlock('current', 'Current address')}{addressBlock('permanent', 'Permanent address')}</div>,
        Identity: <FormSection title="Identity information" description="Stored encrypted. Only users with identity access can see or change these.">
            {text('PAN', 'pan_number', { maxLength: 10, upper: true, placeholder: 'ABCDE1234F' })}{text('Aadhaar', 'aadhaar_number', { maxLength: 14, placeholder: '12 digits' })}{text('Passport', 'passport_number', { maxLength: 12, upper: true })}{text('Other ID type', 'other_id_type', { maxLength: 60 })}{text('Other ID number', 'other_id_number', { maxLength: 60 })}
        </FormSection>,
        Bank: <FormSection title="Bank information" description="Account numbers are stored encrypted. Leave all fields blank to remove bank details.">
            <TextField label="Bank name" value={form.bank.bank_name} error={err('bank.bank_name')} onChange={(event) => setNested('bank', 'bank_name', event.target.value)} />
            <TextField label="Account holder name" value={form.bank.account_holder_name} error={err('bank.account_holder_name')} onChange={(event) => setNested('bank', 'account_holder_name', event.target.value)} />
            <TextField label="Account number" inputMode="numeric" maxLength={20} value={form.bank.account_number} error={err('bank.account_number')} onChange={(event) => setNested('bank', 'account_number', event.target.value.replace(/\D/g, ''))} />
            <TextField label="IFSC code" maxLength={11} value={form.bank.ifsc_code} error={err('bank.ifsc_code')} onChange={(event) => setNested('bank', 'ifsc_code', event.target.value.toUpperCase())} />
            <TextField label="Branch name" value={form.bank.branch_name} onChange={(event) => setNested('bank', 'branch_name', event.target.value)} />
        </FormSection>,
        Emergency: rowEditor('emergency_contacts', 'Emergency contacts', { name: '', relationship: '', mobile: '', address: '' }, [{ name: 'name', label: 'Contact person', required: true }, { name: 'relationship', label: 'Relationship', required: true }, { name: 'mobile', label: 'Mobile number', required: true }, { name: 'address', label: 'Address' }], 'contact'),
        'Education & Experience': <div className="space-y-6">
            {rowEditor('education', 'Education', { qualification: '', institution: '', passing_year: '', grade: '' }, [{ name: 'qualification', label: 'Qualification', required: true }, { name: 'institution', label: 'Institution', required: true }, { name: 'passing_year', label: 'Passing year', type: 'number' }, { name: 'grade', label: 'Grade / percentage' }], 'qualification')}
            {rowEditor('experiences', 'Previous experience', { previous_company: '', previous_designation: '', from_date: '', to_date: '', previous_salary: '' }, [{ name: 'previous_company', label: 'Previous company', required: true }, { name: 'previous_designation', label: 'Previous designation' }, { name: 'from_date', label: 'From', type: 'date' }, { name: 'to_date', label: 'To', type: 'date' }, { name: 'previous_salary', label: 'Previous salary (annual)', type: 'number', hidden: !canSalary }], 'experience')}
        </div>,
        Documents: documents,
    };

    return <form onSubmit={save} className="space-y-5">
        <PageHeader breadcrumb={`HRMS / Employees / ${editing ? 'Edit' : 'Add'}`} title={editing ? `Edit ${original?.full_name ?? 'employee'}` : 'Add Employee'} description="Complete each section, then save. Required fields are marked with an asterisk." />
        {error && <Alert>{error}</Alert>}
        <Tabs tabs={tabs} active={tab} onChange={setTab} label="Employee sections" />
        <Card>{panels[tab]}</Card>
        <div className="flex flex-wrap justify-end gap-2"><Button type="button" variant="secondary" onClick={onCancel}>Cancel</Button><Button disabled={saving}>{saving ? 'Saving…' : editing ? 'Update Employee' : 'Create Employee'}</Button></div>
    </form>;
}

function DocumentAdder({ onAdd }) {
    const [category, setCategory] = useState('resume');
    const [expiry, setExpiry] = useState('');
    const [file, setFile] = useState(null);
    const [key, setKey] = useState(0);

    return <div className="grid gap-3 rounded-xl border border-slate-100 p-4 sm:col-span-2 sm:grid-cols-4">
        <Select label="Category" value={category} onChange={setCategory} options={DOCUMENT_CATEGORIES} />
        <TextField label="Expiry date (optional)" type="date" value={expiry} onChange={(event) => setExpiry(event.target.value)} />
        <label className="block text-sm font-medium text-slate-700 sm:col-span-2">File<input key={key} className="field" type="file" accept=".pdf,.jpg,.jpeg,.png,.webp,.doc,.docx" onChange={(event) => setFile(event.target.files?.[0] ?? null)} /></label>
        <div className="sm:col-span-4"><Button type="button" variant="secondary" disabled={!file} onClick={() => { onAdd({ category, expiry_date: expiry, file }); setFile(null); setExpiry(''); setKey((value) => value + 1); }}>Add document</Button></div>
    </div>;
}
