import React, { useCallback, useEffect, useState } from 'react';
import { ActivityIndicator, RefreshControl, ScrollView, Text, TouchableOpacity, View } from 'react-native';
import { Button, Card, EmptyState, Notice, Pager, RowsPerPage, SearchBox, Select, Sheet, confirmAction, errorMessage } from '../components.js';
import NavIcon from '../NavIcon.js';
import { useTheme } from '../theme.js';
import { KeyValues } from '../hrms/kit.js';
import { ERP_API, formatCell, humanize, initialForm, toPayload, toQuery } from './data.js';
import { ErpField, LookupField, StatusPill } from './fields.js';
import { FilterButton, StatusChips, TopBar } from './ui.js';

const NEGATIVE = /^(cancel|lost|expired|reject|closed short|unload)/i;
const STATUS_COLUMNS = ['status', 'qc_status', 'decision', 'approval_status', 'match_status'];

/** Create / edit form for a catalog resource, including its document lines. */
function RecordForm({ api, meta, resource, record, onClose, onSaved }) {
    const { colors } = useTheme();
    const fields = meta.fields.filter((field) => !field.readonly && !field.hidden);
    const lineFields = meta.lines?.fields.filter((field) => !field.readonly && !field.hidden) ?? [];
    const newLine = (row = null) => ({ key: `${Date.now()}-${Math.random()}`, row, values: initialForm(lineFields, row) });
    const [form, setForm] = useState(() => initialForm(meta.fields, record));
    const [lines, setLines] = useState(() => record?.lines?.map(newLine) ?? (meta.lines ? [newLine()] : []));
    const [errors, setErrors] = useState({});
    const [error, setError] = useState('');
    const [busy, setBusy] = useState(false);

    async function save() {
        setBusy(true);
        setError('');
        setErrors({});
        try {
            const payload = toPayload(meta.fields, form);
            if (meta.lines) payload.lines = lines.map((line) => toPayload(meta.lines.fields, line.values));
            await api.request(record ? `${ERP_API}/resources/${resource}/${record.id}` : `${ERP_API}/resources/${resource}`, { method: record ? 'PUT' : 'POST', body: JSON.stringify(payload) });
            onSaved(`${meta.singular} ${record ? 'updated' : 'created'}.`);
        } catch (exception) {
            setErrors(exception.errors ?? {});
            setError(errorMessage(exception));
            setBusy(false);
        }
    }

    const update = (key, name, value) => setLines((current) => current.map((line) => (line.key === key ? { ...line, values: { ...line.values, [name]: value } } : line)));

    return <Sheet visible title={record ? `Edit ${meta.singular.toLowerCase()}` : `New ${meta.singular.toLowerCase()}`} onClose={onClose} actionLabel={busy ? 'Saving…' : 'Save'} onAction={save}>
        <Notice>{error}</Notice>
        {fields.map((field) => <ErpField key={field.name} api={api} field={field} value={form[field.name]} initialLabel={record?.[`${field.name}_label`]} error={errors[field.name]?.[0]} onChange={(name, value) => setForm((current) => ({ ...current, [name]: value }))} />)}
        {meta.lines ? <View style={{ gap: 12 }}>
            <Text style={{ color: colors.text, fontSize: 15, fontWeight: '800' }}>Lines</Text>
            <Notice>{errors.lines?.[0]}</Notice>
            {lines.map((line, index) => <Card key={line.key} style={{ gap: 12 }}>
                <View style={{ flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center' }}>
                    <Text style={{ color: colors.muted, fontWeight: '700' }}>Line {index + 1}</Text>
                    <TouchableOpacity accessibilityRole="button" accessibilityLabel={`Remove line ${index + 1}`} onPress={() => setLines((current) => current.filter((item) => item.key !== line.key))}><Text style={{ color: colors.danger, fontWeight: '700' }}>Remove</Text></TouchableOpacity>
                </View>
                {lineFields.map((field) => <ErpField key={field.name} api={api} field={field} value={line.values[field.name]} initialLabel={line.row?.[`${field.name}_label`]} error={errors[`lines.${index}.${field.name}`]?.[0]} onChange={(name, value) => update(line.key, name, value)} />)}
            </Card>)}
            <Button small variant="secondary" title="+ Add line" onPress={() => setLines((current) => [...current, newLine()])} />
        </View> : null}
    </Sheet>;
}

/** Small form for a workflow action that needs input, such as scanning a bale code. */
function PromptForm({ api, action, onClose, onSubmit }) {
    const [form, setForm] = useState(() => initialForm(action.prompt));
    const [error, setError] = useState('');
    const [busy, setBusy] = useState(false);

    async function submit() {
        setBusy(true);
        setError('');
        try { await onSubmit(toPayload(action.prompt, form)); } catch (exception) { setError(errorMessage(exception)); setBusy(false); }
    }

    return <Sheet visible title={action.label} onClose={onClose} actionLabel={busy ? 'Saving…' : action.label} onAction={submit}>
        <Notice>{error}</Notice>
        {action.prompt.map((field) => <ErpField key={field.name} api={api} field={field} value={form[field.name]} onChange={(name, value) => setForm((current) => ({ ...current, [name]: value }))} />)}
    </Sheet>;
}

/** One record with its lines and every action the user is allowed to run on it. */
function RecordDetail({ api, permissions, meta, resource, row, rowActions, onClose, onChanged }) {
    const { colors } = useTheme();
    const [full, setFull] = useState(null);
    const [error, setError] = useState('');
    const [notice, setNotice] = useState('');
    const [busy, setBusy] = useState(false);
    const [prompt, setPrompt] = useState(null);
    const [editing, setEditing] = useState(false);
    const can = (action) => permissions.includes(`erp.${resource}.${action}`);
    const data = full ?? row;
    const fieldMap = Object.fromEntries(meta.fields.map((field) => [field.name, field]));

    const load = useCallback(() => api.request(`${ERP_API}/resources/${resource}/${row.id}`).then((response) => setFull(response.data)).catch((exception) => setError(errorMessage(exception))), [api, resource, row.id]);
    useEffect(() => { load(); }, [load]);

    const post = (path, body = {}) => api.request(`${ERP_API}/${path}`, { method: 'POST', body: JSON.stringify(body) });

    async function done(message) {
        setPrompt(null);
        setEditing(false);
        setNotice(message);
        onChanged();
        await load();
    }

    async function run(request, message) {
        setBusy(true);
        setError('');
        setNotice('');
        try {
            await request();
            await done(message);
        } catch (exception) {
            setError(errorMessage(exception));
        } finally {
            setBusy(false);
        }
    }

    async function perform(action) {
        setNotice('');
        setError('');
        if (action.prompt) { setPrompt(action); return; }
        if (action.confirm && !(await confirmAction({ title: action.label, message: action.confirm, confirmLabel: action.label }))) return;
        await run(() => post(action.path(data)), action.success);
    }

    async function cancel() {
        if (!(await confirmAction({ title: `Cancel this ${meta.singular.toLowerCase()}?`, message: 'Posted stock is reversed and the record is kept for audit.', confirmLabel: 'Cancel record', destructive: true }))) return;
        await run(() => post(`resources/${resource}/${row.id}/cancel`), `${meta.singular} cancelled.`);
    }

    async function remove() {
        if (!(await confirmAction({ title: `Delete this ${meta.singular.toLowerCase()}?`, message: 'It is hidden from lists but kept in the audit history.', confirmLabel: 'Delete', destructive: true }))) return;
        setBusy(true);
        try {
            await api.request(`${ERP_API}/resources/${resource}/${row.id}`, { method: 'DELETE' });
            onChanged(`${meta.singular} deleted.`);
            onClose();
        } catch (exception) {
            setError(errorMessage(exception));
            setBusy(false);
        }
    }

    const editable = meta.writes && !meta.no_update && can('update') && (meta.mode === 'master' || meta.editable.includes(data.status));
    const workflow = rowActions.filter((action) => can(action.permission) && (!action.when || action.when(data)));
    const transitions = Object.entries(meta.transitions[data.status] ?? {}).filter(([, permission]) => can(permission));
    const cancellable = (meta.mode === 'document' || meta.actions.includes('cancel')) && can('cancel') && !['cancelled', 'rejected'].includes(data.status);
    const deletable = meta.mode === 'master' && can('delete');
    const lineFields = meta.lines?.fields.filter((field) => !field.hidden) ?? [];

    return <Sheet visible title={`${meta.singular} details`} onClose={onClose}>
        <Notice>{error}</Notice>
        <Notice tone="success">{notice}</Notice>
        <Card style={{ gap: 6 }}>
            <View style={{ flexDirection: 'row', alignItems: 'center', gap: 10 }}>
                <Text style={{ flex: 1, color: colors.text, fontSize: 20, fontWeight: '800' }} numberOfLines={2}>{formatCell(fieldMap[meta.columns[0]], data, meta.columns[0])}</Text>
                <StatusPill status={data.status} />
            </View>
            {meta.columns.find((name) => /date/.test(name)) ? <Text style={{ color: colors.muted, fontSize: 13 }}>{formatCell(fieldMap[meta.columns.find((name) => /date/.test(name))], data, meta.columns.find((name) => /date/.test(name)))}</Text> : null}
        </Card>
        <KeyValues rows={meta.fields.filter((field) => !field.hidden).map((field) => [field.label, formatCell(field, data, field.name)])} />
        {meta.columns.filter((name) => !fieldMap[name] && name !== 'status' && data[name] !== undefined).map((name) => <KeyValues key={name} rows={[[humanize(name), formatCell(null, data, name)]]} />)}
        {meta.lines && !full && !error ? <ActivityIndicator /> : null}
        {(data.lines ?? []).map((line, index) => <Card key={line.id}>
            <Text style={{ color: colors.text, fontWeight: '800', marginBottom: 4 }}>Line {index + 1}</Text>
            <KeyValues rows={lineFields.map((field) => [field.label, formatCell(field, line, field.name)])} />
        </Card>)}
        {busy ? <ActivityIndicator /> : <View style={{ gap: 10 }}>
            {workflow.map((action) => <Button key={action.label} variant={NEGATIVE.test(action.label) ? 'danger' : 'primary'} title={action.label} onPress={() => perform(action)} />)}
            {transitions.map(([to]) => <Button key={to} variant={NEGATIVE.test(humanize(to)) ? 'danger' : 'secondary'} title={humanize(to)} onPress={() => run(() => post(`resources/${resource}/${row.id}/transition`, { to }), `${meta.singular} moved to ${humanize(to)}.`)} />)}
            {editable ? <Button variant="secondary" title="Edit" disabled={Boolean(meta.lines) && !full} onPress={() => { setNotice(''); setEditing(true); }} /> : null}
            {cancellable ? <Button variant="danger" title="Cancel" onPress={cancel} /> : null}
            {deletable ? <Button variant="danger" title="Delete" onPress={remove} /> : null}
        </View>}
        {prompt ? <PromptForm api={api} action={prompt} onClose={() => setPrompt(null)} onSubmit={async (values) => { await post(prompt.path(data), values); await done(prompt.success); }} /> : null}
        {editing ? <RecordForm api={api} meta={meta} resource={resource} record={data} onClose={() => setEditing(false)} onSaved={done} /> : null}
    </Sheet>;
}

/** Metadata-driven list, form and workflow manager for any ERP catalog resource. */
export default function ResourceManager({ api, permissions, resource, rowActions = [], header, title, onBack }) {
    const { colors } = useTheme();
    const [meta, setMeta] = useState(null);
    const [rows, setRows] = useState([]);
    const [pageMeta, setPageMeta] = useState({ total: 0, last_page: 1 });
    const [page, setPage] = useState(1);
    const [perPage, setPerPage] = useState(20);
    const [search, setSearch] = useState('');
    const [filters, setFilters] = useState({});
    const [loading, setLoading] = useState(true);
    const [refreshing, setRefreshing] = useState(false);
    const [error, setError] = useState('');
    const [notice, setNotice] = useState('');
    const [selected, setSelected] = useState(null);
    const [creating, setCreating] = useState(false);
    const [showFilters, setShowFilters] = useState(false);
    const [tick, setTick] = useState(0);

    useEffect(() => {
        api.request(`${ERP_API}/meta/${resource}`).then((response) => setMeta(response.data)).catch((exception) => { setError(errorMessage(exception)); setLoading(false); });
    }, [api, resource]);

    useEffect(() => {
        if (!meta) return undefined;
        let current = true;
        setLoading(true);
        const handle = setTimeout(async () => {
            try {
                const response = await api.request(`${ERP_API}/resources/${resource}?${toQuery({ page, per_page: perPage, search: search.trim(), ...filters })}`);
                if (!current) return;
                setRows(response.data ?? []);
                setPageMeta(response.meta ?? { total: 0, last_page: 1 });
                setError('');
            } catch (exception) {
                if (current) { setRows([]); setError(errorMessage(exception)); }
            } finally {
                if (current) { setLoading(false); setRefreshing(false); }
            }
        }, search ? 300 : 0);
        return () => { current = false; clearTimeout(handle); };
    }, [api, meta, resource, page, perPage, search, filters, tick]);

    const fieldMap = Object.fromEntries((meta?.fields ?? []).map((field) => [field.name, field]));
    const filterBy = (name, value) => { setPage(1); setFilters((current) => ({ ...current, [name]: value })); };
    const filterFields = (meta?.filters ?? []).map((name) => (name === 'status' ? { name, label: 'Status', choices: meta.statuses } : fieldMap[name])).filter((field) => field && field.name !== 'status' && ['lookup', 'select', undefined].includes(field.type));
    const statusOptions = meta?.filters?.includes('status') && meta.statuses?.length ? [{ value: '', label: 'All' }, ...meta.statuses.map((choice) => ({ value: choice, label: humanize(choice) }))] : null;
    const canCreate = meta?.writes && !meta.no_update && permissions.includes(`erp.${resource}.create`);
    const [first, ...rest] = (meta?.columns ?? []).filter((name) => name !== 'status');
    const dateName = rest.find((name) => /date/.test(name));
    const amountName = rest.find((name) => /(amount|total|value)/.test(name)) ?? rest.find((name) => /(qty|weight|kg)/.test(name));
    const detailNames = rest.filter((name) => name !== dateName && name !== amountName).slice(0, 3);
    const extraFilters = Object.entries(filters).some(([name, value]) => name !== 'status' && value !== '' && value !== undefined);

    return <ScrollView contentContainerStyle={{ padding: 16, paddingBottom: 48, gap: 12 }} keyboardShouldPersistTaps="handled" refreshControl={<RefreshControl refreshing={refreshing} onRefresh={() => { setRefreshing(true); setTick((value) => value + 1); }} />}>
        <TopBar title={title ?? meta?.title ?? ''} onBack={onBack} onCreate={canCreate ? () => { setNotice(''); setCreating(true); } : undefined} />
        {header}
        {meta?.search || filterFields.length || meta?.mode === 'master' ? <View style={{ flexDirection: 'row', gap: 10, alignItems: 'flex-start' }}>
            <View style={{ flex: 1 }}>{meta?.search ? <SearchBox placeholder={`Search ${meta.title.toLowerCase()}…`} value={search} onChangeText={(value) => { setPage(1); setSearch(value); }} /> : null}</View>
            {filterFields.length || meta?.mode === 'master' ? <FilterButton active={extraFilters} onPress={() => setShowFilters((value) => !value)} /> : null}
        </View> : null}
        {statusOptions ? <StatusChips options={statusOptions} value={filters.status ?? ''} onChange={(value) => filterBy('status', value)} /> : null}
        {showFilters ? <Card style={{ gap: 12 }}>
            {filterFields.map((field) => (field.type === 'lookup'
                ? <LookupField key={field.name} api={api} label={field.label} resource={field.lookup} value={filters[field.name] ?? ''} onChange={(value) => filterBy(field.name, value)} />
                : <Select key={field.name} label={field.label} value={filters[field.name] ?? ''} onChange={(value) => filterBy(field.name, value)} options={[{ value: '', label: 'All' }, ...(field.choices ?? []).map((choice) => ({ value: choice, label: humanize(choice) }))]} />))}
            {meta?.mode === 'master' ? <Select label="Active" value={filters.is_active ?? ''} onChange={(value) => filterBy('is_active', value)} options={[{ value: '', label: 'All' }, { value: '1', label: 'Active' }, { value: '0', label: 'Inactive' }]} /> : null}
            <RowsPerPage perPage={perPage} onPerPage={(size) => { setPage(1); setPerPage(size); }} />
        </Card> : null}
        <Notice>{error}</Notice>
        <Notice tone="success">{notice}</Notice>
        {meta ? rows.map((row) => <TouchableOpacity key={row.id} accessibilityRole="button" activeOpacity={0.8} onPress={() => { setNotice(''); setSelected(row); }}>
            <Card style={{ flexDirection: 'row', alignItems: 'center', gap: 10, padding: 14 }}>
                <View style={{ flex: 1, gap: 5 }}>
                    <View style={{ flexDirection: 'row', alignItems: 'center', gap: 8, flexWrap: 'wrap' }}>
                        <Text style={{ color: colors.text, fontSize: 16, fontWeight: '800', flexShrink: 1 }} numberOfLines={2}>{formatCell(fieldMap[first], row, first)}</Text>
                        <StatusPill status={row.status} />
                    </View>
                    {dateName ? <Text style={{ color: colors.muted, fontSize: 13 }}>📅 {formatCell(fieldMap[dateName], row, dateName)}</Text> : null}
                    {detailNames.map((name) => <View key={name} style={{ flexDirection: 'row', alignItems: 'center', gap: 6 }}>
                        <Text style={{ color: colors.muted, fontSize: 13 }}>{fieldMap[name]?.label ?? humanize(name)}:</Text>
                        {STATUS_COLUMNS.includes(name) && row[name] ? <StatusPill status={row[name]} /> : <Text style={{ flexShrink: 1, color: colors.textSecondary, fontSize: 13, fontWeight: '600' }} numberOfLines={1}>{formatCell(fieldMap[name], row, name)}</Text>}
                    </View>)}
                </View>
                {amountName ? <Text style={{ color: colors.text, fontSize: 15, fontWeight: '800', maxWidth: '38%' }} numberOfLines={1}>{formatCell(fieldMap[amountName], row, amountName)}</Text> : null}
                <NavIcon name="chevronRight" color={colors.muted} size={18} strokeWidth={2} />
            </Card>
        </TouchableOpacity>) : null}
        {loading && !refreshing ? <ActivityIndicator style={{ margin: 16 }} /> : null}
        {!loading && meta && rows.length === 0 && !error ? <EmptyState title={`No ${meta.title.toLowerCase()} found`} /> : null}
        <Pager page={page} lastPage={pageMeta.last_page ?? 1} total={pageMeta.total} perPage={perPage} count={rows.length} loading={loading} onPage={setPage} />
        {selected ? <RecordDetail api={api} permissions={permissions} meta={meta} resource={resource} row={selected} rowActions={rowActions} onClose={() => setSelected(null)}
            onChanged={(message) => { if (message) setNotice(message); setTick((value) => value + 1); }} /> : null}
        {creating ? <RecordForm api={api} meta={meta} resource={resource} record={null} onClose={() => setCreating(false)} onSaved={(message) => { setCreating(false); setNotice(message); setTick((value) => value + 1); }} /> : null}
    </ScrollView>;
}
