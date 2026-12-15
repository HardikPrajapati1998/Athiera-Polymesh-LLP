import React, { useEffect, useMemo, useState } from 'react';
import { createRoot } from 'react-dom/client';
import { createApiClient } from '../../../packages/api-client/index.js';
import { defaultTheme, normalizeTheme, themeSettingKey } from '../../../packages/brand/theme.js';
import AuthPage from './pages/auth/AuthPage.jsx';
import ThemeSettings from './pages/settings/ThemeSettings.jsx';
import MainLayout from './components/layout/MainLayout.jsx';
import { Alert, Badge, Button, Card, DataTable, EmptyState, FilterBar, Icon, LoadingState, PageHeader, Pagination, SearchInput, SelectField, StatusBadge, TextField, PageSizeSelect } from './components/ui/index.jsx';
import RoleManagementPage from './pages/access/RoleManagementPage.jsx';
import UserRoleAssignmentPage from './pages/access/UserRoleAssignmentPage.jsx';
import ModuleManagementPage from './pages/access/ModuleManagementPage.jsx';
import PermissionRegistryPage from './pages/access/PermissionRegistryPage.jsx';
import AttendancePage from './pages/hrms/AttendancePage.jsx';
import ShiftsPage from './pages/hrms/ShiftsPage.jsx';
import PayrollPage from './pages/hrms/PayrollPage.jsx';
import ExpensePage from './pages/hrms/ExpensePage.jsx';
import PerformancePage from './pages/hrms/PerformancePage.jsx';
import TrainingPage from './pages/hrms/TrainingPage.jsx';
import DocumentsPage from './pages/hrms/DocumentsPage.jsx';
import SeparationPage from './pages/hrms/SeparationPage.jsx';
import DashboardPage from './pages/hrms/DashboardPage.jsx';
import ReportsPage from './pages/hrms/ReportsPage.jsx';
import SettingsPage from './pages/hrms/SettingsPage.jsx';
import LeavePage from './pages/hrms/LeavePage.jsx';
import OnboardingPage from './pages/hrms/OnboardingPage.jsx';
import RecruitmentPage from './pages/hrms/RecruitmentPage.jsx';
import OrganizationPage from './pages/hrms/OrganizationPage.jsx';
import ErpPages from './pages/erp/ErpPages.jsx';
import EmployeePages from './pages/hrms/employees/EmployeePages.jsx';
import { filterNavigationByPermission, flatNavigation, navigationGroups } from '../../../packages/navigation/index.js';
import { applyTheme, readSavedMode, saveMode } from './theme/theme-manager.js';
import { normalizeBranding } from './theme/branding-config.js';

const navigation = flatNavigation;
const resourceMap = {
    Users: { endpoint: '/api/v1/users', title: 'User management', create: 'core.users.create' },
    Roles: { endpoint: '/api/v1/roles', title: 'Role management', create: 'core.roles.create' },
    Permissions: { endpoint: '/api/v1/permissions', title: 'Permission registry', create: 'core.permissions.create' },
    'Audit log': { endpoint: '/api/v1/audit-logs', title: 'Audit log' },
    Settings: { endpoint: '/api/v1/settings', title: 'ERP settings', create: 'core.settings.manage' },
};

function Dashboard({ account, api, onSignOut, theme, brand, mode, onSaveTheme, onSaveBrand, onToggleTheme }) {
    const permissions = account.permissions ?? [];
    const [active, setActive] = useState(() => (permissions.includes('erp.dashboard.view') ? 'ERP Dashboard' : 'Overview'));
    const visibleNavigationGroups = filterNavigationByPermission(navigationGroups, permissions);

    return <MainLayout account={account} active={active} navigationGroups={visibleNavigationGroups} api={api} mode={mode} brand={brand} onToggleTheme={onToggleTheme} onSignOut={onSignOut} onNavigate={setActive}>
        {active === 'Overview'
            ? <Overview api={api} account={account} permissions={permissions} onNavigate={setActive} />
            : active === 'Roles' ? <RoleManagementPage api={api} permissions={permissions} />
                : active === 'Users' ? <UserRoleAssignmentPage api={api} permissions={permissions} account={account} />
                    : active === 'Modules' ? <ModuleManagementPage api={api} permissions={permissions} />
                        : active === 'Permissions' ? <PermissionRegistryPage api={api} permissions={permissions} />
                            : active === 'HRMS Organization' ? <OrganizationPage api={api} permissions={permissions} />
                                : active === 'HRMS Employees' ? <EmployeePages api={api} permissions={permissions} />
                                    : active === 'HRMS Recruitment' ? <RecruitmentPage api={api} permissions={permissions} />
                                    : active === 'HRMS Attendance' ? <AttendancePage api={api} permissions={permissions} />
                                    : active === 'HRMS Shifts' ? <ShiftsPage api={api} permissions={permissions} />
                                    : active === 'HRMS Payroll' || active === 'HRMS Payslips' ? <PayrollPage api={api} permissions={permissions} />
                                    : active === 'HRMS Expenses' ? <ExpensePage api={api} permissions={permissions} />
                                    : active === 'HRMS Performance' ? <PerformancePage api={api} permissions={permissions} />
                                    : active === 'HRMS Training' ? <TrainingPage api={api} permissions={permissions} />
                                    : active === 'HRMS Documents' ? <DocumentsPage api={api} permissions={permissions} />
                                    : active === 'HRMS Separation' ? <SeparationPage api={api} permissions={permissions} />
                                    : active === 'HRMS Dashboard' ? <DashboardPage api={api} onNavigate={setActive} />
                                    : active === 'HRMS Reports' ? <ReportsPage api={api} permissions={permissions} />
                                    : active === 'HRMS Settings' ? <SettingsPage api={api} permissions={permissions} />
                                    : active === 'HRMS Leave' ? <LeavePage api={api} permissions={permissions} />
                                    : active === 'HRMS Onboarding' ? <OnboardingPage api={api} permissions={permissions} />
                                    : active === 'HRMS Profile' ? <EmployeePages api={api} permissions={permissions} self />
                            : active.startsWith('ERP ') ? <ErpPages api={api} permissions={permissions} active={active} onNavigate={setActive} />
                            : <ManagementPage api={api} active={active} permissions={permissions} theme={theme} brand={brand} mode={mode} onToggleMode={onToggleTheme} onSaveTheme={onSaveTheme} onSaveBrand={onSaveBrand} />}
    </MainLayout>;
}
function Overview({ api, account, permissions, onNavigate }) {
    const [counts, setCounts] = useState({});
    const cards = [
        ['Active users', 'core.users.view', '/api/v1/users?per_page=1', 'Users', 'users', 'blue', 'This month'],
        ['Roles', 'core.roles.view', '/api/v1/roles?per_page=1', 'Roles', 'roles', 'amber', 'New roles'],
        ['Permission keys', 'core.permissions.view', '/api/v1/permissions?per_page=1', 'Permissions', 'permissions', 'violet', 'New keys'],
        ['Audit events', 'core.audit-logs.view', '/api/v1/audit-logs?per_page=1', 'Audit log', 'audit', 'green', 'This week'],
    ].filter(([, permission]) => permissions.includes(permission));

    useEffect(() => {
        cards.forEach(async ([title, , endpoint]) => {
            try {
                const result = await api.request(endpoint);
                setCounts((current) => ({ ...current, [title]: result.meta?.total ?? result.data?.length ?? 0 }));
            } catch { setCounts((current) => ({ ...current, [title]: 'Unavailable' })); }
        });
    }, [api, permissions.join('|')]);

    return <>
        <section className="flex flex-col justify-between gap-4 sm:flex-row sm:items-end"><div><h2 className="text-2xl font-bold tracking-tight text-slate-950 sm:text-3xl">Your workspace at a glance</h2><p className="mt-2 text-slate-500">A clear view of people and access across your ERP.</p></div>{permissions.includes('core.users.view') && <Button onClick={() => onNavigate('Users')}><Icon name="plus" size={16}/>Manage users</Button>}</section>
        <section className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">{cards.map(([title, , , destination, icon, tone, trend]) => <button key={title} onClick={() => onNavigate(destination)} className={`rounded-2xl border p-4 text-left transition hover:-translate-y-0.5 hover:shadow-lg sm:p-5 ${tone === 'amber' ? 'border-amber-100 bg-amber-50/70' : tone === 'violet' ? 'border-violet-100 bg-violet-50/70' : tone === 'green' ? 'border-emerald-100 bg-emerald-50/70' : 'border-blue-100 bg-blue-50/70'}`}><div className="flex items-center justify-between"><p className="text-sm font-semibold text-slate-600">{title}</p><span className={`grid size-10 place-items-center rounded-xl ${tone === 'amber' ? 'bg-amber-50 text-amber-600' : tone === 'violet' ? 'bg-violet-50 text-violet-600' : tone === 'green' ? 'bg-emerald-50 text-emerald-600' : 'bg-blue-50 text-blue-700'}`}><Icon name={icon} size={20}/></span></div><p className="mt-4 text-3xl font-bold tracking-tight text-slate-950">{counts[title] ?? 'Loading'}</p><p className="mt-2 text-xs font-semibold text-slate-500">View all →</p></button>)}</section>
        <section className="grid gap-5 xl:grid-cols-[1.35fr_1fr]"><Card><h3 className="font-semibold text-slate-900">Your access</h3><p className="mt-1 text-sm text-slate-500">Effective permissions from your ERP account</p><div className="mt-5 flex flex-wrap gap-2">{permissions.length ? permissions.slice(0, 27).map((permission) => <span key={permission} className="rounded-lg border border-blue-100 bg-blue-50/80 px-2.5 py-1.5 font-mono text-[11px] text-blue-900">{permission}</span>) : <p className="text-sm text-slate-500">No permissions are assigned to this account.</p>}</div><p className="mt-4 text-xs text-slate-500">{permissions.length} effective permissions</p></Card><Card><h3 className="font-semibold text-slate-900">Core administration</h3><p className="mt-1 text-sm text-slate-500">Open a workspace you can access</p><div className="mt-4 space-y-2">{navigation.filter((item) => item.permission && permissions.includes(item.permission)).slice(0, 6).map((item) => <button key={item.label} onClick={() => onNavigate(item.label)} className="flex w-full items-center justify-between rounded-xl border border-slate-100 px-3 py-2.5 text-left text-sm transition hover:border-blue-200 hover:bg-blue-50/70"><span className="flex items-center gap-2 font-semibold text-slate-700"><Icon name={item.icon} size={16} className="text-blue-600"/>{item.title ?? item.label}</span><span className="text-xs font-semibold text-blue-700">Open →</span></button>)}</div></Card></section>
    </>;
}

function ManagementPage({ api, active, permissions, theme, brand, mode, onToggleMode, onSaveTheme, onSaveBrand }) {
    const resource = resourceMap[active];
    const [rows, setRows] = useState([]);
    const [loading, setLoading] = useState(true);
    const [search, setSearch] = useState('');
    const [error, setError] = useState('');
    const [notice, setNotice] = useState('');
    const [form, setForm] = useState({});
    const [showForm, setShowForm] = useState(false);
    const [editing, setEditing] = useState(null);
    const [submitting, setSubmitting] = useState(false);
    const [settingsTab, setSettingsTab] = useState('General');
    const [page, setPage] = useState(1);
    const [lastPage, setLastPage] = useState(1);
    const [total, setTotal] = useState(0);
    const [perPage, setPerPage] = useState(50);
    const [actionFilter, setActionFilter] = useState('');
    const [moduleFilter, setModuleFilter] = useState('');
    const [actionOptions, setActionOptions] = useState([]);

    async function loadRows() {
        setLoading(true);
        try {
            const suffix = active === 'Users' && search ? `?search=${encodeURIComponent(search)}` : active === 'Audit log' ? `?page=${page}&per_page=${perPage}${actionFilter ? `&action=${encodeURIComponent(actionFilter)}` : ''}` : '';
            const response = await api.request(`${resource.endpoint}${suffix}`);
            setRows(response.data ?? []);
            setLastPage(response.meta?.last_page ?? 1);
            setTotal(response.meta?.total ?? (response.data ?? []).length);
            if (active === 'Audit log') setActionOptions((current) => [...new Set([...current, ...(response.data ?? []).map((row) => row.action)])].sort());
            setError('');
        } catch (exception) { setError(exception.message); } finally { setLoading(false); }
    }

    useEffect(() => { loadRows(); }, [active, search, page, perPage, actionFilter]);
    useEffect(() => { setPage(1); }, [active]);

    const auditModule = (row) => row.subject_type?.split('\\').pop() ?? '-';
    const moduleOptions = [...new Set(rows.map(auditModule))].sort();
    const visibleRows = active === 'Audit log'
        ? rows.filter((row) => `${row.action} ${row.actor?.name ?? ''} ${row.subject_type ?? ''} ${row.ip_address ?? ''}`.toLowerCase().includes(search.toLowerCase()) && (!moduleFilter || auditModule(row) === moduleFilter))
        : rows;

    async function createRecord(event) {
        event.preventDefault();
        setSubmitting(true);
        setError('');
        try {
            const payload = active === 'Settings'
                ? { ...form, value_type: form.value_type || 'string', is_encrypted: false, is_public: false }
                : form;
            const endpoint = editing ? `${resource.endpoint}/${active === 'Settings' ? encodeURIComponent(editing.key) : editing.id}` : resource.endpoint;
            await api.request(endpoint, { method: editing ? 'PUT' : 'POST', body: JSON.stringify(payload) });
            setShowForm(false);
            setEditing(null);
            setForm({});
            setNotice('Record created successfully.');
            await loadRows();
        } catch (exception) { setError(exception.message); } finally { setSubmitting(false); }
    }

    return <section className="space-y-5">
        <PageHeader breadcrumb={active === 'Audit log' ? 'Audit Log / List' : `${active} / List`} title={active === 'Audit log' ? 'Audit Log' : active === 'Settings' ? 'Settings' : resource.title} description={active === 'Audit log' ? 'Track important activities and changes in the ERP.' : active === 'Settings' ? 'Configure your ERP workspace.' : 'Manage records through the centralized ERP workspace.'} actions={<>
                        {active !== 'Settings' && resource.create && permissions.includes(resource.create) && <Button onClick={() => { setEditing(null); setForm({}); setShowForm((value) => !value); }}>{showForm ? 'Close form' : `Create ${active.slice(0, -1)}`}</Button>}
        </>} />
        {['Users', 'Audit log'].includes(active) && <FilterBar dirty={Boolean(search || actionFilter || moduleFilter)} onReset={() => { setSearch(''); setActionFilter(''); setModuleFilter(''); setPage(1); }}><SearchInput aria-label={`Search ${active.toLowerCase()}`} value={search} onChange={(event) => setSearch(event.target.value)} placeholder={active === 'Users' ? 'Search by name, email or employee ID' : 'Search by user, action or details'} />{active === 'Audit log' && <><SelectField aria-label="Filter by module" className="min-w-36" value={moduleFilter} onChange={(event) => setModuleFilter(event.target.value)}><option value="">Module: All</option>{moduleOptions.map((item) => <option key={item}>{item}</option>)}</SelectField><SelectField aria-label="Filter by action" className="min-w-36" value={actionFilter} onChange={(event) => { setPage(1); setActionFilter(event.target.value); }}><option value="">Action: All</option>{actionOptions.map((item) => <option key={item}>{item}</option>)}</SelectField></>}</FilterBar>}
        {active === 'Settings' && <SettingsWorkspace api={api} rows={rows} theme={theme} brand={brand} mode={mode} onToggleMode={onToggleMode} onSaveTheme={onSaveTheme} onSaveBrand={onSaveBrand} canManage={permissions.includes('core.settings.manage')} activeTab={settingsTab} onSelectTab={setSettingsTab} />}
        {notice && <Alert tone="success">{notice}</Alert>}{error && <Alert>{error}</Alert>}
        {showForm && <RecordForm active={active} form={form} setForm={setForm} onSubmit={createRecord} submitting={submitting} editing={editing} />}
        {active === 'Audit log' && <PageSizeSelect perPage={perPage} onChange={(size) => { setPage(1); setPerPage(size); }} />}
        {active !== 'Settings' && <DataTable columns={headings(active)}>
            {loading
                ? <tr><td colSpan={headings(active).length}><LoadingState label="Loading records..." /></td></tr>
                : visibleRows.length
                    ? visibleRows.map((row) => <RecordRow key={row.id ?? row.key} active={active} row={row} api={api} permissions={permissions} onRefresh={loadRows} onEdit={(record) => { setEditing(record); setForm(active === 'Roles' ? { name: record.name, slug: record.slug, description: record.description ?? '', permission_ids: record.permissions?.map((permission) => permission.id) ?? [] } : active === 'Settings' ? { key: record.key, value: record.value ?? '', value_type: record.value_type, is_encrypted: record.is_encrypted, is_public: record.is_public } : { name: record.name, email: record.email, module: record.module, description: record.description ?? '' }); setShowForm(true); }} />)
                    : <tr><td colSpan={headings(active).length}><EmptyState title="No records found" description="Try a different search or create a record to get started." /></td></tr>}
        </DataTable>}
        {active === 'Audit log' && <Pagination page={page} lastPage={lastPage} loading={loading} onPageChange={setPage} total={total} perPage={perPage} count={visibleRows.length} />}
    </section>;
}

const settingsTabs = ['General', 'Theme & Branding', 'Email (SMTP)', 'Security', 'System'];

function SettingsWorkspace({ api, rows, theme, brand, mode, onToggleMode, onSaveTheme, onSaveBrand, canManage, activeTab, onSelectTab }) {
    const [general, setGeneral] = useState({ appName: 'Athiera ERP', companyName: 'Athiera Polymesh LLP', timezone: 'Asia/Kolkata', dateFormat: 'DD MMM YYYY', allowRegistration: false, auditLogging: true });
    const [saving, setSaving] = useState(false);
    const [notice, setNotice] = useState('');
    const [error, setError] = useState('');

    useEffect(() => {
        const values = Object.fromEntries(rows.map((row) => [row.key, row.value]));
        setGeneral({
            appName: values['app.name'] ?? 'Athiera ERP',
            companyName: values['company.name'] ?? 'Athiera Polymesh LLP',
            timezone: values['app.timezone'] ?? 'Asia/Kolkata',
            dateFormat: values['app.date_format'] ?? 'DD MMM YYYY',
            allowRegistration: values['app.allow_registration'] === '1' || values['app.allow_registration'] === 'true',
            auditLogging: values['app.audit_logging'] !== '0' && values['app.audit_logging'] !== 'false',
        });
    }, [rows]);

    async function saveGeneral(event) {
        event.preventDefault();
        setSaving(true);
        setNotice('');
        setError('');
        try {
            const values = [
                ['app.name', general.appName, 'string'],
                ['company.name', general.companyName, 'string'],
                ['app.timezone', general.timezone, 'string'],
                ['app.date_format', general.dateFormat, 'string'],
                ['app.allow_registration', general.allowRegistration ? '1' : '0', 'boolean'],
                ['app.audit_logging', general.auditLogging ? '1' : '0', 'boolean'],
            ];
            await Promise.all(values.map(([key, value, value_type]) => api.request(`/api/v1/settings/${encodeURIComponent(key)}`, {
                method: 'PUT',
                body: JSON.stringify({ key, value, value_type, is_encrypted: false, is_public: false }),
            })));
            setNotice('General settings saved.');
        } catch (exception) {
            setError(exception.message);
        } finally {
            setSaving(false);
        }
    }

    return <section className="grid gap-5 lg:grid-cols-[14rem_minmax(0,1fr)]">
        <nav aria-label="Settings sections" className="erp-panel h-fit rounded-2xl p-3">
            {settingsTabs.map((tab) => <button key={tab} onClick={() => onSelectTab(tab)} aria-current={activeTab === tab ? 'page' : undefined} className={`mb-1 flex min-h-10 w-full items-center rounded-xl px-3 text-left text-sm font-semibold transition ${activeTab === tab ? 'bg-blue-50 text-[var(--erp-primary)]' : 'text-slate-600 hover:bg-slate-50'}`}>{tab}</button>)}
        </nav>
        <div className="min-w-0">
            {activeTab === 'Theme & Branding' ? <ThemeSettings theme={theme} brand={brand} mode={mode} onToggleMode={onToggleMode} onSave={onSaveTheme} onSaveBrand={onSaveBrand} canManage={canManage} /> : activeTab === 'General' ? <Card>
                <h2 className="text-lg font-semibold text-slate-900">General settings</h2><p className="mt-1 text-sm text-slate-500">Configure the identity and display preferences for your ERP workspace.</p>
                {notice && <Alert tone="success" className="mt-4">{notice}</Alert>}{error && <Alert className="mt-4">{error}</Alert>}
                <form onSubmit={saveGeneral} className="mt-5 grid gap-4 md:grid-cols-2">
                    <TextField label="Application name" name="app-name" value={general.appName} disabled={!canManage} onChange={(event) => setGeneral((current) => ({ ...current, appName: event.target.value }))} />
                    <TextField label="Company name" name="company-name" value={general.companyName} disabled={!canManage} onChange={(event) => setGeneral((current) => ({ ...current, companyName: event.target.value }))} />
                    <label className="block text-sm font-medium text-slate-700">Default time zone<select className="field" value={general.timezone} disabled={!canManage} onChange={(event) => setGeneral((current) => ({ ...current, timezone: event.target.value }))}><option value="Asia/Kolkata">(GMT+05:30) India Standard Time</option><option value="UTC">(GMT+00:00) Coordinated Universal Time</option><option value="America/New_York">(GMT-05:00) Eastern Time</option></select></label>
                    <label className="block text-sm font-medium text-slate-700">Date format<select className="field" value={general.dateFormat} disabled={!canManage} onChange={(event) => setGeneral((current) => ({ ...current, dateFormat: event.target.value }))}><option>DD MMM YYYY</option><option>DD/MM/YYYY</option><option>MM/DD/YYYY</option><option>YYYY-MM-DD</option></select></label>
                    <label className="flex items-center gap-3 rounded-xl border border-slate-200 p-3 text-sm text-slate-700"><input type="checkbox" checked={general.allowRegistration} disabled={!canManage} onChange={(event) => setGeneral((current) => ({ ...current, allowRegistration: event.target.checked }))} className="size-4 rounded border-slate-300 text-blue-600 focus:ring-blue-500" />Allow user registration</label>
                    <label className="flex items-center gap-3 rounded-xl border border-slate-200 p-3 text-sm text-slate-700"><input type="checkbox" checked={general.auditLogging} disabled={!canManage} onChange={(event) => setGeneral((current) => ({ ...current, auditLogging: event.target.checked }))} className="size-4 rounded border-slate-300 text-blue-600 focus:ring-blue-500" />Enable audit logging</label>
                    {canManage && <div className="flex justify-end md:col-span-2"><Button disabled={saving}>{saving ? 'Saving…' : 'Save settings'}</Button></div>}
                </form>
            </Card> : <Card><h2 className="text-lg font-semibold text-slate-900">{activeTab}</h2><p className="mt-1 text-sm text-slate-500">{activeTab === 'Email (SMTP)' ? 'Mail delivery is controlled by the server environment to protect credentials.' : activeTab === 'Security' ? 'Authentication and access rules are managed by ERP Core policies.' : 'Application services and maintenance are managed by your system administrator.'}</p><div className="mt-5 rounded-xl border border-blue-100 bg-blue-50/70 p-4 text-sm text-blue-900">{activeTab === 'Email (SMTP)' ? 'SMTP host, port and credentials are configured in the deployment environment.' : activeTab === 'Security' ? 'Password policy, active sessions and login throttling are enforced by the authentication service.' : 'The access registry and audit log are available in their workspace sections.'}</div></Card>}
        </div>
    </section>;
}

function RecordForm({ active, form, setForm, onSubmit, submitting, editing }) {
    const field = (name, label, props = {}) => <label key={name} className="text-sm font-medium">{label}<input required={props.required !== false} type={props.type ?? 'text'} minLength={props.minLength} value={form[name] ?? ''} onChange={(event) => setForm({ ...form, [name]: event.target.value, ...(name === 'name' && active === 'Roles' ? { slug: event.target.value.toLowerCase().trim().replace(/[^a-z0-9]+/g, '-') } : {}) })} className="mt-2 w-full rounded-xl border border-slate-200 px-3 py-2.5 outline-none focus:border-indigo-500" /></label>;
    let fields = [];
    if (active === 'Users') fields = [field('name', 'Name'), field('email', 'Email', { type: 'email' }), !editing && field('password', 'Temporary password', { type: 'password', minLength: 12 }), !editing && field('password_confirmation', 'Confirm password', { type: 'password', minLength: 12 })].filter(Boolean);
    if (active === 'Roles') fields = [field('name', 'Name'), field('slug', 'Slug')];
    if (active === 'Permissions') fields = [field('name', 'Name'), field('code', 'Permission code'), field('module', 'Module')];
    if (active === 'Settings') fields = [field('key', 'Setting key'), field('value', 'Value'), field('value_type', 'Value type')];

    return <form onSubmit={onSubmit} className="grid gap-4 rounded-2xl border border-slate-200 bg-white p-5 sm:grid-cols-2"><h3 className="font-semibold sm:col-span-2">{editing ? 'Edit record' : 'Create record'}</h3>{fields}{active === 'Roles' && editing && <label className="text-sm font-medium sm:col-span-2">Permission IDs (comma separated)<input value={(form.permission_ids ?? []).join(',')} onChange={(event) => setForm({ ...form, permission_ids: event.target.value.split(',').map((value) => Number(value.trim())).filter((value) => Number.isInteger(value) && value > 0) })} className="mt-2 w-full rounded-xl border border-slate-200 px-3 py-2.5 font-mono text-sm" /><span className="text-xs font-normal text-slate-500">Permission IDs come from the Permission Registry.</span></label>}<div className="sm:col-span-2"><button disabled={submitting} className="rounded-xl bg-indigo-700 px-4 py-2.5 text-sm font-semibold text-white disabled:opacity-60">{submitting ? 'Saving...' : 'Save record'}</button></div></form>;
}

function headings(active) {
    return ({ Users: ['User', 'Email', 'Roles', 'Last sign in', 'Status', ''], Roles: ['Role', 'Slug', 'Permissions', 'Type', 'Status', ''], Permissions: ['Permission', 'Code', 'Module', 'Description', 'Status', ''], 'Audit log': ['Date & Time', 'User', 'Module', 'Action', 'IP Address'], Settings: ['Key', 'Value', 'Type', 'Visibility', 'Updated'] })[active] ?? ['Name', 'Details', 'Status'];
}

function RecordRow({ active, row, api, permissions, onRefresh, onEdit }) {
    const cell = 'whitespace-nowrap px-5 py-4 text-slate-600';
    const status = <StatusBadge active={row.is_active} />;
    if (active === 'Users') return <tr><td className={`${cell} font-medium text-slate-900`}>{row.name}</td><td className={cell}>{row.email}</td><td className={cell}>{(row.roles ?? []).map((role) => role.name).join(', ') || '-'}</td><td className={cell}>{row.last_login_at ? new Date(row.last_login_at).toLocaleString() : 'Never'}</td><td className={cell}>{status}</td><td className={cell}>{permissions.includes('core.users.update') && <button onClick={() => onEdit(row)} className="mr-3 font-medium text-indigo-700">Edit</button>}{permissions.includes(row.is_active ? 'core.users.deactivate' : 'core.users.activate') && <button onClick={async () => { await api.request(`/api/v1/users/${row.id}/${row.is_active ? 'deactivate' : 'activate'}`, { method: 'POST' }); onRefresh(); }} className="font-medium text-indigo-700">{row.is_active ? 'Deactivate' : 'Activate'}</button>}</td></tr>;
    if (active === 'Roles') return <tr><td className={`${cell} font-medium text-slate-900`}>{row.name}</td><td className={`${cell} font-mono text-xs`}>{row.slug}</td><td className={cell}>{row.permissions?.length ?? 0}</td><td className={cell}>{row.is_system ? 'System' : 'Custom'}</td><td className={cell}>{status}</td><td className={cell}>{permissions.includes('core.roles.update') && <button disabled={row.is_system} onClick={() => onEdit(row)} className="font-medium text-indigo-700 disabled:text-slate-300">Edit access</button>}</td></tr>;
    if (active === 'Permissions') return <tr><td className={`${cell} font-medium text-slate-900`}>{row.name}</td><td className={`${cell} font-mono text-xs`}>{row.code}</td><td className={cell}>{row.module}</td><td className={`${cell} max-w-sm truncate`}>{row.description ?? '-'}</td><td className={cell}>{status}</td><td className={cell}>{permissions.includes('core.permissions.update') && <button onClick={() => onEdit(row)} className="font-medium text-indigo-700">Edit</button>}</td></tr>;
    if (active === 'Audit log') return <tr><td className={cell}>{new Date(row.occurred_at).toLocaleString()}</td><td className={`${cell} font-medium text-slate-900`}>{row.actor?.name ?? 'System'}</td><td className={cell}>{row.subject_type?.split('\\').pop() ?? '-'}</td><td className={cell}><Badge tone={/delete|deactivate|remove|fail/i.test(row.action) ? 'danger' : /create|login|activate|assign/i.test(row.action) ? 'success' : 'brand'}>{String(row.action).toUpperCase()}</Badge></td><td className={cell}>{row.ip_address ?? '-'}</td></tr>;
    return <tr><td className={`${cell} font-mono text-xs`}>{row.key}</td><td className={cell}>{row.is_encrypted ? 'Encrypted' : String(row.value ?? '-')}</td><td className={cell}>{row.value_type}</td><td className={cell}>{row.is_public ? 'Public' : 'Private'}</td><td className={cell}>{row.updated_at ? new Date(row.updated_at).toLocaleString() : '-'}</td></tr>;
}

function readCached(key, normalize, fallback) {
    try {
        const raw = window.localStorage.getItem(key);
        return raw ? normalize(JSON.parse(raw)) : fallback;
    } catch { return fallback; }
}

function App() {
    const api = useMemo(() => createApiClient(), []);
    const [account, setAccount] = useState(null);
    const [checking, setChecking] = useState(true);
    const [theme, setTheme] = useState(() => readCached('athiera.theme.cache', normalizeTheme, defaultTheme));
    const [brand, setBrand] = useState(() => readCached('athiera.brand.cache', normalizeBranding, normalizeBranding()));
    const [mode, setMode] = useState(readSavedMode);

    useEffect(() => { applyTheme(theme, mode); window.localStorage.setItem('athiera.theme.cache', JSON.stringify(theme)); }, [theme, mode]);
    useEffect(() => {
        window.localStorage.setItem('athiera.brand.cache', JSON.stringify(brand));
        const link = document.querySelector('link[rel~="icon"]');
        if (link) {
            if (brand.favicon) { link.removeAttribute('type'); link.href = brand.favicon; } else { link.type = 'image/svg+xml'; link.href = '/assets/branding/favicon.svg'; }
        }
    }, [brand]);
    useEffect(() => { api.me().then(setAccount).catch(() => setAccount(null)).finally(() => setChecking(false)); }, [api]);

    useEffect(() => {
        if (!account?.permissions?.includes('core.settings.view')) return;
        let current = true;
        api.request('/api/v1/settings?per_page=100').then((response) => {
            const settings = response.data?.data ?? response.data ?? [];
            const themeSetting = settings.find((setting) => setting.key === themeSettingKey);
            const brandingSetting = settings.find((setting) => setting.key === 'ui.branding');
            if (!current) return;
            try { if (themeSetting?.value) setTheme(normalizeTheme(typeof themeSetting.value === 'string' ? JSON.parse(themeSetting.value) : themeSetting.value)); } catch { setTheme(defaultTheme); }
            try { if (brandingSetting?.value) setBrand(normalizeBranding(typeof brandingSetting.value === 'string' ? JSON.parse(brandingSetting.value) : brandingSetting.value)); } catch { setBrand(normalizeBranding()); }
        }).catch(() => {});
        return () => { current = false; };
    }, [account?.data?.id, api]);

    async function signIn(email, password, remember) {
        await api.login(email, password, remember);
        setAccount(await api.me());
    }

    async function signOut() {
        await api.logout();
        setAccount(null);
    }

    function toggleMode() {
        const nextMode = mode === 'dark' ? 'light' : 'dark';
        setMode(nextMode);
        saveMode(nextMode);
    }

    async function saveWorkspaceTheme(nextTheme) {
        await api.request(`/api/v1/settings/${themeSettingKey}`, {
            method: 'PUT',
            body: JSON.stringify({
                key: themeSettingKey,
                value: JSON.stringify(normalizeTheme(nextTheme)),
                value_type: 'json',
                is_encrypted: false,
                is_public: true,
            }),
        });
        setTheme(normalizeTheme(nextTheme));
    }

    async function saveWorkspaceBrand(nextBrand) {
        const normalizedBrand = normalizeBranding(nextBrand);
        await api.request('/api/v1/settings/ui.branding', {
            method: 'PUT',
            body: JSON.stringify({ key: 'ui.branding', value: JSON.stringify(normalizedBrand), value_type: 'json', is_encrypted: false, is_public: true }),
        });
        setBrand(normalizedBrand);
    }

    if (checking) return <LoadingState label="Loading your workspace..." />;
    return account
        ? <Dashboard account={account} api={api} onSignOut={signOut} theme={theme} brand={brand} mode={mode} onSaveTheme={saveWorkspaceTheme} onSaveBrand={saveWorkspaceBrand} onToggleTheme={toggleMode} />
        : <AuthPage api={api} onLogin={signIn} mode={mode} brand={brand} onToggleMode={toggleMode} />;
}

createRoot(document.getElementById('app')).render(<App />);
