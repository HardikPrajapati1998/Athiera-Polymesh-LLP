import React, { useCallback, useEffect, useState } from 'react';
import { ActivityIndicator, RefreshControl, ScrollView, StyleSheet, Text, View } from 'react-native';
import { ActionButton, Badge, Button, Card, Check, EmptyState, Field, Notice, PageHeading, Pager, RowsPerPage, SearchBox, Select, Sheet, StatusBadge, confirmAction, errorMessage } from '../components.js';
import { useStyles } from '../theme.js';

const emptyForm = { name: '', email: '', employee_id: '', password: '', password_confirmation: '' };

export default function UsersScreen({ api, permissions, account }) {
    const s = useStyles((c) => StyleSheet.create({
        container: { padding: 16, paddingBottom: 48, gap: 12 },
        name: { fontSize: 15, fontWeight: '700', color: c.text, flexShrink: 1 },
        sub: { fontSize: 13, color: c.textSecondary },
        meta: { fontSize: 12, color: c.muted },
        top: { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', gap: 8 },
        wrap: { flexDirection: 'row', flexWrap: 'wrap', gap: 6, alignItems: 'center' },
        actions: { flexDirection: 'row', gap: 8, marginTop: 6 },
        title: { fontSize: 15, fontWeight: '800', color: c.text },
    }));
    const [users, setUsers] = useState([]);
    const [roles, setRoles] = useState([]);
    const [search, setSearch] = useState('');
    const [roleSearch, setRoleSearch] = useState('');
    const [roleFilter, setRoleFilter] = useState('');
    const [statusFilter, setStatusFilter] = useState('all');
    const [page, setPage] = useState(1);
    const [lastPage, setLastPage] = useState(1);
    const [total, setTotal] = useState(0);
    const [perPage, setPerPage] = useState(25);
    const [selected, setSelected] = useState([]);
    const [selectedRole, setSelectedRole] = useState('');
    const [editingUser, setEditingUser] = useState(null);
    const [showForm, setShowForm] = useState(false);
    const [form, setForm] = useState(emptyForm);
    const [savingUser, setSavingUser] = useState(false);
    const [loading, setLoading] = useState(true);
    const [refreshing, setRefreshing] = useState(false);
    const [working, setWorking] = useState(false);
    const [error, setError] = useState('');
    const [notice, setNotice] = useState('');
    const [formError, setFormError] = useState('');

    const canAssign = permissions.includes('core.users.assign-access');
    const canViewRoles = permissions.includes('core.roles.view');
    const visibleUsers = users.filter((user) => statusFilter === 'all' || (statusFilter === 'active' ? user.is_active : !user.is_active));
    const selectable = visibleUsers.filter((user) => user.is_active && user.id !== account?.data?.id);

    const load = useCallback(async () => {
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
            setError(errorMessage(exception));
        } finally {
            setLoading(false);
            setRefreshing(false);
        }
    }, [api, page, perPage, search, roleFilter, roleSearch, canAssign, canViewRoles]);

    useEffect(() => { const timer = setTimeout(load, 250); return () => clearTimeout(timer); }, [load]);

    function toggleUser(userId) {
        setSelected((current) => (current.includes(userId) ? current.filter((id) => id !== userId) : [...current, userId]));
    }

    function togglePageUsers(checked) {
        setSelected((current) => {
            const next = new Set(current);
            selectable.forEach((user) => (checked ? next.add(user.id) : next.delete(user.id)));
            return [...next];
        });
    }

    async function updateRoleAssignment(method) {
        if (!selectedRole || selected.length === 0 || working) return;
        setWorking(true);
        setError('');
        try {
            await api.request(`/api/v1/roles/${selectedRole}/users`, { method, body: JSON.stringify({ user_ids: selected }) });
            setNotice(method === 'POST' ? 'Role assigned to selected users.' : 'Role removed from selected users.');
            setSelected([]);
            await load();
        } catch (exception) {
            setError(errorMessage(exception));
        } finally {
            setWorking(false);
        }
    }

    function beginUserEdit(user = null) {
        setEditingUser(user);
        setForm(user ? { name: user.name, email: user.email, employee_id: user.employee_id ?? '' } : emptyForm);
        setFormError('');
        setShowForm(true);
    }

    async function saveUser() {
        setSavingUser(true);
        setFormError('');
        try {
            await api.request(editingUser ? `/api/v1/users/${editingUser.id}` : '/api/v1/users', { method: editingUser ? 'PUT' : 'POST', body: JSON.stringify(form) });
            setNotice(editingUser ? 'User profile updated.' : 'User account created.');
            setShowForm(false);
            setEditingUser(null);
            await load();
        } catch (exception) {
            setFormError(errorMessage(exception));
        } finally {
            setSavingUser(false);
        }
    }

    async function toggleUserStatus(user) {
        const confirmed = await confirmAction({ title: `${user.is_active ? 'Deactivate' : 'Activate'} user`, message: `${user.is_active ? 'Deactivate' : 'Activate'} ${user.name}?`, confirmLabel: user.is_active ? 'Deactivate' : 'Activate', destructive: user.is_active });
        if (!confirmed) return;
        setError('');
        try {
            await api.request(`/api/v1/users/${user.id}/${user.is_active ? 'deactivate' : 'activate'}`, { method: 'POST' });
            setNotice(`${user.name} was ${user.is_active ? 'deactivated' : 'activated'}.`);
            setSelected((current) => current.filter((id) => id !== user.id));
            await load();
        } catch (exception) {
            setError(errorMessage(exception));
        }
    }

    const resetFilters = () => { setPage(1); setSearch(''); setRoleSearch(''); setRoleFilter(''); setStatusFilter('all'); };
    const filtersDirty = Boolean(search || roleSearch || roleFilter || statusFilter !== 'all');

    return <>
        <ScrollView contentContainerStyle={s.container} keyboardShouldPersistTaps="handled" refreshControl={<RefreshControl refreshing={refreshing} onRefresh={() => { setRefreshing(true); load(); }} />}>
            <PageHeading breadcrumb="Users / List" title="Users" description="Manage ERP users, their roles and status." />
            {permissions.includes('core.users.create') ? <Button title="+ Add User" onPress={() => beginUserEdit()} /> : null}
            <SearchBox placeholder="Search by name, email or employee ID" value={search} onChangeText={(value) => { setPage(1); setSearch(value); }} />
            {canViewRoles ? <SearchBox placeholder="Find a role" value={roleSearch} onChangeText={setRoleSearch} /> : null}
            {canViewRoles ? <Select placeholder="Role: All" value={roleFilter} onChange={(value) => { setPage(1); setRoleFilter(value); }} options={[{ value: '', label: 'Role: All' }, ...roles.map((role) => ({ value: role.id, label: role.name }))]} /> : null}
            <Select placeholder="Status: All" value={statusFilter} onChange={setStatusFilter} options={[{ value: 'all', label: 'Status: All' }, { value: 'active', label: 'Active' }, { value: 'inactive', label: 'Inactive' }]} />
            {filtersDirty ? <Button small variant="ghost" title="Reset filters" onPress={resetFilters} /> : null}
            <Notice tone="success">{notice}</Notice>
            <RowsPerPage perPage={perPage} onPerPage={(size) => { setPage(1); setPerPage(size); }} />
            <Notice>{error}</Notice>
            {canAssign ? <Card style={{ gap: 10 }}>
                <Text style={s.title}>Bulk role assignment</Text>
                <Text style={s.meta}>{selected.length} users selected. Your own account cannot be selected.</Text>
                <Select placeholder="Choose a role" value={selectedRole} onChange={setSelectedRole} options={roles.filter((role) => role.is_active).map((role) => ({ value: role.id, label: role.name }))} />
                <View style={s.actions}>
                    <Button style={{ flex: 1 }} title="Assign role" busy={working} disabled={!selectedRole || !selected.length} onPress={() => updateRoleAssignment('POST')} />
                    <Button style={{ flex: 1 }} variant="secondary" title="Remove role" disabled={!selectedRole || !selected.length || working} onPress={() => updateRoleAssignment('DELETE')} />
                </View>
            </Card> : null}
            {canAssign && visibleUsers.length > 0 ? <Check label="Select active users on this page" disabled={selectable.length === 0} checked={selectable.length > 0 && selectable.every((user) => selected.includes(user.id))} onChange={togglePageUsers} /> : null}
            {visibleUsers.map((user, index) => <Card key={user.id} style={{ gap: 6 }}>
                <View style={s.top}>
                    {canAssign ? <Check checked={selected.includes(user.id)} disabled={!user.is_active || user.id === account?.data?.id} onChange={() => toggleUser(user.id)}><Text style={s.name}>{(page - 1) * perPage + index + 1}. {user.name}</Text></Check> : <Text style={s.name}>{(page - 1) * perPage + index + 1}. {user.name}</Text>}
                    <StatusBadge active={user.is_active} />
                </View>
                <Text style={s.sub}>{user.email}</Text>
                <Text style={s.meta}>Employee ID: {user.employee_id || '—'}</Text>
                <View style={s.wrap}>{(user.roles ?? []).map((role) => <Badge key={role.id} tone="brand">{role.name}</Badge>)}{!user.roles?.length ? <Text style={s.meta}>No roles</Text> : null}</View>
                <Text style={s.meta}>Last login: {user.last_login_at ? new Date(user.last_login_at).toLocaleString() : 'Never'}</Text>
                <View style={s.actions}>
                    {permissions.includes('core.users.update') ? <ActionButton label="Edit" onPress={() => beginUserEdit(user)} /> : null}
                    {permissions.includes(user.is_active ? 'core.users.deactivate' : 'core.users.activate') ? <ActionButton tone={user.is_active ? 'danger' : 'default'} label={user.is_active ? 'Deactivate' : 'Activate'} onPress={() => toggleUserStatus(user)} /> : null}
                </View>
            </Card>)}
            {loading && !refreshing ? <ActivityIndicator style={{ margin: 16 }} /> : null}
            {!loading && visibleUsers.length === 0 && !error ? <EmptyState title="No users found" description="Try another name, email, employee ID, role, or status filter." /> : null}
            <Pager page={page} lastPage={lastPage} total={total} perPage={perPage} count={visibleUsers.length} loading={loading} onPage={setPage} onPerPage={(size) => { setPage(1); setPerPage(size); }} />
        </ScrollView>
        <Sheet visible={showForm} title={editingUser ? `Edit ${editingUser.name}` : 'Create a user account'} onClose={() => setShowForm(false)} actionLabel={savingUser ? 'Saving…' : 'Save'} onAction={saveUser} actionDisabled={savingUser}>
            <Notice>{formError}</Notice>
            <Field label="Name" required maxLength={255} value={form.name} onChangeText={(value) => setForm((current) => ({ ...current, name: value }))} />
            <Field label="Email" required maxLength={255} autoCapitalize="none" keyboardType="email-address" value={form.email} onChangeText={(value) => setForm((current) => ({ ...current, email: value }))} />
            <Field label="Employee ID" maxLength={100} autoCapitalize="none" value={form.employee_id} onChangeText={(value) => setForm((current) => ({ ...current, employee_id: value }))} />
            {!editingUser ? <>
                <Field label="Temporary password" required secureTextEntry value={form.password} onChangeText={(value) => setForm((current) => ({ ...current, password: value }))} />
                <Field label="Confirm password" required secureTextEntry value={form.password_confirmation} onChangeText={(value) => setForm((current) => ({ ...current, password_confirmation: value }))} />
                <Text style={s.meta}>Password must be at least 12 characters.</Text>
            </> : null}
        </Sheet>
    </>;
}
