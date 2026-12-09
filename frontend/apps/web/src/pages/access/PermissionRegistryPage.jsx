import React, { useEffect, useState } from 'react';
import { Alert, Button, Card, ConfirmDialog, DataTable, EmptyState, FilterBar, FormActions, FormModal, IconButton, Icon, LoadingState, PageHeader, Pagination, SearchInput, SelectField, StatusBadge, TextField, PageSizeSelect } from '../../components/ui/index.jsx';

const emptyForm = { name: '', code: '', module_id: '', description: '', parent_permission_id: '', sort_order: 0 };

export default function PermissionRegistryPage({ api, permissions }) {
    const [rows, setRows] = useState([]);
    const [modules, setModules] = useState([]);
    const [page, setPage] = useState(1);
    const [lastPage, setLastPage] = useState(1);
    const [total, setTotal] = useState(0);
    const [perPage, setPerPage] = useState(50);
    const [search, setSearch] = useState('');
    const [moduleFilter, setModuleFilter] = useState('');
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
            const [permissionResponse, moduleResponse] = await Promise.all([
                api.request(`/api/v1/permissions?per_page=${perPage}&page=${page}${moduleFilter ? `&module=${encodeURIComponent(moduleFilter)}` : ''}`),
                permissions.includes('core.modules.view') ? api.request('/api/v1/modules') : Promise.resolve({ data: [] }),
            ]);
            setRows(permissionResponse.data ?? []);
            setLastPage(permissionResponse.meta?.last_page ?? 1);
            setTotal(permissionResponse.meta?.total ?? (permissionResponse.data ?? []).length);
            setModules(moduleResponse.data ?? []);
            setError('');
        } catch (exception) {
            setError(exception.message);
        } finally {
            setLoading(false);
        }
    }

    useEffect(() => { load(); }, [page, moduleFilter, perPage]);

    const visibleRows = rows.filter((row) => `${row.name} ${row.code} ${row.module_record?.name ?? row.module}`.toLowerCase().includes(search.toLowerCase()));

    function edit(permission) {
        setEditing(permission);
        setForm({ ...permission, module_id: String(permission.module_id ?? ''), parent_permission_id: String(permission.parent_permission_id ?? ''), description: permission.description ?? '', code: permission.code });
        setShowForm(true);
    }

    async function save(event) {
        event.preventDefault();
        setSaving(true);
        setError('');
        try {
            const payload = {
                ...form,
                module_id: Number(form.module_id),
                parent_permission_id: form.parent_permission_id ? Number(form.parent_permission_id) : null,
                sort_order: Number(form.sort_order),
            };
            const module = modules.find((item) => item.id === payload.module_id);
            payload.module = module?.code;
            await api.request(editing ? `/api/v1/permissions/${editing.id}` : '/api/v1/permissions', {
                method: editing ? 'PUT' : 'POST',
                body: JSON.stringify(payload),
            });
            setNotice(editing ? 'Permission updated.' : 'Permission registered.');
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

    async function deactivate(permission) {
        setError('');
        try {
            await api.request(`/api/v1/permissions/${permission.id}/deactivate`, { method: 'PATCH' });
            setNotice(`${permission.code} is inactive and no longer grants access.`);
            await load();
        } catch (exception) {
            setError(exception.message);
        }
    }

    return <section className="space-y-5">
        <PageHeader breadcrumb="Permissions / List" title="Permissions" description="View and manage permission keys in the system." />
        <FilterBar actions={permissions.includes('core.permissions.create') && <Button onClick={() => { setEditing(null); setForm(emptyForm); setShowForm((open) => !open); }}><Icon name="plus" size={16} />Add Permission</Button>} dirty={Boolean(search || moduleFilter)} onReset={() => { setSearch(''); setPage(1); setModuleFilter(''); }}><SearchInput aria-label="Search permissions" name="permission-search" placeholder="Search permission key…" value={search} onChange={(event) => setSearch(event.target.value)} /><SelectField aria-label="Filter by module" className="min-w-40" value={moduleFilter} onChange={(event) => { setPage(1); setModuleFilter(event.target.value); }}><option value="">Module: All</option>{modules.map((module) => <option key={module.id} value={module.code}>{module.name}</option>)}</SelectField></FilterBar>
        {notice && <Alert tone="success">{notice}</Alert>}{error && <Alert>{error}</Alert>}
        {showForm && <FormModal label="Permission form" onClose={() => setShowForm(false)}><form onSubmit={save} className="grid gap-4 sm:grid-cols-2">
            <h2 className="text-lg font-semibold sm:col-span-2">{editing ? `Edit ${editing.code}` : 'Register a permission'}</h2>
            <TextField label="Permission name" name="name" required maxLength={120} value={form.name} onChange={(event) => setForm((current) => ({ ...current, name: event.target.value }))} />
            <TextField label="Permission code" name="code" required maxLength={160} disabled={Boolean(editing)} placeholder="inventory.products.view" value={form.code} onChange={(event) => setForm((current) => ({ ...current, code: event.target.value.toLowerCase() }))} />
            <label className="block text-sm font-medium text-slate-700">Module or submodule<select required className="field" value={form.module_id} onChange={(event) => setForm((current) => ({ ...current, module_id: event.target.value, module: modules.find((module) => String(module.id) === event.target.value)?.code }))}><option value="">Select a module</option>{modules.filter((module) => module.is_active).map((module) => <option key={module.id} value={module.id}>{module.parent_id ? `↳ ${modules.find((parent) => parent.id === module.parent_id)?.name ?? ''} / ` : ''}{module.name}</option>)}</select></label>
            <TextField label="Display order" name="sort_order" type="number" min="0" value={form.sort_order} onChange={(event) => setForm((current) => ({ ...current, sort_order: event.target.value }))} />
            <label className="block text-sm font-medium text-slate-700">Parent permission<select className="field" value={form.parent_permission_id} onChange={(event) => setForm((current) => ({ ...current, parent_permission_id: event.target.value }))}><option value="">No parent</option>{rows.filter((row) => row.is_active && row.id !== editing?.id).map((row) => <option key={row.id} value={row.id}>{row.code}</option>)}</select></label>
            <TextField label="Description" name="description" maxLength={2000} value={form.description} onChange={(event) => setForm((current) => ({ ...current, description: event.target.value }))} className="sm:col-span-2" />
            <FormActions saving={saving} saveLabel="Save permission" onCancel={() => setShowForm(false)} disabled={!modules.some((module) => module.id === Number(form.module_id) && module.is_active)} />
        </form></FormModal>}
        <PageSizeSelect perPage={perPage} onChange={(size) => { setPage(1); setPerPage(size); }} />
        <DataTable columns={['#', 'Permission Key', 'Module', 'Description', 'Status', 'Actions']}>
            {loading ? <tr><td colSpan={6}><LoadingState label="Loading permissions…" /></td></tr> : visibleRows.length ? visibleRows.map((row, index) => <tr key={row.id}>
                <td className="px-5 py-4 text-slate-500">{(page - 1) * perPage + index + 1}</td>
                <td className="px-5 py-4"><span className="font-mono text-xs font-semibold text-slate-900">{row.code}</span><span className="mt-0.5 block text-xs text-slate-500">{row.name}</span></td>
                <td className="px-5 py-4 text-slate-600">{row.module_record?.name ?? row.module}</td>
                <td className="max-w-sm truncate px-5 py-4 text-slate-600">{row.description || '—'}</td>
                <td className="px-5 py-4"><StatusBadge active={row.is_active} /></td>
                <td className="px-5 py-4"><div className="flex items-center gap-1">{permissions.includes('core.permissions.update') && <IconButton icon="edit" label={`Edit ${row.code}`} onClick={() => edit(row)} />}{permissions.includes('core.permissions.deactivate') && row.is_active && <IconButton icon="power" tone="danger" label={`Deactivate ${row.code}`} onClick={() => setToDeactivate(row)} />}</div></td>
            </tr>) : <tr><td colSpan={6}><EmptyState title="No permissions found" description="Register a permission under a module to make it assignable to roles." /></td></tr>}
        </DataTable>
        <Pagination page={page} lastPage={lastPage} loading={loading} onPageChange={setPage} total={total} perPage={perPage} count={visibleRows.length} />
        {toDeactivate && <ConfirmDialog danger title="Deactivate permission" description={`${toDeactivate.code} will no longer grant access to any role.`} confirmLabel="Deactivate" onCancel={() => setToDeactivate(null)} onConfirm={() => { const row = toDeactivate; setToDeactivate(null); deactivate(row); }} />}
    </section>;
}
