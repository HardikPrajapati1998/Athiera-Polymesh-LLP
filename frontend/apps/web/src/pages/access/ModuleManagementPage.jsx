import React, { useEffect, useState } from 'react';
import { Alert, Button, Card, ConfirmDialog, DataTable, EmptyState, FilterBar, FormActions, FormModal, Icon, IconButton, LoadingState, PageHeader, SearchInput, StatusBadge, TextField } from '../../components/ui/index.jsx';

const emptyForm = { name: '', code: '', description: '', parent_id: '', icon: '', route_prefix: '', sort_order: 0 };

export default function ModuleManagementPage({ api, permissions }) {
    const [modules, setModules] = useState([]);
    const [search, setSearch] = useState('');
    const [form, setForm] = useState(emptyForm);
    const [editing, setEditing] = useState(null);
    const [showForm, setShowForm] = useState(false);
    const [loading, setLoading] = useState(true);
    const [saving, setSaving] = useState(false);
    const [error, setError] = useState('');
    const [notice, setNotice] = useState('');
    const [toDeactivate, setToDeactivate] = useState(null);

    async function load() {
        setLoading(true);
        try {
            const response = await api.request(`/api/v1/modules${search ? `?search=${encodeURIComponent(search)}` : ''}`);
            setModules(response.data ?? []);
            setError('');
        } catch (exception) {
            setError(exception.message);
        } finally {
            setLoading(false);
        }
    }

    useEffect(() => { load(); }, [search]);

    function beginEdit(module) {
        setEditing(module);
        setForm({ ...module, parent_id: module.parent_id ?? '', description: module.description ?? '', icon: module.icon ?? '', route_prefix: module.route_prefix ?? '' });
        setShowForm(true);
    }

    async function save(event) {
        event.preventDefault();
        setSaving(true);
        setError('');
        try {
            const payload = { ...form, parent_id: form.parent_id ? Number(form.parent_id) : null, sort_order: Number(form.sort_order) };
            await api.request(editing ? `/api/v1/modules/${editing.id}` : '/api/v1/modules', { method: editing ? 'PUT' : 'POST', body: JSON.stringify(payload) });
            setNotice(editing ? 'Module updated.' : 'Module registered.');
            setShowForm(false);
            setEditing(null);
            setForm(emptyForm);
            await load();
        } catch (exception) {
            setError(exception.message);
        } finally {
            setSaving(false);
        }
    }

    async function deactivate(module) {
        setError('');
        try {
            await api.request(`/api/v1/modules/${module.id}/deactivate`, { method: 'PATCH' });
            setNotice(`${module.name} is inactive. Permissions in this module no longer grant access.`);
            await load();
        } catch (exception) {
            setError(exception.message);
        }
    }

    return <section className="space-y-5">
        <PageHeader breadcrumb="Modules / List" title="Modules" description="Manage ERP modules and their metadata." />
        <FilterBar actions={permissions.includes('core.modules.create') && <Button onClick={() => { setEditing(null); setForm(emptyForm); setShowForm((open) => !open); }}><Icon name="plus" size={16} />Add Module</Button>} dirty={Boolean(search)} onReset={() => setSearch('')}><SearchInput aria-label="Search modules" name="module-search" placeholder="Search module by name…" value={search} onChange={(event) => setSearch(event.target.value)} /></FilterBar>
        {notice && <Alert tone="success">{notice}</Alert>}{error && <Alert>{error}</Alert>}
        {showForm && <FormModal label="Module form" onClose={() => setShowForm(false)}><form onSubmit={save} className="grid gap-4 sm:grid-cols-2">
            <h2 className="text-lg font-semibold sm:col-span-2">{editing ? `Edit ${editing.name}` : 'Register a module or submodule'}</h2>
            <TextField label="Name" name="name" required maxLength={150} value={form.name} onChange={(event) => setForm((current) => ({ ...current, name: event.target.value }))} />
            <TextField label="Code" name="code" required maxLength={100} value={form.code} onChange={(event) => setForm((current) => ({ ...current, code: event.target.value.toLowerCase().replace(/[^a-z0-9._-]+/g, '-') }))} />
            <label className="block text-sm font-medium text-slate-700">Parent module<select className="field" value={form.parent_id} onChange={(event) => setForm((current) => ({ ...current, parent_id: event.target.value }))}><option value="">Top-level module</option>{modules.filter((module) => module.is_active && module.id !== editing?.id).map((module) => <option key={module.id} value={module.id}>{module.name}</option>)}</select></label>
            <TextField label="Icon name" name="icon" maxLength={100} value={form.icon} onChange={(event) => setForm((current) => ({ ...current, icon: event.target.value }))} />
            <TextField label="Route prefix" name="route_prefix" maxLength={150} value={form.route_prefix} onChange={(event) => setForm((current) => ({ ...current, route_prefix: event.target.value }))} />
            <TextField label="Display order" name="sort_order" type="number" min="0" value={form.sort_order} onChange={(event) => setForm((current) => ({ ...current, sort_order: event.target.value }))} />
            <TextField label="Description" name="description" maxLength={2000} value={form.description} onChange={(event) => setForm((current) => ({ ...current, description: event.target.value }))} className="sm:col-span-2" />
            <FormActions saving={saving} saveLabel="Save module" onCancel={() => setShowForm(false)} />
        </form></FormModal>}
        <DataTable columns={['#', 'Module Name', 'Key (Prefix)', 'Description', 'Status', 'Actions']}>
            {loading ? <tr><td colSpan={6}><LoadingState label="Loading modules…" /></td></tr> : modules.length ? modules.map((module, index) => <tr key={module.id}>
                <td className="px-5 py-4 text-slate-500">{index + 1}</td>
                <td className="px-5 py-4"><span className="font-semibold text-slate-900">{module.parent_id && <span className="mr-2 text-slate-400">↳</span>}{module.name}</span><span className="mt-0.5 block text-xs text-slate-500">{modules.find((parent) => parent.id === module.parent_id)?.name ? `Under ${modules.find((parent) => parent.id === module.parent_id).name} · ` : ''}{module.permissions?.length ?? 0} permissions</span></td>
                <td className="px-5 py-4 font-mono text-xs text-slate-600">{module.code}</td>
                <td className="max-w-sm px-5 py-4 text-slate-600">{module.description || '—'}</td>
                <td className="px-5 py-4"><StatusBadge active={module.is_active} /></td>
                <td className="px-5 py-4"><div className="flex items-center gap-1">{module.code !== 'core' && permissions.includes('core.modules.update') && <IconButton icon="edit" label={`Edit ${module.name}`} onClick={() => beginEdit(module)} />}{module.code !== 'core' && permissions.includes('core.modules.deactivate') && module.is_active && <IconButton icon="power" tone="danger" label={`Deactivate ${module.name}`} onClick={() => setToDeactivate(module)} />}</div></td>
            </tr>) : <tr><td colSpan={6}><EmptyState title="No modules registered" description="Register an ERP module to organize its permissions." /></td></tr>}
        </DataTable>
        {!loading && modules.length > 0 && <p className="text-sm text-slate-500">Showing 1 to {modules.length} of {modules.length} entries</p>}
        {toDeactivate && <ConfirmDialog danger title="Deactivate module" description={`Permissions in ${toDeactivate.name} will no longer grant access.`} confirmLabel="Deactivate" onCancel={() => setToDeactivate(null)} onConfirm={() => { const module = toDeactivate; setToDeactivate(null); deactivate(module); }} />}
    </section>;
}
