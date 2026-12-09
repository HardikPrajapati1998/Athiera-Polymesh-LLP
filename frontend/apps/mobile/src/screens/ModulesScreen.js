import React, { useCallback, useEffect, useState } from 'react';
import { ActivityIndicator, RefreshControl, ScrollView, StyleSheet, Text, View } from 'react-native';
import { ActionButton, Button, Card, EmptyState, Field, Notice, PageHeading, SearchBox, Select, Sheet, StatusBadge, confirmAction, errorMessage } from '../components.js';
import { useStyles } from '../theme.js';

const emptyForm = { name: '', code: '', description: '', parent_id: '', icon: '', route_prefix: '', sort_order: '0' };

export default function ModulesScreen({ api, permissions }) {
    const s = useStyles((c) => StyleSheet.create({
        container: { padding: 16, paddingBottom: 48, gap: 12 },
        name: { fontSize: 15, fontWeight: '700', color: c.text, flexShrink: 1 },
        code: { fontSize: 12, fontWeight: '700', color: c.textSecondary },
        sub: { fontSize: 13, color: c.textSecondary },
        meta: { fontSize: 12, color: c.muted },
        top: { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', gap: 8 },
        actions: { flexDirection: 'row', gap: 8, marginTop: 6 },
    }));
    const [modules, setModules] = useState([]);
    const [search, setSearch] = useState('');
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
            const response = await api.request(`/api/v1/modules${search ? `?search=${encodeURIComponent(search)}` : ''}`);
            setModules(response.data ?? []);
            setError('');
        } catch (exception) {
            setError(errorMessage(exception));
        } finally {
            setLoading(false);
            setRefreshing(false);
        }
    }, [api, search]);

    useEffect(() => { const timer = setTimeout(load, 250); return () => clearTimeout(timer); }, [load]);

    function beginCreate() {
        setEditing(null);
        setForm(emptyForm);
        setFormError('');
        setShowForm(true);
    }

    function beginEdit(module) {
        setEditing(module);
        setForm({ ...module, parent_id: module.parent_id ? String(module.parent_id) : '', description: module.description ?? '', icon: module.icon ?? '', route_prefix: module.route_prefix ?? '', sort_order: String(module.sort_order ?? 0) });
        setFormError('');
        setShowForm(true);
    }

    async function save() {
        setSaving(true);
        setFormError('');
        try {
            const payload = { ...form, parent_id: form.parent_id ? Number(form.parent_id) : null, sort_order: Number(form.sort_order) };
            await api.request(editing ? `/api/v1/modules/${editing.id}` : '/api/v1/modules', { method: editing ? 'PUT' : 'POST', body: JSON.stringify(payload) });
            setNotice(editing ? 'Module updated.' : 'Module registered.');
            setShowForm(false);
            setEditing(null);
            await load();
        } catch (exception) {
            setFormError(errorMessage(exception));
        } finally {
            setSaving(false);
        }
    }

    async function deactivate(module) {
        const confirmed = await confirmAction({ title: 'Deactivate module', message: `Permissions in ${module.name} will no longer grant access.`, confirmLabel: 'Deactivate', destructive: true });
        if (!confirmed) return;
        setError('');
        try {
            await api.request(`/api/v1/modules/${module.id}/deactivate`, { method: 'PATCH' });
            setNotice(`${module.name} is inactive. Permissions in this module no longer grant access.`);
            await load();
        } catch (exception) {
            setError(errorMessage(exception));
        }
    }

    const set = (key) => (value) => setForm((current) => ({ ...current, [key]: value }));

    return <>
        <ScrollView contentContainerStyle={s.container} keyboardShouldPersistTaps="handled" refreshControl={<RefreshControl refreshing={refreshing} onRefresh={() => { setRefreshing(true); load(); }} />}>
            <PageHeading breadcrumb="Modules / List" title="Modules" description="Manage ERP modules and their metadata." />
            {permissions.includes('core.modules.create') ? <Button title="+ Add Module" onPress={beginCreate} /> : null}
            <SearchBox placeholder="Search module by name…" value={search} onChangeText={setSearch} />
            {search ? <Button small variant="ghost" title="Reset filters" onPress={() => setSearch('')} /> : null}
            <Notice tone="success">{notice}</Notice>
            <Notice>{error}</Notice>
            {modules.map((module, index) => <Card key={module.id} style={{ gap: 6 }}>
                <View style={s.top}><Text style={s.name}>{index + 1}. {module.parent_id ? '↳ ' : ''}{module.name}</Text><StatusBadge active={module.is_active} /></View>
                <Text style={s.code}>{module.code}</Text>
                <Text style={s.sub}>{module.description || 'No description'}</Text>
                <Text style={s.meta}>{modules.find((parent) => parent.id === module.parent_id)?.name ? `Under ${modules.find((parent) => parent.id === module.parent_id).name} · ` : ''}{module.permissions?.length ?? 0} permissions</Text>
                <View style={s.actions}>
                    {module.code !== 'core' && permissions.includes('core.modules.update') ? <ActionButton label="Edit" onPress={() => beginEdit(module)} /> : null}
                    {module.code !== 'core' && permissions.includes('core.modules.deactivate') && module.is_active ? <ActionButton tone="danger" label="Deactivate" onPress={() => deactivate(module)} /> : null}
                </View>
            </Card>)}
            {loading && !refreshing ? <ActivityIndicator style={{ margin: 16 }} /> : null}
            {!loading && modules.length === 0 && !error ? <EmptyState title="No modules registered" description="Register an ERP module to organize its permissions." /> : null}
            {!loading && modules.length > 0 ? <Text style={[s.meta, { textAlign: 'center' }]}>Showing 1 to {modules.length} of {modules.length} entries</Text> : null}
        </ScrollView>
        <Sheet visible={showForm} title={editing ? `Edit ${editing.name}` : 'Register a module or submodule'} onClose={() => setShowForm(false)} actionLabel={saving ? 'Saving…' : 'Save'} onAction={save} actionDisabled={saving}>
            <Notice>{formError}</Notice>
            <Field label="Name" required maxLength={150} value={form.name} onChangeText={set('name')} />
            <Field label="Code" required maxLength={100} autoCapitalize="none" value={form.code} onChangeText={(value) => set('code')(value.toLowerCase().replace(/[^a-z0-9._-]+/g, '-'))} />
            <Select label="Parent module" value={form.parent_id} onChange={set('parent_id')} options={[{ value: '', label: 'Top-level module' }, ...modules.filter((module) => module.is_active && module.id !== editing?.id).map((module) => ({ value: String(module.id), label: module.name }))]} />
            <Field label="Icon name" maxLength={100} autoCapitalize="none" value={form.icon} onChangeText={set('icon')} />
            <Field label="Route prefix" maxLength={150} autoCapitalize="none" value={form.route_prefix} onChangeText={set('route_prefix')} />
            <Field label="Display order" keyboardType="number-pad" value={String(form.sort_order)} onChangeText={set('sort_order')} />
            <Field label="Description" maxLength={2000} multiline value={form.description} onChangeText={set('description')} />
        </Sheet>
    </>;
}
