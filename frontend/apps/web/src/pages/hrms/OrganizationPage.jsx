import React, { useEffect, useState } from 'react';
import { Alert, Button, Card, PageHeader, SelectField, Tabs } from '../../components/ui/index.jsx';
import ReportingHierarchy from './ReportingHierarchy.jsx';
import ResourceManager, { HRMS_API, useLookup } from './ResourceManager.jsx';

const company = { endpoint: 'companies', label: (row) => `${row.name} (${row.code})` };
const department = { endpoint: 'departments', label: (row) => `${row.name} (${row.code})` };
const cell = (value) => value || '—';
const name = (row, sub) => <><span className="font-semibold text-slate-900">{row.name}</span>{sub && <span className="mt-0.5 block text-xs text-slate-500">{sub}</span>}</>;
const mono = 'font-mono text-xs text-slate-600';

const configs = {
    Companies: {
        title: 'Companies', singular: 'Company', endpoint: 'companies', permission: 'companies', emptyDescription: 'Register the legal entities you run payroll and HR for.',
        columns: [
            { label: 'Company', className: '', render: (row) => name(row, `${row.branches_count ?? 0} branches · ${row.departments_count ?? 0} departments`) },
            { label: 'Code', className: mono, render: (row) => row.code },
            { label: 'Contact', render: (row) => cell(row.email || row.phone) },
            { label: 'City', render: (row) => cell(row.city) },
        ],
        fields: [
            { name: 'name', label: 'Company name', required: true, maxLength: 150 },
            { name: 'code', label: 'Company code', required: true, maxLength: 30, upper: true },
            { name: 'registration_number', label: 'Registration number', maxLength: 100 },
            { name: 'tax_number', label: 'PAN / GST number', maxLength: 100 },
            { name: 'incorporation_date', label: 'Incorporation date', type: 'date' },
            { name: 'email', label: 'Email', type: 'email', maxLength: 190 },
            { name: 'phone', label: 'Phone', maxLength: 30 },
            { name: 'website', label: 'Website', type: 'url', maxLength: 190 },
            { name: 'address', label: 'Address', type: 'textarea', maxLength: 1000, wide: true },
            { name: 'city', label: 'City', maxLength: 100 },
            { name: 'state', label: 'State', maxLength: 100 },
            { name: 'country', label: 'Country', maxLength: 100 },
            { name: 'postal_code', label: 'Postal code', maxLength: 20 },
            { name: 'logo', label: 'Logo (PNG, JPG or WebP, up to 2 MB)', type: 'file', accept: 'image/png,image/jpeg,image/webp', endpoint: 'logo', wide: true },
            { name: 'is_active', label: 'Active', type: 'checkbox' },
        ],
    },
    Branches: {
        title: 'Branches', singular: 'Branch', endpoint: 'branches', permission: 'branches', emptyDescription: 'Add the locations your company operates from.',
        filters: [{ name: 'company_id', label: 'Company', lookup: company }],
        columns: [
            { label: 'Branch', className: '', render: (row) => name(row, row.company?.name) },
            { label: 'Code', className: mono, render: (row) => row.code },
            { label: 'Contact person', render: (row) => cell(row.contact_person) },
            { label: 'Contact number', render: (row) => cell(row.contact_number) },
        ],
        fields: [
            { name: 'company_id', label: 'Company', type: 'select', required: true, lookup: company, placeholder: 'Select a company' },
            { name: 'name', label: 'Branch name', required: true, maxLength: 150 },
            { name: 'code', label: 'Branch code', required: true, maxLength: 30, upper: true },
            { name: 'contact_person', label: 'Contact person', maxLength: 150 },
            { name: 'contact_number', label: 'Contact number', maxLength: 30 },
            { name: 'address', label: 'Address', type: 'textarea', maxLength: 1000, wide: true },
            { name: 'city', label: 'City', maxLength: 100 },
            { name: 'state', label: 'State', maxLength: 100 },
            { name: 'country', label: 'Country', maxLength: 100 },
            { name: 'postal_code', label: 'Postal code', maxLength: 20 },
            { name: 'is_active', label: 'Active', type: 'checkbox' },
        ],
    },
    Departments: {
        title: 'Departments', singular: 'Department', endpoint: 'departments', permission: 'departments', emptyDescription: 'Create departments to group designations and employees.',
        filters: [{ name: 'company_id', label: 'Company', lookup: company }],
        columns: [
            { label: 'Department', className: '', render: (row) => name(row, row.company?.name) },
            { label: 'Code', className: mono, render: (row) => row.code },
            { label: 'Designations', render: (row) => row.designations_count ?? 0 },
            { label: 'Head', render: (row) => cell(row.head?.name) },
            { label: 'Description', className: 'max-w-xs text-slate-600', render: (row) => cell(row.description) },
        ],
        fields: [
            { name: 'company_id', label: 'Company', type: 'select', required: true, lookup: company, placeholder: 'Select a company' },
            { name: 'name', label: 'Department name', required: true, maxLength: 150 },
            { name: 'code', label: 'Department code', required: true, maxLength: 30, upper: true },
            { name: 'head_employee_id', label: 'Department head', type: 'select', resets: 'company_id', lookup: { endpoint: 'employees', label: (row) => `${row.full_name} (${row.employee_code})`, params: (form) => ({ company_id: form.company_id || 0 }) }, placeholder: 'No department head' },
            { name: 'description', label: 'Description', type: 'textarea', maxLength: 2000, wide: true },
            { name: 'is_active', label: 'Active', type: 'checkbox' },
        ],
    },
    Designations: {
        title: 'Designations', singular: 'Designation', endpoint: 'designations', permission: 'designations', emptyDescription: 'Define the job titles used across departments.',
        filters: [{ name: 'company_id', label: 'Company', lookup: company }, { name: 'department_id', label: 'Department', lookup: department }],
        columns: [
            { label: 'Designation', className: '', render: (row) => name(row, row.company?.name) },
            { label: 'Department', render: (row) => cell(row.department?.name) },
            { label: 'Description', className: 'max-w-xs text-slate-600', render: (row) => cell(row.description) },
        ],
        fields: [
            { name: 'company_id', label: 'Company', type: 'select', required: true, lookup: company, placeholder: 'Select a company' },
            { name: 'department_id', label: 'Department', type: 'select', resets: 'company_id', lookup: { ...department, params: (form) => ({ company_id: form.company_id || 0 }) }, placeholder: 'No specific department' },
            { name: 'name', label: 'Designation name', required: true, maxLength: 150, wide: true },
            { name: 'description', label: 'Description', type: 'textarea', maxLength: 2000, wide: true },
            { name: 'is_active', label: 'Active', type: 'checkbox' },
        ],
    },
    Grades: {
        title: 'Employee grades', singular: 'Grade', endpoint: 'grades', permission: 'grades', emptyDescription: 'Create grades to classify employee levels.',
        columns: [
            { label: 'Grade', className: '', render: (row) => name(row) },
            { label: 'Code', className: mono, render: (row) => row.code },
            { label: 'Level', render: (row) => row.level },
            { label: 'Description', className: 'max-w-xs text-slate-600', render: (row) => cell(row.description) },
        ],
        fields: [
            { name: 'name', label: 'Grade name', required: true, maxLength: 100 },
            { name: 'code', label: 'Grade code', required: true, maxLength: 30, upper: true },
            { name: 'level', label: 'Level (higher = more senior)', type: 'number', min: 0 },
            { name: 'description', label: 'Description', type: 'textarea', maxLength: 2000, wide: true },
            { name: 'is_active', label: 'Active', type: 'checkbox' },
        ],
    },
};

/** Lets HR admins limit which companies and branches a user can see in HRMS. */
function AccessScope({ api, permissions }) {
    const canManage = permissions.includes('hrms.settings.manage');
    const [users, setUsers] = useState([]);
    const [userId, setUserId] = useState('');
    const [scopes, setScopes] = useState([]);
    const [notice, setNotice] = useState('');
    const [error, setError] = useState('');
    const companies = useLookup(api, company);
    const branches = useLookup(api, { endpoint: 'branches', label: (row) => `${row.name} (${row.company?.code ?? ''})`, params: () => ({}) });

    useEffect(() => { api.request('/api/v1/users?per_page=100').then((response) => setUsers(response.data ?? [])).catch((exception) => setError(exception.message)); }, [api]);
    useEffect(() => {
        if (!userId) { setScopes([]); return; }
        api.request(`${HRMS_API}/settings/user-scopes/${userId}`).then((response) => { setScopes(response.data ?? []); setError(''); }).catch((exception) => setError(exception.message));
    }, [api, userId]);

    async function save() {
        setError(''); setNotice('');
        try {
            const response = await api.request(`${HRMS_API}/settings/user-scopes/${userId}`, { method: 'PUT', body: JSON.stringify({ scopes }) });
            setScopes(response.data ?? []);
            setNotice('Access scope saved.');
        } catch (exception) {
            setError(exception.errors ? Object.values(exception.errors).flat()[0] : exception.message);
        }
    }

    const update = (index, patch) => setScopes((current) => current.map((row, position) => (position === index ? { ...row, ...patch } : row)));

    return <Card className="space-y-4">
        <div><h3 className="font-semibold text-slate-900">Data access scope</h3><p className="mt-1 text-sm text-slate-500">Choose which companies and branches a user can see in HRMS. A user with no scope sees no company data; “All companies” grants unrestricted access.</p></div>
        {notice && <Alert tone="success">{notice}</Alert>}{error && <Alert>{error}</Alert>}
        <SelectField label="User" value={userId} onChange={(event) => setUserId(event.target.value)}><option value="">Select a user</option>{users.map((user) => <option key={user.id} value={user.id}>{user.name} ({user.email})</option>)}</SelectField>
        {userId && <div className="space-y-3">
            {scopes.length === 0 && <p className="text-sm text-slate-500">No scope assigned — this user cannot see company-scoped HR data.</p>}
            {scopes.map((row, index) => <div key={index} className="flex flex-wrap items-end gap-3 rounded-xl border border-slate-100 p-3">
                <SelectField label="Company" value={row.company_id ?? ''} onChange={(event) => update(index, { company_id: event.target.value ? Number(event.target.value) : null, branch_id: null })} disabled={!canManage}><option value="">All companies</option>{companies.map((option) => <option key={option.value} value={option.value}>{option.label}</option>)}</SelectField>
                <SelectField label="Branch" value={row.branch_id ?? ''} onChange={(event) => update(index, { branch_id: event.target.value ? Number(event.target.value) : null })} disabled={!canManage || !row.company_id}><option value="">All branches</option>{branches.filter((option) => !row.company_id || option.row.company_id === row.company_id).map((option) => <option key={option.value} value={option.value}>{option.label}</option>)}</SelectField>
                {canManage && <Button variant="secondary" size="small" onClick={() => setScopes((current) => current.filter((_, position) => position !== index))}>Remove</Button>}
            </div>)}
            {canManage && <div className="flex gap-2"><Button variant="secondary" onClick={() => setScopes((current) => [...current, { company_id: null, branch_id: null }])}>Add scope</Button><Button onClick={save}>Save scope</Button></div>}
        </div>}
    </Card>;
}

const tabOrder = [['Companies', 'hrms.companies.view'], ['Branches', 'hrms.branches.view'], ['Departments', 'hrms.departments.view'], ['Designations', 'hrms.designations.view'], ['Grades', 'hrms.grades.view'], ['Reporting Hierarchy', 'hrms.employees.view'], ['Access Scope', 'hrms.settings.view']];

export default function OrganizationPage({ api, permissions }) {
    const tabs = tabOrder.filter(([, permission]) => permissions.includes(permission)).map(([label]) => label);
    const [active, setActive] = useState(tabs[0]);

    return <section className="space-y-5">
        <PageHeader breadcrumb={`HRMS / Organization / ${active}`} title="Organization Management" description="Maintain companies, branches, departments, designations and grades." />
        <Tabs tabs={tabs} active={active} onChange={setActive} label="Organization sections" />
        {active === 'Access Scope'
            ? <AccessScope api={api} permissions={permissions} />
            : active === 'Reporting Hierarchy'
                ? <ReportingHierarchy api={api} />
                : <ResourceManager key={active} api={api} permissions={permissions} config={configs[active]} />}
    </section>;
}
