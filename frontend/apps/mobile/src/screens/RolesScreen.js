import React, { useCallback, useEffect, useMemo, useState } from 'react';
import { ActivityIndicator, RefreshControl, ScrollView, StyleSheet, Text, TouchableOpacity, View } from 'react-native';
import { ActionButton, Badge, Button, Card, Check, Chip, EmptyState, Field, Notice, PageHeading, Pager, RowsPerPage, SearchBox, Segmented, StatusBadge, ToggleRow, confirmAction, errorMessage } from '../components.js';
import { useStyles, useTheme } from '../theme.js';

const initialForm = { name: '', slug: '', description: '', is_active: true, permission_ids: [] };

function isModulePathActive(module, modules) {
    let current = module;
    const visited = new Set();
    while (current) {
        if (!current.is_active || visited.has(current.id)) return false;
        visited.add(current.id);
        current = current.parent_id ? modules.find((candidate) => candidate.id === current.parent_id) : null;
    }
    return true;
}

export default function RolesScreen({ api, permissions }) {
    const { colors } = useTheme();
    const s = useStyles((c) => StyleSheet.create({
        container: { padding: 16, paddingBottom: 48, gap: 12 },
        name: { fontSize: 15, fontWeight: '700', color: c.text, flexShrink: 1 },
        sub: { fontSize: 13, color: c.textSecondary },
        meta: { fontSize: 12, color: c.muted },
        top: { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', gap: 8 },
        wrap: { flexDirection: 'row', flexWrap: 'wrap', gap: 6, alignItems: 'center' },
        actions: { flexDirection: 'row', gap: 8, marginTop: 6, flexWrap: 'wrap' },
        section: { fontSize: 16, fontWeight: '800', color: c.text },
        moduleHead: { flexDirection: 'row', alignItems: 'center', gap: 8, paddingVertical: 8 },
        moduleTitle: { flex: 1, fontSize: 14, fontWeight: '700', color: c.text },
        permName: { fontSize: 13, fontWeight: '600', color: c.text },
        permCode: { fontSize: 11, color: c.muted },
        preview: { backgroundColor: c.primarySubtle, borderRadius: 12, padding: 12 },
    }));
    const [roles, setRoles] = useState([]);
    const [modules, setModules] = useState([]);
    const [search, setSearch] = useState('');
    const [page, setPage] = useState(1);
    const [lastPage, setLastPage] = useState(1);
    const [total, setTotal] = useState(0);
    const [perPage, setPerPage] = useState(25);
    const [moduleSearch, setModuleSearch] = useState('');
    const [permissionSearch, setPermissionSearch] = useState('');
    const [form, setForm] = useState(initialForm);
    const [baseline, setBaseline] = useState(initialForm);
    const [permissionAssignmentsChanged, setPermissionAssignmentsChanged] = useState(false);
    const [editing, setEditing] = useState(null);
    const [showForm, setShowForm] = useState(false);
    const [tab, setTab] = useState('details');
    const [expanded, setExpanded] = useState({});
    const [loading, setLoading] = useState(true);
    const [refreshing, setRefreshing] = useState(false);
    const [submitting, setSubmitting] = useState(false);
    const [error, setError] = useState('');
    const [notice, setNotice] = useState('');
    const [formError, setFormError] = useState('');

    const load = useCallback(async () => {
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
            setError(errorMessage(exception));
        } finally {
            setLoading(false);
            setRefreshing(false);
        }
    }, [api, perPage, page, search, permissions]);

    useEffect(() => { const timer = setTimeout(load, 250); return () => clearTimeout(timer); }, [load]);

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
        setEditing(null);
        setForm(initialForm);
        setBaseline(initialForm);
        setPermissionAssignmentsChanged(false);
        setTab('details');
        setShowForm(true);
        setFormError('');
    }

    function beginEdit(role) {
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
        setTab('permissions');
        setShowForm(true);
        setFormError('');
    }

    function closeEditor() {
        setShowForm(false);
        setForm(baseline);
        setPermissionAssignmentsChanged(false);
    }

    function togglePermission(permissionId) {
        setPermissionAssignmentsChanged(true);
        setForm((current) => {
            const ids = new Set(current.permission_ids ?? []);
            if (ids.has(permissionId)) ids.delete(permissionId); else ids.add(permissionId);
            return { ...current, permission_ids: [...ids].sort((left, right) => left - right) };
        });
    }

    function setPermissionGroup(permissionIds, checked) {
        setPermissionAssignmentsChanged(true);
        setForm((current) => {
            const ids = new Set(current.permission_ids ?? []);
            permissionIds.forEach((id) => (checked ? ids.add(id) : ids.delete(id)));
            return { ...current, permission_ids: [...ids].sort((left, right) => left - right) };
        });
    }

    async function save() {
        if (!canSubmit || submitting) return;
        setSubmitting(true);
        setFormError('');
        try {
            const payload = { ...form };
            if (!canAssignPermissions || (editing && !permissionAssignmentsChanged)) delete payload.permission_ids;
            await api.request(editing ? `/api/v1/roles/${editing.id}` : '/api/v1/roles', { method: editing ? 'PUT' : 'POST', body: JSON.stringify(payload) });
            setNotice(editing ? 'Role updated.' : 'Role created.');
            setShowForm(false);
            setEditing(null);
            await load();
        } catch (exception) {
            setFormError(errorMessage(exception));
            if (!form.name || !form.slug) setTab('details');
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
            setError(errorMessage(exception));
        }
    }

    async function deleteRole(role) {
        const confirmed = await confirmAction({ title: 'Delete role', message: `Delete the ${role.name} role? This cannot be undone.`, confirmLabel: 'Delete role', destructive: true });
        if (!confirmed) return;
        setError('');
        try {
            await api.request(`/api/v1/roles/${role.id}`, { method: 'DELETE' });
            setNotice(`${role.name} was deleted.`);
            await load();
        } catch (exception) {
            setError(errorMessage(exception));
        }
    }

    if (showForm) {
        const moduleBlocks = modules.filter((module) => {
            const parentName = modules.find((parent) => parent.id === module.parent_id)?.name ?? '';
            const moduleMatches = !moduleSearch || `${module.name} ${module.code} ${parentName}`.toLowerCase().includes(moduleSearch.toLowerCase());
            const permissionMatches = !permissionSearch || (module.permissions ?? []).some((permission) => `${permission.name} ${permission.code}`.toLowerCase().includes(permissionSearch.toLowerCase()));
            return moduleMatches && permissionMatches;
        }).map((module) => {
            const visiblePermissions = (module.permissions ?? []).filter((permission) => permission.is_active && isModulePathActive(module, modules) && `${permission.name} ${permission.code}`.toLowerCase().includes(permissionSearch.toLowerCase()));
            return { module, visiblePermissions };
        }).filter((block) => block.visiblePermissions.length > 0);

        return <ScrollView contentContainerStyle={s.container} keyboardShouldPersistTaps="handled">
            <Text style={s.meta}>Roles / {editing ? 'Edit Role' : 'Create Role'}</Text>
            <PageHeading title={editing ? `Edit Role – ${editing.name}` : 'Create Role'} description="Assign module-wise permissions for this role." />
            {isDirty ? <Badge tone="warning">Unsaved changes</Badge> : null}
            <Segmented value={tab} onChange={setTab} options={[{ value: 'details', label: 'Role Details' }, { value: 'permissions', label: 'Permissions' }]} />
            <Notice>{formError}</Notice>
            {tab === 'details' ? <Card style={{ gap: 14 }}>
                <Text style={s.section}>Role Details</Text>
                <Field label="Role name" required maxLength={120} value={form.name} onChangeText={(name) => setForm((current) => ({ ...current, name, ...(!editing ? { slug: name.toLowerCase().trim().replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '') } : {}) }))} />
                <Field label="Role code" required maxLength={120} autoCapitalize="none" value={form.slug} onChangeText={(slug) => setForm((current) => ({ ...current, slug }))} />
                <Field label="Description" maxLength={2000} value={form.description} onChangeText={(description) => setForm((current) => ({ ...current, description }))} />
                {editing ? <ToggleRow label="Role is active" value={Boolean(form.is_active)} onChange={(value) => setForm((current) => ({ ...current, is_active: value }))} /> : null}
            </Card> : canAssignPermissions ? <Card style={{ gap: 12 }}>
                <View style={s.top}>
                    <View style={{ flex: 1 }}><Text style={s.section}>Permissions</Text><Text style={s.meta}>{selectedIds.length} selected. Changes apply when you save.</Text></View>
                    <Check label="Select All" checked={activePermissions.length > 0 && selectedIds.length >= activePermissions.length} onChange={(checked) => { if (checked) setPermissionGroup(activePermissions.map((permission) => permission.id), true); else { setPermissionAssignmentsChanged(true); setForm((current) => ({ ...current, permission_ids: [] })); } }} />
                </View>
                <Text style={s.meta}>Quick select by action</Text>
                <ScrollView horizontal showsHorizontalScrollIndicator={false} contentContainerStyle={{ gap: 8 }}>{permissionTypes.map((type) => <Chip key={type} label={`Select ${type}`} onPress={() => setPermissionGroup(activePermissions.filter((permission) => permission.code.split('.').at(-1) === type).map((permission) => permission.id), true)} />)}</ScrollView>
                <SearchBox placeholder="Search modules" value={moduleSearch} onChangeText={setModuleSearch} />
                <SearchBox placeholder="Search permissions by name or code" value={permissionSearch} onChangeText={setPermissionSearch} />
                {moduleBlocks.map(({ module, visiblePermissions }) => {
                    const allSelected = visiblePermissions.every((permission) => selectedIds.includes(permission.id));
                    const count = visiblePermissions.filter((permission) => selectedIds.includes(permission.id)).length;
                    const label = module.parent_id ? `${modules.find((parent) => parent.id === module.parent_id)?.name ?? 'Module'} / ${module.name}` : module.name;
                    const open = expanded[module.id] ?? Boolean(moduleSearch || permissionSearch);
                    return <View key={module.id} style={{ borderWidth: 1, borderColor: colors.border, borderRadius: 12, paddingHorizontal: 12 }}>
                        <View style={s.moduleHead}>
                            <Check checked={allSelected} onChange={(checked) => setPermissionGroup(visiblePermissions.map((permission) => permission.id), checked)}><View /></Check>
                            <TouchableOpacity style={{ flex: 1, flexDirection: 'row', alignItems: 'center' }} onPress={() => setExpanded((current) => ({ ...current, [module.id]: !open }))}>
                                <Text style={s.moduleTitle}>{label} ({count}/{visiblePermissions.length})</Text><Text style={{ color: colors.muted }}>{open ? '▴' : '▾'}</Text>
                            </TouchableOpacity>
                        </View>
                        {open ? <View style={{ paddingBottom: 8, paddingLeft: 8 }}>{visiblePermissions.map((permission) => <Check key={permission.id} checked={selectedIds.includes(permission.id)} onChange={() => togglePermission(permission.id)}><View style={{ flex: 1 }}><Text style={s.permName}>{permission.name}</Text><Text style={s.permCode}>{permission.code}</Text></View></Check>)}</View> : null}
                    </View>;
                })}
                {activePermissions.length === 0 ? <EmptyState title="No active permissions" description="Create permissions in the registry and they will appear here automatically." /> : null}
                <View style={s.preview}><Text style={{ color: colors.primary, fontWeight: '700', fontSize: 13 }}>Permission preview</Text><Text style={{ color: colors.primary, fontSize: 11, marginTop: 4 }}>{selectedCodes.length ? selectedCodes.join(' · ') : 'No permissions selected'}</Text></View>
            </Card> : <Notice tone="info">You can edit role details, but need the role permission assignment grant to change permissions.</Notice>}
            <View style={s.actions}>
                <Button style={{ flex: 1 }} variant="secondary" title="Cancel" onPress={closeEditor} />
                <Button style={{ flex: 1 }} busy={submitting} disabled={!canSubmit} title={editing ? 'Update Role' : 'Create Role'} onPress={save} />
            </View>
        </ScrollView>;
    }

    return <ScrollView contentContainerStyle={s.container} keyboardShouldPersistTaps="handled" refreshControl={<RefreshControl refreshing={refreshing} onRefresh={() => { setRefreshing(true); load(); }} />}>
        <PageHeading breadcrumb="Roles / List" title="Roles" description="Create and manage user roles." />
        {permissions.includes('core.roles.create') ? <Button title="+ Create Role" onPress={beginCreate} /> : null}
        <SearchBox placeholder="Search role by name…" value={search} onChangeText={(value) => { setPage(1); setSearch(value); }} />
        {search ? <Button small variant="ghost" title="Reset filters" onPress={() => { setPage(1); setSearch(''); }} /> : null}
        <RowsPerPage perPage={perPage} onPerPage={(size) => { setPage(1); setPerPage(size); }} />
        <Notice tone="success">{notice}</Notice>
        <Notice>{error}</Notice>
        {roles.map((role, index) => <Card key={role.id} style={{ gap: 6 }}>
            <View style={s.top}><Text style={s.name}>{(page - 1) * perPage + index + 1}. {role.name}</Text><StatusBadge active={role.is_active} /></View>
            <View style={s.wrap}><Badge tone={role.is_system ? 'brand' : 'neutral'}>{role.is_system ? 'System' : 'Custom'}</Badge><Text style={s.meta}>{role.slug} · {role.permissions?.length ?? 0} permissions · {role.users_count ?? 0} users</Text></View>
            <Text style={s.sub}>{role.description || 'No description'}</Text>
            <View style={s.actions}>
                {permissions.includes('core.roles.update') && !role.is_system ? <ActionButton label="Edit" onPress={() => beginEdit(role)} /> : null}
                {permissions.includes('core.roles.create') ? <ActionButton label="Clone" onPress={() => cloneRole(role)} /> : null}
                {permissions.includes('core.roles.delete') && !role.is_system && role.users_count === 0 ? <ActionButton tone="danger" label="Delete" onPress={() => deleteRole(role)} /> : null}
            </View>
        </Card>)}
        {loading && !refreshing ? <ActivityIndicator style={{ margin: 16 }} /> : null}
        {!loading && roles.length === 0 && !error ? <EmptyState title="No roles found" description="Create a custom role to define a new set of access rights." /> : null}
        <Pager page={page} lastPage={lastPage} total={total} perPage={perPage} count={roles.length} loading={loading} onPage={setPage} onPerPage={(size) => { setPage(1); setPerPage(size); }} />
    </ScrollView>;
}
