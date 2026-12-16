import React, { useEffect, useState } from 'react';
import { Alert, Badge, Button, Card, ConfirmDialog, DataTable, EmptyState, FilterBar, FormActions, FormModal, Icon, IconButton, LoadingState, PageHeader, Pagination, SearchInput, SelectField, StatusBadge, TextField, PageSizeSelect } from '../../components/ui/index.jsx';

export default function UserRoleAssignmentPage({ api, permissions, account }) {
    const [users, setUsers] = useState([]);
    const [roles, setRoles] = useState([]);
    const [search, setSearch] = useState('');
    const [roleFilter, setRoleFilter] = useState('');
    const [roleSearch, setRoleSearch] = useState('');
    const [statusFilter, setStatusFilter] = useState('all');
    const [page, setPage] = useState(1);
    const [lastPage, setLastPage] = useState(1);
    const [total, setTotal] = useState(0);
    const [perPage, setPerPage] = useState(25);
    const [selected, setSelected] = useState([]);
    const [selectedRole, setSelectedRole] = useState('');
    const [editingUser, setEditingUser] = useState(null);
    const [showForm, setShowForm] = useState(false);
    const [userForm, setUserForm] = useState({ name: '', email: '', employee_id: '', password: '', password_confirmation: '' });
    const [savingUser, setSavingUser] = useState(false);
    const [formError, setFormError] = useState('');
    const [loading, setLoading] = useState(true);
    const [working, setWorking] = useState(false);
    const [error, setError] = useState('');
    const [notice, setNotice] = useState('');
    const [userToToggle, setUserToToggle] = useState(null);

    const canAssign = permissions.includes('core.users.assign-access');
    const canViewRoles = permissions.includes('core.roles.view');
    const visibleUsers = users.filter((user) => statusFilter === 'all' || (statusFilter === 'active' ? user.is_active : !user.is_active));

    async function load() {
        setLoading(true);
        try {
            const params = new URLSearchParams({ page: String(page), per_page: String(perPage) });
            if (search.trim()) params.set('search', search.trim());
            if (roleFilter) params.set('role_id', roleFilter);
            const userResponse = await api.request(`/api/v1/users?${params.toString()}`);
            setUsers(userResponse.data ?? []);
            setLastPage(userResponse.meta?.last_page ?? 1);
            setTotal(userResponse.meta?.total ?? (userResponse.data ?? []).length);
            if (canAssign || canViewRoles) {
                const roleResponse = await api.request(`/api/v1/roles?per_page=100${roleSearch ? `&search=${encodeURIComponent(roleSearch)}` : ''}`);
                setRoles(roleResponse.data ?? []);
            }
            setError('');
        } catch (exception) {
            setError(exception.message);
        } finally {
            setLoading(false);
        }
    }

    useEffect(() => { load(); }, [page, search, roleFilter, roleSearch, perPage]);

    function toggleUser(userId) {
        setSelected((current) => current.includes(userId) ? current.filter((id) => id !== userId) : [...current, userId]);
    }

    function togglePageUsers(checked) {
        setSelected((current) => {
            const next = new Set(current);
            visibleUsers.filter((user) => user.is_active && user.id !== account?.data?.id).forEach((user) => checked ? next.add(user.id) : next.delete(user.id));
            return [...next];
        });
    }

    async function updateRoleAssignment(method) {
        if (!selectedRole || selected.length === 0 || working) return;
        setWorking(true);
        setError('');
        try {
            await api.request(`/api/v1/roles/${selectedRole}/users`, {
                method,
                body: JSON.stringify({ user_ids: selected }),
            });
            setNotice(method === 'POST' ? 'Role assigned to selected users.' : 'Role removed from selected users.');
            setSelected([]);
            await load();
        } catch (exception) {
            setError(exception.message);
        } finally {
            setWorking(false);
        }
    }

    function beginUserEdit(user = null) {
        setEditingUser(user);
        setUserForm(user
            ? { name: user.name, email: user.email, employee_id: user.employee_id ?? '' }
            : { name: '', email: '', employee_id: '', password: '', password_confirmation: '' });
        setShowForm(true);
        setFormError('');
        setError('');
    }

    async function saveUser(event) {
        event.preventDefault();
        setSavingUser(true);
        setFormError('');
        try {
            await api.request(editingUser ? `/api/v1/users/${editingUser.id}` : '/api/v1/users', {
                method: editingUser ? 'PUT' : 'POST',
                body: JSON.stringify(userForm),
            });
            setNotice(editingUser ? 'User profile updated.' : 'User account created.');
            setShowForm(false);
            setEditingUser(null);
            await load();
        } catch (exception) {
            setFormError(Object.values(exception.errors ?? {}).flat()[0] ?? exception.message);
        } finally {
            setSavingUser(false);
        }
    }

    async function toggleUserStatus(user) {
        setError('');
        try {
            await api.request(`/api/v1/users/${user.id}/${user.is_active ? 'deactivate' : 'activate'}`, { method: 'POST' });
            setNotice(`${user.name} was ${user.is_active ? 'deactivated' : 'activated'}.`);
            setSelected((current) => current.filter((id) => id !== user.id));
            await load();
        } catch (exception) {
            setError(exception.message);
        }
    }

    return <section className="space-y-5">
        <PageHeader breadcrumb="Users / List" title="Users" description="Manage ERP users, their roles and status." />
        <FilterBar actions={permissions.includes('core.users.create') && <Button onClick={() => beginUserEdit()}><Icon name="plus" size={16} />Add User</Button>} dirty={Boolean(search || roleSearch || roleFilter || statusFilter !== 'all')} onReset={() => { setPage(1); setSearch(''); setRoleSearch(''); setRoleFilter(''); setStatusFilter('all'); }}>
            <SearchInput aria-label="Search users" name="user-search" placeholder="Search by name, email or employee ID" value={search} onChange={(event) => { setPage(1); setSearch(event.target.value); }} />
            {canViewRoles && <SearchInput aria-label="Find roles" name="role-search" placeholder="Find a role" className="sm:max-w-48" value={roleSearch} onChange={(event) => setRoleSearch(event.target.value)} />}
            {canViewRoles && <SelectField aria-label="Filter by role" className="min-w-40" value={roleFilter} onChange={(event) => { setPage(1); setRoleFilter(event.target.value); }}><option value="">Role: All</option>{roles.map((role) => <option key={role.id} value={role.id}>{role.name}</option>)}</SelectField>}
            <SelectField aria-label="Filter by status" className="min-w-36" value={statusFilter} onChange={(event) => setStatusFilter(event.target.value)}><option value="all">Status: All</option><option value="active">Active</option><option value="inactive">Inactive</option></SelectField>
        </FilterBar>
        {notice && <Alert tone="success">{notice}</Alert>}
        {error && <Alert>{error}</Alert>}
        {showForm && <FormModal label="User form" onClose={() => setShowForm(false)}><form onSubmit={saveUser} className="grid gap-4 sm:grid-cols-2"><h2 className="text-lg font-semibold sm:col-span-2">{editingUser ? `Edit ${editingUser.name}` : 'Create a user account'}</h2>
            {formError && <div className="sm:col-span-2" role="alert"><Alert>{formError}</Alert></div>}
            <TextField label="Name" name="name" required maxLength={255} value={userForm.name} onChange={(event) => setUserForm((current) => ({ ...current, name: event.target.value }))} />
            <TextField label="Email" name="email" type="email" required maxLength={255} value={userForm.email} onChange={(event) => setUserForm((current) => ({ ...current, email: event.target.value }))} />
            <TextField label="Employee ID" name="employee_id" maxLength={100} value={userForm.employee_id} onChange={(event) => setUserForm((current) => ({ ...current, employee_id: event.target.value }))} />
            {!editingUser && <><TextField label="Temporary password" name="password" type="password" minLength={12} required value={userForm.password} onChange={(event) => setUserForm((current) => ({ ...current, password: event.target.value }))} /><TextField label="Confirm password" name="password_confirmation" type="password" minLength={12} required value={userForm.password_confirmation} onChange={(event) => setUserForm((current) => ({ ...current, password_confirmation: event.target.value }))} /></>}
            <FormActions saving={savingUser} saveLabel="Save user" onCancel={() => setShowForm(false)} />
        </form></FormModal>}
        {canAssign && <Card className="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
            <div><h2 className="font-semibold text-slate-900">Bulk role assignment</h2><p className="mt-1 text-sm text-slate-500">{selected.length} users selected. Your own account cannot be selected.</p></div>
            <div className="flex flex-wrap items-end gap-2"><label className="min-w-52 text-sm font-medium text-slate-700">Role<select className="field" value={selectedRole} onChange={(event) => setSelectedRole(event.target.value)}><option value="">Choose a role</option>{roles.filter((role) => role.is_active).map((role) => <option key={role.id} value={role.id}>{role.name}</option>)}</select></label><Button disabled={!selectedRole || !selected.length || working} onClick={() => updateRoleAssignment('POST')}>{working ? 'Saving…' : 'Assign role'}</Button><Button variant="secondary" disabled={!selectedRole || !selected.length || working} onClick={() => updateRoleAssignment('DELETE')}>Remove role</Button></div>
        </Card>}
        <PageSizeSelect perPage={perPage} onChange={(size) => { setPage(1); setPerPage(size); }} />
        <DataTable columns={[...(canAssign ? ['Select'] : []), '#', 'User', 'Email', 'Employee ID', 'Roles', 'Status', 'Last Login', 'Actions']}>
            {loading ? <tr><td colSpan={canAssign ? 9 : 8}><LoadingState label="Loading users…" /></td></tr> : visibleUsers.length ? visibleUsers.map((user, index) => <tr key={user.id}>
                {canAssign && <td className="px-5 py-4"><input aria-label={`Select ${user.name}`} type="checkbox" checked={selected.includes(user.id)} disabled={!user.is_active || user.id === account?.data?.id} onChange={() => toggleUser(user.id)} className="size-4 rounded border-slate-300 text-indigo-700 focus:ring-indigo-600" /></td>}
                <td className="px-5 py-4 text-slate-500">{(page - 1) * perPage + index + 1}</td>
                <td className="px-5 py-4"><span className="font-semibold text-slate-900">{user.name}</span>{user.roles?.[0] && <span className="mt-0.5 block text-xs text-slate-500">{user.roles[0].name}</span>}</td>
                <td className="px-5 py-4 text-slate-600">{user.email}</td>
                <td className="px-5 py-4 font-mono text-xs text-slate-600">{user.employee_id || '—'}</td>
                <td className="px-5 py-4"><div className="flex flex-wrap gap-1.5">{(user.roles ?? []).map((role) => <Badge key={role.id} tone="brand">{role.name}</Badge>)}{!user.roles?.length && <span className="text-slate-400">No roles</span>}</div></td>
                <td className="px-5 py-4"><StatusBadge active={user.is_active} /></td>
                <td className="whitespace-nowrap px-5 py-4 text-slate-600">{user.last_login_at ? new Date(user.last_login_at).toLocaleString() : 'Never'}</td>
                <td className="px-5 py-4"><div className="flex items-center gap-1">{permissions.includes('core.users.update') && <IconButton icon="edit" label={`Edit ${user.name}`} onClick={() => beginUserEdit(user)} />}{permissions.includes(user.is_active ? 'core.users.deactivate' : 'core.users.activate') && <IconButton icon="power" tone={user.is_active ? 'danger' : 'default'} label={`${user.is_active ? 'Deactivate' : 'Activate'} ${user.name}`} onClick={() => setUserToToggle(user)} />}</div></td>
            </tr>) : <tr><td colSpan={canAssign ? 9 : 8}><EmptyState title="No users found" description="Try another name, email, employee ID, role, or status filter." /></td></tr>}
        </DataTable>
        <Pagination page={page} lastPage={lastPage} loading={loading} onPageChange={setPage} total={total} perPage={perPage} count={visibleUsers.length} />
        {canAssign && visibleUsers.length > 0 && <label className="flex items-center gap-2 text-sm text-slate-600"><input type="checkbox" checked={visibleUsers.filter((user) => user.is_active && user.id !== account?.data?.id).length > 0 && visibleUsers.filter((user) => user.is_active && user.id !== account?.data?.id).every((user) => selected.includes(user.id))} onChange={(event) => togglePageUsers(event.target.checked)} className="size-4 rounded border-slate-300 text-indigo-700 focus:ring-indigo-600" />Select active users on this page</label>}
        {userToToggle && <ConfirmDialog danger={userToToggle.is_active} title={`${userToToggle.is_active ? 'Deactivate' : 'Activate'} user`} description={`${userToToggle.is_active ? 'Deactivate' : 'Activate'} ${userToToggle.name}?`} confirmLabel={userToToggle.is_active ? 'Deactivate' : 'Activate'} onCancel={() => setUserToToggle(null)} onConfirm={() => { const user = userToToggle; setUserToToggle(null); toggleUserStatus(user); }} />}
    </section>;
}
