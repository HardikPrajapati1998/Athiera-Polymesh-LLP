import React, { useCallback, useEffect, useState } from 'react';
import { ActivityIndicator, RefreshControl, ScrollView, StyleSheet, Text, View } from 'react-native';
import { ActionButton, Button, Card, EmptyState, Field, Notice, PageHeading, Pager, RowsPerPage, SearchBox, Select, Sheet, StatusBadge, confirmAction, errorMessage } from '../components.js';
import { useStyles } from '../theme.js';

const emptyForm = { name: '', code: '', module_id: '', description: '', parent_permission_id: '', sort_order: '0' };

export default function PermissionsScreen({ api, permissions }) {
    const s = useStyles((c) => StyleSheet.create({
        container: { padding: 16, paddingBottom: 48, gap: 12 },
        name: { fontSize: 13, color: c.textSecondary },
        code: { fontSize: 13, fontWeight: '800', color: c.text, flexShrink: 1 },
        sub: { fontSize: 13, color: c.textSecondary },
        meta: { fontSize: 12, color: c.muted },
        top: { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', gap: 8 },
        actions: { flexDirection: 'row', gap: 8, marginTop: 6 },
    }));
    const [rows, setRows] = useState([]);
    const [modules, setModules] = useState([]);
    const [page, setPage] = useState(1);
    const [lastPage, setLastPage] = useState(1);
    const [total, setTotal] = useState(0);
    const [perPage, setPerPage] = useState(25);
    const [search, setSearch] = useState('');
    const [moduleFilter, setModuleFilter] = useState('');
    const [form, setForm] = useState(emptyForm);
    const [editing, setEditing] = useState(null);
    const [showForm, setShowForm] = useState(false);
    const [loading, setLoading] = useState(true);
    const [refreshing, setRefreshing] = useState(false);
    const [saving, setSaving] = useState(false);
    const [error, setError] = useState('');
    const [notice, setNotice] = useState('');
    const [formError, setFormError] = useState('');

    const load = useCallback(async () => {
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
            setError(errorMessage(exception));
        } finally {
            setLoading(false);
            setRefreshing(false);
        }
    }, [api, perPage, page, moduleFilter, permissions]);

    useEffect(() => { load(); }, [load]);

    const visibleRows = rows.filter((row) => `${row.name} ${row.code} ${row.module_record?.name ?? row.module}`.toLowerCase().includes(search.toLowerCase()));

    function beginCreate() {
        setEditing(null);
        setForm(emptyForm);
        setFormError('');
        setShowForm(true);
    }

    function beginEdit(permission) {
        setEditing(permission);
        setForm({ ...permission, module_id: String(permission.module_id ?? ''), parent_permission_id: String(permission.parent_permission_id ?? ''), description: permission.description ?? '', code: permission.code, sort_order: String(permission.sort_order ?? 0) });
        setFormError('');
        setShowForm(true);
    }

    async function save() {
        setSaving(true);
        setFormError('');
        try {
            const payload = { ...form, module_id: Number(form.module_id), parent_permission_id: form.parent_permission_id ? Number(form.parent_permission_id) : null, sort_order: Number(form.sort_order) };
            payload.module = modules.find((item) => item.id === payload.module_id)?.code;
            await api.request(editing ? `/api/v1/permissions/${editing.id}` : '/api/v1/permissions', { method: editing ? 'PUT' : 'POST', body: JSON.stringify(payload) });
            setNotice(editing ? 'Permission updated.' : 'Permission registered.');
            setShowForm(false);
            setEditing(null);
            await load();
        } catch (exception) {
            setFormError(errorMessage(exception));
        } finally {
            setSaving(false);
        }
    }

    async function deactivate(permission) {
        const confirmed = await confirmAction({ title: 'Deactivate permission', message: `${permission.code} will no longer grant access to any role.`, confirmLabel: 'Deactivate', destructive: true });
        if (!confirmed) return;
        setError('');
        try {
            await api.request(`/api/v1/permissions/${permission.id}/deactivate`, { method: 'PATCH' });
            setNotice(`${permission.code} is inactive and no longer grants access.`);
            await load();
        } catch (exception) {
            setError(errorMessage(exception));
        }
    }

    const set = (key) => (value) => setForm((current) => ({ ...current, [key]: value }));
    const moduleValid = modules.some((module) => module.id === Number(form.module_id) && module.is_active);

    return <>
        <ScrollView contentContainerStyle={s.container} keyboardShouldPersistTaps="handled" refreshControl={<RefreshControl refreshing={refreshing} onRefresh={() => { setRefreshing(true); load(); }} />}>
            <PageHeading breadcrumb="Permissions / List" title="Permissions" description="View and manage permission keys in the system." />
            {permissions.includes('core.permissions.create') ? <Button title="+ Add Permission" onPress={beginCreate} /> : null}
            <SearchBox placeholder="Search permission key…" value={search} onChangeText={setSearch} />
            <Select placeholder="Module: All" value={moduleFilter} onChange={(value) => { setPage(1); setModuleFilter(value); }} options={[{ value: '', label: 'Module: All' }, ...modules.map((module) => ({ value: module.code, label: module.name }))]} />
            {search || moduleFilter ? <Button small variant="ghost" title="Reset filters" onPress={() => { setSearch(''); setPage(1); setModuleFilter(''); }} /> : null}
            <RowsPerPage perPage={perPage} onPerPage={(size) => { setPage(1); setPerPage(size); }} />
            <Notice tone="success">{notice}</Notice>
            <Notice>{error}</Notice>
            {visibleRows.map((row, index) => <Card key={row.id} style={{ gap: 6 }}>
                <View style={s.top}><Text style={s.code}>{(page - 1) * perPage + index + 1}. {row.code}</Text><StatusBadge active={row.is_active} /></View>
                <Text style={s.name}>{row.name}</Text>
                <Text style={s.sub}>{row.description || '—'}</Text>
                <Text style={s.meta}>Module: {row.module_record?.name ?? row.module}</Text>
                <View style={s.actions}>
                    {permissions.includes('core.permissions.update') ? <ActionButton label="Edit" onPress={() => beginEdit(row)} /> : null}
                    {permissions.includes('core.permissions.deactivate') && row.is_active ? <ActionButton tone="danger" label="Deactivate" onPress={() => deactivate(row)} /> : null}
                </View>
            </Card>)}
            {loading && !refreshing ? <ActivityIndicator style={{ margin: 16 }} /> : null}
            {!loading && visibleRows.length === 0 && !error ? <EmptyState title="No permissions found" description="Register a permission under a module to make it assignable to roles." /> : null}
            <Pager page={page} lastPage={lastPage} total={total} perPage={perPage} count={visibleRows.length} loading={loading} onPage={setPage} onPerPage={(size) => { setPage(1); setPerPage(size); }} />
        </ScrollView>
        <Sheet visible={showForm} title={editing ? `Edit ${editing.code}` : 'Register a permission'} onClose={() => setShowForm(false)} actionLabel={saving ? 'Saving…' : 'Save'} onAction={save} actionDisabled={saving || !moduleValid}>
            <Notice>{formError}</Notice>
            <Field label="Permission name" required maxLength={120} value={form.name} onChangeText={set('name')} />
            <Field label="Permission code" required maxLength={160} autoCapitalize="none" editable={!editing} placeholder="inventory.products.view" value={form.code} onChangeText={(value) => set('code')(value.toLowerCase())} />
            <Select label="Module or submodule" required placeholder="Select a module" value={form.module_id} onChange={set('module_id')} options={modules.filter((module) => module.is_active).map((module) => ({ value: String(module.id), label: module.parent_id ? `↳ ${modules.find((parent) => parent.id === module.parent_id)?.name ?? ''} / ${module.name}` : module.name }))} />
            <Field label="Display order" keyboardType="number-pad" value={String(form.sort_order)} onChangeText={set('sort_order')} />
            <Select label="Parent permission" value={form.parent_permission_id} onChange={set('parent_permission_id')} options={[{ value: '', label: 'No parent' }, ...rows.filter((row) => row.is_active && row.id !== editing?.id).map((row) => ({ value: String(row.id), label: row.code }))]} />
            <Field label="Description" maxLength={2000} multiline value={form.description} onChangeText={set('description')} />
        </Sheet>
    </>;
}
