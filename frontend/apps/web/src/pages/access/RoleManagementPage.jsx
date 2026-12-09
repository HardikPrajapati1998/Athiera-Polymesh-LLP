import React, { useEffect, useMemo, useState } from 'react';
import { Alert, Badge, Breadcrumbs, Button, Card, ConfirmDialog, DataTable, EmptyState, FilterBar, FormActions, Icon, IconButton, LoadingState, PageHeader, Pagination, SearchInput, StatusBadge, TextField, PageSizeSelect } from '../../components/ui/index.jsx';

const initialForm = { name: '', slug: '', description: '', is_active: true, permission_ids: [] };

function isModulePathActive(module, modules) {
    let current = module;
    const visitedIds = new Set();

    while (current) {
        if (!current.is_active || visitedIds.has(current.id)) return false;
        visitedIds.add(current.id);
        current = current.parent_id ? modules.find((candidate) => candidate.id === current.parent_id) : null;
    }

    return true;
}

export default function RoleManagementPage({ api, permissions }) {
    const [roles, setRoles] = useState([]);
    const [modules, setModules] = useState([]);
    const [search, setSearch] = useState('');
    const [page, setPage] = useState(1);
    const [lastPage, setLastPage] = useState(1);
    const [total, setTotal] = useState(0);
    const [perPage, setPerPage] = useState(50);
    const [moduleSearch, setModuleSearch] = useState('');
    const [permissionSearch, setPermissionSearch] = useState('');
    const [form, setForm] = useState(initialForm);
    const [baseline, setBaseline] = useState(initialForm);
    const [permissionAssignmentsChanged, setPermissionAssignmentsChanged] = useState(false);
    const [editing, setEditing] = useState(null);
    const [showForm, setShowForm] = useState(false);
    const [loading, setLoading] = useState(true);
    const [submitting, setSubmitting] = useState(false);
    const [error, setError] = useState('');
    const [notice, setNotice] = useState('');
    const [roleToDelete, setRoleToDelete] = useState(null);
    const [roleTab, setRoleTab] = useState('permissions');

    async function load() {
        setLoading(true);
        try {
            const [roleResponse, moduleResponse] = await Promise.all([
                api.request(`/api/v1/roles?per_page=${perPage}&page=${page}${search ? `&search=${encodeURIComponent(search)}` : ''}`),
                permissions.includes('core.modules.view') ? api.request('/api/v1/modules') : Promise.resolve({ data: [] }),
            ]);
            setRoles(roleResponse.data ?? []);
            setLastPage(roleResponse.meta?.last_page ?? 1);
            setTotal(roleResponse.meta?.total ?? (roleResponse.data ?? []).length);
            setModules(moduleResponse.data ?? []);
            setError('');
        } catch (exception) {
            setError(exception.message);
        } finally {
            setLoading(false);
        }
    }

    useEffect(() => { load(); }, [search, page, perPage]);

    const activePermissions = useMemo(() => modules
        .flatMap((module) => (module.permissions ?? []).map((permission) => ({ ...permission, moduleName: module.name, moduleActive: isModulePathActive(module, modules) })))
        .filter((permission) => permission.is_active && permission.moduleActive), [modules]);
    const selectedIds = form.permission_ids ?? [];
    const selectedCodes = activePermissions.filter((permission) => selectedIds.includes(permission.id)).map((permission) => permission.code);
    const permissionTypes = [...new Set(activePermissions.map((permission) => permission.code.split('.').at(-1)))].sort();
    const canAssignPermissions = permissions.includes('core.roles.assign-permissions') && permissions.includes('core.modules.view');
    const canSubmit = editing ? permissions.includes('core.roles.update') : permissions.includes('core.roles.create');
    const isDirty = JSON.stringify(form) !== JSON.stringify(baseline);

    function beginCreate() {
        setRoleTab('details');
        setEditing(null);
        setForm(initialForm);
        setBaseline(initialForm);
        setPermissionAssignmentsChanged(false);
        setShowForm(true);
        setError('');
    }

    function beginEdit(role) {
        setRoleTab('permissions');
        const nextForm = {
            name: role.name,
            slug: role.slug,
            description: role.description ?? '',
            is_active: role.is_active,
            permission_ids: (role.permissions ?? [])
                .filter((permission) => permission.is_active && (permission.module_id === null || modules.some((module) => module.id === permission.module_id && isModulePathActive(module, modules))))
                .map((permission) => permission.id),
        };
        setEditing(role);
        setForm(nextForm);
        setBaseline(nextForm);
        setPermissionAssignmentsChanged(false);
        setShowForm(true);
        setError('');
    }

    function togglePermission(permissionId) {
        setPermissionAssignmentsChanged(true);
        setForm((current) => {
            const ids = new Set(current.permission_ids ?? []);
            ids.has(permissionId) ? ids.delete(permissionId) : ids.add(permissionId);
            return { ...current, permission_ids: [...ids].sort((left, right) => left - right) };
        });
    }

    function setPermissionGroup(permissionIds, checked) {
        setPermissionAssignmentsChanged(true);
        setForm((current) => {
            const ids = new Set(current.permission_ids ?? []);
            permissionIds.forEach((id) => checked ? ids.add(id) : ids.delete(id));
            return { ...current, permission_ids: [...ids].sort((left, right) => left - right) };
        });
    }

    async function save(event) {
        event.preventDefault();
        if (!canSubmit || submitting) return;
        setSubmitting(true);
        setError('');
        try {
            const payload = { ...form };
            if (!canAssignPermissions || (editing && !permissionAssignmentsChanged)) delete payload.permission_ids;
            await api.request(editing ? `/api/v1/roles/${editing.id}` : '/api/v1/roles', {
                method: editing ? 'PUT' : 'POST',
                body: JSON.stringify(payload),
            });
            setNotice(editing ? 'Role updated.' : 'Role created.');
            setShowForm(false);
            setEditing(null);
            await load();
        } catch (exception) {
            setError(exception.message);
        } finally {
            setSubmitting(false);
        }
    }

    async function cloneRole(role) {
        setError('');
        try {
            await api.request(`/api/v1/roles/${role.id}/clone`, { method: 'POST', body: JSON.stringify({}) });
            setNotice(`A copy of ${role.name} was created.`);
            await load();
        } catch (exception) {
            setError(exception.message);
        }
    }

    async function deleteRole(role) {
        setError('');
        try {
            await api.request(`/api/v1/roles/${role.id}`, { method: 'DELETE' });
            setNotice(`${role.name} was deleted.`);
            await load();
        } catch (exception) {
            setError(exception.message);
        }
    }

    return <section className="space-y-5">
        {showForm
            ? <><Breadcrumbs items={[{ label: 'Roles', onClick: () => { setShowForm(false); setForm(baseline); setPermissionAssignmentsChanged(false); } }, { label: editing ? 'Edit Role' : 'Create Role' }]} /><PageHeader title={editing ? `Edit Role – ${editing.name}` : 'Create Role'} description="Assign module-wise permissions for this role." actions={isDirty && <Badge tone="warning">Unsaved changes</Badge>} /></>
            : <><PageHeader breadcrumb="Roles / List" title="Roles" description="Create and manage user roles." />
                <FilterBar dirty={Boolean(search)} onReset={() => { setPage(1); setSearch(''); }} actions={permissions.includes('core.roles.create') && <Button onClick={beginCreate}><Icon name="plus" size={16} />Create Role</Button>}>
                    <SearchInput aria-label="Search roles" name="role-search" placeholder="Search role by name…" value={search} onChange={(event) => { setPage(1); setSearch(event.target.value); }} />
                </FilterBar></>}
        {notice && <Alert tone="success">{notice}</Alert>}
        {error && <Alert>{error}</Alert>}
        {showForm && <form onSubmit={save} onInvalidCapture={() => setRoleTab('details')} className="grid gap-5 lg:grid-cols-[14rem_minmax(0,1fr)]">
            <nav aria-label="Role sections" className="erp-panel h-fit space-y-1 rounded-2xl p-3 lg:sticky lg:top-28"><button type="button" onClick={() => setRoleTab('details')} aria-current={roleTab === 'details' ? 'page' : undefined} className={`flex min-h-10 w-full items-center gap-2 rounded-xl px-3 text-left text-sm font-semibold transition ${roleTab === 'details' ? 'bg-blue-50 text-[var(--erp-primary)]' : 'text-slate-600 hover:bg-slate-50'}`}><Icon name="roles" size={16} />Role Details</button><button type="button" onClick={() => setRoleTab('permissions')} aria-current={roleTab === 'permissions' ? 'page' : undefined} className={`flex min-h-10 w-full items-center gap-2 rounded-xl px-3 text-left text-sm font-semibold transition ${roleTab === 'permissions' ? 'bg-blue-50 text-[var(--erp-primary)]' : 'text-slate-600 hover:bg-slate-50'}`}><Icon name="permissions" size={16} />Permissions</button></nav>
            <div className="min-w-0 space-y-5">
                <Card id="role-details" className={roleTab === 'details' ? 'grid content-start gap-4 sm:grid-cols-2' : 'hidden'}><h3 className="font-semibold text-slate-900 sm:col-span-2">Role Details</h3>
                    <TextField label="Role name" name="name" required maxLength={120} value={form.name} onChange={(event) => {
                        const name = event.target.value;
                        setForm((current) => ({ ...current, name, ...(!editing ? { slug: name.toLowerCase().trim().replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '') } : {}) }));
                    }} />
                    <TextField label="Role code" name="slug" required maxLength={120} value={form.slug} onChange={(event) => setForm((current) => ({ ...current, slug: event.target.value }))} />
                    <TextField label="Description" name="description" maxLength={2000} value={form.description} onChange={(event) => setForm((current) => ({ ...current, description: event.target.value }))} />
                    {editing && <label className="flex items-center gap-3 text-sm font-medium text-slate-700"><input type="checkbox" checked={Boolean(form.is_active)} onChange={(event) => setForm((current) => ({ ...current, is_active: event.target.checked }))} className="size-4 rounded border-slate-300 text-indigo-700 focus:ring-indigo-600" />Role is active</label>}
                </Card>
                {canAssignPermissions ? <Card id="role-permissions" className={roleTab === 'permissions' ? 'space-y-4' : 'hidden'}>
                    <div className="flex flex-wrap items-center justify-between gap-3"><div><h3 className="text-lg font-semibold text-slate-900">Permissions</h3><p className="mt-1 text-sm text-slate-500">{selectedIds.length} selected. Changes apply when you save.</p></div><label className="flex items-center gap-2 text-sm font-semibold text-slate-700"><input type="checkbox" checked={activePermissions.length > 0 && selectedIds.length >= activePermissions.length} onChange={(event) => { if (event.target.checked) { setPermissionGroup(activePermissions.map((permission) => permission.id), true); } else { setPermissionAssignmentsChanged(true); setForm((current) => ({ ...current, permission_ids: [] })); } }} className="size-4 rounded border-slate-300 text-indigo-700 focus:ring-indigo-600" />Select All</label></div>
                    <details className="text-sm"><summary className="cursor-pointer font-semibold text-slate-600">Quick select by action</summary><div className="mt-2 flex flex-wrap gap-2" aria-label="Select permissions by action">
                        {permissionTypes.map((type) => <Button key={type} type="button" variant="secondary" onClick={() => setPermissionGroup(activePermissions.filter((permission) => permission.code.split('.').at(-1) === type).map((permission) => permission.id), true)}>Select {type}</Button>)}
                    </div></details>
                    <div className="grid gap-3 sm:grid-cols-2"><TextField label="Search modules" name="module-search" placeholder="Module or submodule" value={moduleSearch} onChange={(event) => setModuleSearch(event.target.value)} /><TextField label="Search permissions" name="permission-search" placeholder="Name or permission code" value={permissionSearch} onChange={(event) => setPermissionSearch(event.target.value)} /></div>
                    <div className="max-h-[32rem] space-y-3 overflow-y-auto">
                        {modules.filter((module) => {
                            const parentName = modules.find((parent) => parent.id === module.parent_id)?.name ?? '';
                            const moduleMatches = !moduleSearch || `${module.name} ${module.code} ${parentName}`.toLowerCase().includes(moduleSearch.toLowerCase());
                            const permissionMatches = !permissionSearch || (module.permissions ?? []).some((permission) => `${permission.name} ${permission.code}`.toLowerCase().includes(permissionSearch.toLowerCase()));
                            return moduleMatches && permissionMatches;
                        }).map((module) => {
                            const visiblePermissions = (module.permissions ?? []).filter((permission) => permission.is_active && isModulePathActive(module, modules) && `${permission.name} ${permission.code}`.toLowerCase().includes(permissionSearch.toLowerCase()));
                            if (visiblePermissions.length === 0) return null;
                            const allSelected = visiblePermissions.every((permission) => selectedIds.includes(permission.id));
                            const label = module.parent_id ? `${modules.find((parent) => parent.id === module.parent_id)?.name ?? 'Module'} / ${module.name}` : module.name;
                            return <details key={module.id} open={Boolean(moduleSearch || permissionSearch)} className="rounded-lg border border-slate-100 bg-slate-50/70">
                                <summary className="flex cursor-pointer list-none items-center gap-3 px-4 py-3"><input type="checkbox" aria-label={`Select all ${label} permissions`} checked={allSelected} onChange={(event) => setPermissionGroup(visiblePermissions.map((permission) => permission.id), event.target.checked)} className="size-4 rounded border-slate-300 text-indigo-700 focus:ring-indigo-600" /><span className="flex-1 font-semibold text-slate-800">{label} ({visiblePermissions.filter((permission) => selectedIds.includes(permission.id)).length}/{visiblePermissions.length})</span><Icon name="chevronDown" size={16} className="text-slate-400" /></summary>
                                <div className="grid gap-1 border-t border-slate-100 p-3 pl-11">{visiblePermissions.map((permission) => <label key={permission.id} className="flex min-w-0 items-start gap-3 rounded-lg p-2 text-sm hover:bg-white"><input type="checkbox" checked={selectedIds.includes(permission.id)} onChange={() => togglePermission(permission.id)} className="mt-0.5 size-4 rounded border-slate-300 text-indigo-700 focus:ring-indigo-600" /><span className="min-w-0"><span className="block font-medium text-slate-800">{permission.name}</span><span className="mt-0.5 block break-all font-mono text-xs text-slate-500">{permission.code}</span></span></label>)}</div>
                            </details>;
                        })}
                        {activePermissions.length === 0 && <EmptyState title="No active permissions" description="Create permissions in the registry and they will appear here automatically." />}
                    </div>
                    <details className="rounded-xl bg-indigo-50 p-4"><summary className="cursor-pointer text-sm font-semibold text-indigo-900">Permission preview</summary><p className="mt-1 break-words font-mono text-xs text-indigo-700">{selectedCodes.length ? selectedCodes.join(' · ') : 'No permissions selected'}</p></details>
                </Card> : <Alert tone="info">You can edit role details, but need the role permission assignment grant to change permissions.</Alert>}
                <div className="flex flex-wrap justify-end gap-2"><Button type="button" variant="secondary" onClick={() => { setShowForm(false); setForm(baseline); setPermissionAssignmentsChanged(false); }}>Cancel</Button><Button disabled={submitting || !canSubmit}>{submitting ? 'Saving…' : editing ? 'Update Role' : 'Create Role'}</Button></div>
            </div>
        </form>}
        {!showForm && <><PageSizeSelect perPage={perPage} onChange={(size) => { setPage(1); setPerPage(size); }} />
        <DataTable columns={['#', 'Role Name', 'Description', 'Users', 'Status', 'Actions']}>
            {loading ? <tr><td colSpan={6}><LoadingState label="Loading roles…" /></td></tr> : roles.length ? roles.map((role, index) => <tr key={role.id}>
                <td className="px-5 py-4 text-slate-500">{(page - 1) * perPage + index + 1}</td>
                <td className="px-5 py-4"><span className="flex flex-wrap items-center gap-2 font-semibold text-slate-900">{role.name}<Badge tone={role.is_system ? 'brand' : 'neutral'}>{role.is_system ? 'System' : 'Custom'}</Badge></span><span className="mt-0.5 block font-mono text-xs text-slate-500">{role.slug} · {role.permissions?.length ?? 0} permissions</span></td>
                <td className="max-w-sm break-words px-5 py-4 text-slate-600">{role.description || 'No description'}</td>
                <td className="px-5 py-4 text-slate-600">{role.users_count ?? 0}</td>
                <td className="px-5 py-4"><StatusBadge active={role.is_active} /></td>
                <td className="px-5 py-4"><div className="flex items-center gap-1">{permissions.includes('core.roles.update') && !role.is_system && <IconButton icon="edit" label={`Edit ${role.name}`} onClick={() => beginEdit(role)} />}{permissions.includes('core.roles.create') && <IconButton icon="copy" label={`Clone ${role.name}`} onClick={() => cloneRole(role)} />}{permissions.includes('core.roles.delete') && !role.is_system && role.users_count === 0 && <IconButton icon="trash" tone="danger" label={`Delete ${role.name}`} onClick={() => setRoleToDelete(role)} />}</div></td>
            </tr>) : <tr><td colSpan={6}><EmptyState title="No roles found" description="Create a custom role to define a new set of access rights." /></td></tr>}
        </DataTable>
        <Pagination page={page} lastPage={lastPage} loading={loading} onPageChange={setPage} total={total} perPage={perPage} count={roles.length} /></>}
        {roleToDelete && <ConfirmDialog danger title="Delete role" description={`Delete the ${roleToDelete.name} role? This cannot be undone.`} confirmLabel="Delete role" onCancel={() => setRoleToDelete(null)} onConfirm={() => { const role = roleToDelete; setRoleToDelete(null); deleteRole(role); }} />}
    </section>;
}
