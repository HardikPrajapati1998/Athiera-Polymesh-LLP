import React, { useCallback, useEffect, useMemo, useState } from 'react';
import { ActivityIndicator, RefreshControl, ScrollView, StyleSheet, Text, TouchableOpacity, View } from 'react-native';
import * as ImagePicker from 'expo-image-picker';
import { ActionButton, Badge, Button, Card, Check, DateField, EmptyState, Field, Notice, PageHeading, Pager, RowsPerPage, SearchBox, Select, Sheet, confirmAction, errorMessage } from '../components.js';
import { useStyles, useTheme } from '../theme.js';

export const HRMS = '/api/v1/hrms';

export const label = (value) => String(value ?? '').replace(/[_-]+/g, ' ').replace(/^./, (first) => first.toUpperCase());
export const dash = (value) => (value === null || value === undefined || value === '' ? '—' : String(value));
export const formatDate = (value) => (value ? String(value).slice(0, 10) : '—');
export const formatDateTime = (value) => (value ? new Date(value).toLocaleString() : '—');
export const formatTime = (value) => (value ? new Date(value).toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' }) : '—');
export const money = (value) => (value === null || value === undefined ? '—' : Number(value).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 }));
export const minutes = (value) => (value === null || value === undefined ? '—' : `${Math.floor(value / 60)}h ${String(value % 60).padStart(2, '0')}m`);

const TONES = { approved: 'success', active: 'success', completed: 'success', present: 'success', paid: 'success', verified: 'success', accepted: 'success', processed: 'success', published: 'success', cleared: 'success', done: 'success', hired: 'success',
    pending: 'warning', submitted: 'warning', draft: 'neutral', in_progress: 'brand', scheduled: 'brand', open: 'brand', on_notice: 'warning', half_day: 'warning', incomplete: 'warning', hr_review: 'warning', calculated: 'brand', validated: 'brand',
    rejected: 'danger', cancelled: 'danger', absent: 'danger', declined: 'danger', closed: 'neutral', locked: 'neutral', inactive: 'neutral', separated: 'neutral', withdrawn: 'neutral' };
export const toneOf = (status) => TONES[status] ?? 'neutral';
export const StatusPill = ({ status }) => (status ? <Badge tone={toneOf(status)}>{label(status)}</Badge> : null);

/** Sends a JSON request under /api/v1/hrms. */
export const call = (api, path, method = 'POST', body) => api.request(`${HRMS}/${path}`, { method, ...(body === undefined ? {} : { body: JSON.stringify(body) }) });
export const query = (params) => new URLSearchParams(Object.entries(params ?? {}).filter(([, value]) => value !== '' && value !== null && value !== undefined && value !== false).map(([key, value]) => [key, String(value)])).toString();

/** Loads select options from a list endpoint: `{ endpoint, label(row), params }`. */
export function useLookup(api, spec) {
    const [options, setOptions] = useState([]);
    const key = spec ? `${spec.endpoint}?${query(spec.params)}` : null;
    useEffect(() => {
        if (!spec) return undefined;
        let current = true;
        api.request(`${HRMS}/${spec.endpoint}?${query({ per_page: 100, ...spec.params })}`)
            .then((response) => { if (current) setOptions((response.data ?? []).map((row) => ({ value: spec.value ? spec.value(row) : row.id, label: spec.label ? spec.label(row) : row.name }))); })
            .catch(() => { if (current) setOptions([]); });
        return () => { current = false; };
    }, [api, key]);
    return options;
}

function FormField({ api, field, value, error, onChange }) {
    const lookup = useLookup(api, field.lookup);
    if (field.type === 'checkbox') return <Check checked={Boolean(value)} onChange={onChange} label={field.label} />;
    if (field.type === 'select') return <Select label={field.label} required={field.required} value={value} options={[...(field.required ? [] : [{ value: '', label: '— None —' }]), ...(field.options ?? []), ...lookup]} onChange={onChange} />;
    if (['date', 'month', 'datetime'].includes(field.type)) return <DateField label={field.label} required={field.required} mode={field.type} value={value} error={error} onChange={onChange} />;
    const hints = { time: 'HH:MM' };
    return <Field label={field.label} required={field.required} error={error} value={value === undefined || value === null ? '' : String(value)} onChangeText={onChange}
        placeholder={field.placeholder ?? hints[field.type]} multiline={field.type === 'textarea'} keyboardType={field.type === 'number' ? 'decimal-pad' : field.type === 'email' ? 'email-address' : 'default'}
        autoCapitalize={field.type === 'email' ? 'none' : 'sentences'} {...(field.type === 'textarea' ? { textAlignVertical: 'top' } : {})} />;
}

/** Declarative form in a sheet. `fields`: [{ name, label, type, required, options, lookup }]. */
export function FormSheet({ api, visible, title, fields, initial = {}, submitLabel = 'Save', onClose, onSubmit }) {
    const [values, setValues] = useState({});
    const [errors, setErrors] = useState({});
    const [error, setError] = useState('');
    const [busy, setBusy] = useState(false);
    useEffect(() => { if (visible) { setValues({ ...(fields.some((field) => field.name === 'is_active') ? { is_active: true } : {}), ...initial }); setErrors({}); setError(''); setBusy(false); } }, [visible]);

    async function submit() {
        const payload = {};
        for (const field of fields) {
            const value = values[field.name];
            if (value === undefined || value === null || value === '') { if (field.type === 'checkbox') payload[field.name] = false; continue; }
            payload[field.name] = field.type === 'number' ? Number(value) : value;
        }
        setBusy(true);
        try { await onSubmit(payload); } catch (exception) {
            setErrors(Object.fromEntries(Object.entries(exception?.errors ?? {}).map(([name, messages]) => [name, [].concat(messages)[0]])));
            setError(errorMessage(exception));
            setBusy(false);
        }
    }

    return <Sheet visible={visible} title={title} onClose={onClose} actionLabel={busy ? 'Saving…' : submitLabel} onAction={submit}>
        <Notice>{error}</Notice>
        {fields.map((field) => <FormField key={field.name} api={api} field={field} value={values[field.name]} error={errors[field.name]} onChange={(value) => setValues((current) => ({ ...current, [field.name]: value }))} />)}
    </Sheet>;
}

/** Lets the user choose a photo and posts it as multipart `file`. Resolves false when cancelled. */
export async function uploadPhoto(api, path, extra = {}) {
    const result = await ImagePicker.launchImageLibraryAsync({ mediaTypes: ['images'], quality: 0.7 });
    if (result.canceled || !result.assets?.length) return false;
    const asset = result.assets[0];
    const body = new FormData();
    body.append('file', { uri: asset.uri, name: asset.fileName ?? 'upload.jpg', type: asset.mimeType ?? 'image/jpeg' });
    Object.entries(extra).forEach(([key, value]) => body.append(key, String(value)));
    await api.request(`${HRMS}/${path}`, { method: 'POST', body });
    return true;
}

export function KeyValues({ rows }) {
    const s = useStyles((c) => StyleSheet.create({
        row: { flexDirection: 'row', justifyContent: 'space-between', gap: 12, paddingVertical: 8, borderBottomWidth: 1, borderBottomColor: c.border },
        key: { color: c.muted, fontSize: 13, flexShrink: 0, maxWidth: '42%' },
        value: { color: c.text, fontSize: 14, fontWeight: '600', flex: 1, textAlign: 'right' },
    }));
    return <View>{rows.filter(Boolean).map(([key, value], index) => <View key={`${key}-${index}`} style={s.row}><Text style={s.key}>{key}</Text><View style={{ flex: 1, alignItems: 'flex-end' }}>{React.isValidElement(value) ? value : <Text style={s.value}>{dash(value)}</Text>}</View></View>)}</View>;
}

/** Summary tile; with `onView` it matches the Overview page tiles (tinted card, icon top-right, "View all →"). */
export function Stat({ title, value, hint, tone, onView, icon, tint }) {
    const { colors } = useTheme();
    const valueColor = tone === 'danger' ? colors.danger : tone === 'success' ? colors.success : colors.text;
    const style = { width: '48%', flexGrow: 1, minWidth: '45%', borderWidth: 1, borderRadius: 20, padding: 14, borderColor: colors.border, backgroundColor: tint ? colors.tints[tint] : colors.surface };
    const body = <>
        <View style={{ flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center' }}>
            <Text style={{ fontSize: 13, fontWeight: '600', color: colors.textSecondary, flexShrink: 1 }}>{title}</Text>
            {icon ? <Text style={{ fontSize: 18 }}>{icon}</Text> : null}
        </View>
        <Text style={{ fontSize: 30, fontWeight: '800', color: valueColor, marginTop: 14 }}>{dash(value)}</Text>
        {hint ? <Text style={{ color: colors.muted, fontSize: 11, marginTop: 2 }}>{hint}</Text> : null}
        {onView ? <Text style={{ fontSize: 12, fontWeight: '600', color: colors.muted, marginTop: 6 }}>View all →</Text> : null}
    </>;
    return onView
        ? <TouchableOpacity accessibilityRole="button" accessibilityLabel={`View ${title}`} activeOpacity={0.8} onPress={onView} style={style}>{body}</TouchableOpacity>
        : <View style={style}>{body}</View>;
}

export function Section({ title, children, action }) {
    const { colors } = useTheme();
    return <Card style={{ gap: 10 }}><View style={{ flexDirection: 'row', alignItems: 'center' }}><Text style={{ flex: 1, color: colors.text, fontSize: 15, fontWeight: '800' }}>{title}</Text>{action}</View>{children}</Card>;
}

/** Horizontal tab strip. `tabs` is a list of strings or { key, title }. */
export function Tabs({ tabs, value, onChange }) {
    const { colors } = useTheme();
    return <ScrollView horizontal showsHorizontalScrollIndicator={false} contentContainerStyle={{ gap: 8, paddingVertical: 4 }}>
        {tabs.map((tab) => {
            const key = tab.key ?? tab;
            const on = key === value;
            return <TouchableOpacity key={key} accessibilityRole="tab" accessibilityState={{ selected: on }} onPress={() => onChange(key)} style={{ borderRadius: 999, paddingHorizontal: 14, paddingVertical: 8, backgroundColor: on ? colors.primary : colors.surface, borderWidth: 1, borderColor: on ? colors.primary : colors.border }}>
                <Text style={{ color: on ? '#fff' : colors.textSecondary, fontWeight: '700', fontSize: 13 }}>{tab.title ?? tab}</Text>
            </TouchableOpacity>;
        })}
    </ScrollView>;
}

/** Page wrapper with title and pull-to-refresh. */
export function Page({ title, breadcrumb, description, action, children, onRefresh, refreshing }) {
    return <ScrollView contentContainerStyle={{ padding: 16, paddingBottom: 48, gap: 12 }} keyboardShouldPersistTaps="handled" refreshControl={onRefresh ? <RefreshControl refreshing={Boolean(refreshing)} onRefresh={onRefresh} /> : undefined}>
        {title ? <PageHeading breadcrumb={breadcrumb} title={title} description={description} action={action} /> : null}
        {children}
    </ScrollView>;
}

/**
 * Paginated, searchable list of records.
 *
 * item(row) -> { title, subtitle, meta, status }; details(row) -> [[label, value]]; actions(row) -> action list:
 *   { label, tone, path(row), method, body(row), confirm, form: { title, fields, initial(row) }, note: { title, required }, upload: { path(row) } }
 */
export function ResourceList({ api, endpoint, params, statuses, statusParam = 'status', searchable = true, item, details, actions, create, emptyTitle = 'Nothing here yet', emptyDescription, header, refreshKey = 0, detailTitle, detailPath }) {
    const s = useStyles((c) => StyleSheet.create({
        title: { fontSize: 15, fontWeight: '700', color: c.text },
        sub: { fontSize: 13, color: c.textSecondary },
        meta: { fontSize: 12, color: c.muted },
        top: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', gap: 8 },
    }));
    const [rows, setRows] = useState([]);
    const [meta, setMeta] = useState({ last_page: 1, total: 0 });
    const [page, setPage] = useState(1);
    const [perPage, setPerPage] = useState(20);
    const [search, setSearch] = useState('');
    const [status, setStatus] = useState('');
    const [loading, setLoading] = useState(true);
    const [refreshing, setRefreshing] = useState(false);
    const [error, setError] = useState('');
    const [notice, setNotice] = useState('');
    const [open, setOpen] = useState(null);
    const [form, setForm] = useState(null);
    const [tick, setTick] = useState(0);
    const [full, setFull] = useState(null);
    const paramsKey = JSON.stringify(params ?? {});

    const load = useCallback(async () => {
        setLoading(true);
        try {
            const response = await api.request(`${HRMS}/${endpoint}?${query({ ...params, page, per_page: perPage, search: search.trim(), [statusParam]: status })}`);
            const data = response.data;
            setRows(Array.isArray(data) ? data : (data?.data ?? []));
            setMeta(response.meta ?? { last_page: 1, total: (Array.isArray(data) ? data : []).length });
            setError('');
        } catch (exception) {
            setRows([]);
            setError(errorMessage(exception));
        } finally {
            setLoading(false);
            setRefreshing(false);
        }
    }, [api, endpoint, paramsKey, page, perPage, search, status, statusParam, tick, refreshKey]);

    useEffect(() => { const handle = setTimeout(load, search ? 300 : 0); return () => clearTimeout(handle); }, [load]);

    const reload = () => setTick((value) => value + 1);
    const finish = (message) => { setForm(null); setOpen(null); setNotice(message ?? 'Saved.'); setError(''); reload(); };

    async function run(action, row) {
        setNotice('');
        try {
            if (action.upload) {
                if (await uploadPhoto(api, action.upload.path(row))) finish('Uploaded.');
                return;
            }
            if (action.form || action.note) {
                const spec = action.form ?? { title: action.note.title ?? action.label, fields: [{ name: 'note', label: 'Note', type: 'textarea', required: Boolean(action.note.required) }] };
                setOpen(null);
                setForm({ spec, action, row });
                return;
            }
            if (action.confirm && !(await confirmAction({ title: action.label, message: action.confirm, confirmLabel: action.label, destructive: action.tone === 'danger' }))) return;
            await call(api, action.path(row), action.method ?? 'POST', action.body?.(row));
            finish(action.done ?? 'Done.');
        } catch (exception) {
            setError(errorMessage(exception));
        }
    }

    const submitForm = async (payload) => {
        const { action, row } = form;
        if (action ? action.uploadAfter : form.spec.upload) {
            const target = action ? action.path(row) : (typeof form.spec.path === 'function' ? form.spec.path(payload) : form.spec.path);
            if (!(await uploadPhoto(api, target, payload))) throw new Error('Choose a photo or scan to upload.');
            finish(action?.done ?? form.spec.done ?? 'Uploaded.');
            return;
        }
        const data = action?.transform ? action.transform(payload, row) : action?.body ? { ...action.body(row), ...payload } : payload;
        await call(api, action ? action.path(row) : form.spec.path, action?.method ?? form.spec.method ?? 'POST', data);
        finish(action?.done ?? form.spec.done ?? 'Saved.');
    };

    const listed = open ? rows.find((row) => row.id === open) ?? null : null;
    useEffect(() => {
        setFull(null);
        if (!listed || !detailPath) return;
        api.request(`${HRMS}/${detailPath(listed)}`).then((response) => setFull(response.data)).catch(() => {});
    }, [open]);
    const openRow = listed ? { ...listed, ...(full ?? {}) } : null;
    const rowActions = openRow && actions ? actions(openRow).filter(Boolean) : [];

    return <View style={{ gap: 12 }}>
        {header}
        {create ? <Button title={create.label ?? 'Add'} onPress={() => setForm({ spec: create, create: true })} /> : null}
        {searchable ? <SearchBox placeholder="Search…" value={search} onChangeText={(value) => { setPage(1); setSearch(value); }} /> : null}
        {statuses ? <Select placeholder="Status: all" value={status} onChange={(value) => { setPage(1); setStatus(value); }} options={[{ value: '', label: 'Status: all' }, ...statuses.map((value) => ({ value, label: label(value) }))]} /> : null}
        <RowsPerPage perPage={perPage} onPerPage={(size) => { setPage(1); setPerPage(size); }} />
        <Notice>{error}</Notice>
        <Notice tone="success">{notice}</Notice>
        {rows.map((row) => {
            const view = item(row);
            return <TouchableOpacity key={row.id} accessibilityRole="button" disabled={!details && !actions} onPress={() => setOpen(row.id)}>
                <Card style={{ gap: 5 }}>
                    <View style={s.top}><Text style={[s.title, { flex: 1 }]} numberOfLines={2}>{view.title}</Text>{view.status ? <StatusPill status={view.status} /> : view.badge ? <Badge tone={view.badge[1] ?? 'brand'}>{view.badge[0]}</Badge> : null}</View>
                    {view.subtitle ? <Text style={s.sub}>{view.subtitle}</Text> : null}
                    {view.meta ? <Text style={s.meta}>{view.meta}</Text> : null}
                </Card>
            </TouchableOpacity>;
        })}
        {loading && !refreshing ? <ActivityIndicator style={{ margin: 16 }} /> : null}
        {!loading && rows.length === 0 && !error ? <EmptyState title={emptyTitle} description={emptyDescription} /> : null}
        <Pager page={page} lastPage={meta.last_page ?? 1} total={meta.total ?? rows.length} perPage={perPage} count={rows.length} loading={loading} onPage={setPage} onPerPage={(size) => { setPage(1); setPerPage(size); }} />
        <Sheet visible={Boolean(openRow)} title={openRow ? (detailTitle ? detailTitle(openRow) : item(openRow).title) : ''} onClose={() => setOpen(null)}>
            {openRow ? <>
                {details ? <KeyValues rows={details(openRow)} /> : null}
                <View style={{ gap: 10 }}>{rowActions.map((action) => <Button key={action.label} variant={action.tone === 'danger' ? 'danger' : 'secondary'} title={action.label} onPress={() => run(action, openRow)} />)}</View>
            </> : null}
        </Sheet>
        {form ? <FormSheet api={api} visible title={form.spec.title ?? form.spec.label} fields={typeof form.spec.fields === 'function' ? form.spec.fields(form.row) : form.spec.fields} initial={form.spec.initial ? form.spec.initial(form.row) : (form.spec.defaults ?? {})} submitLabel={form.spec.submitLabel ?? (form.create ? 'Create' : 'Submit')} onClose={() => setForm(null)} onSubmit={submitForm} /> : null}
    </View>;
}

export const has = (permissions, code) => permissions.includes(`hrms.${code}`);

/**
 * Standard create / edit / delete list for a configuration resource guarded by `hrms.{resource}.{create|update|delete}`.
 * Edit pre-fills from the row, so every field `name` must also be a key of the list item.
 */
export function Crud({ api, permissions, resource, endpoint = resource, noun = 'record', fields, item, details, params, statuses, extraActions, searchable = true, readOnly = false }) {
    const can = (action) => !readOnly && has(permissions, `${resource}.${action}`);
    return <ResourceList api={api} endpoint={endpoint} params={params} statuses={statuses} searchable={searchable} item={item} details={details}
        create={can('create') ? { label: `Add ${noun}`, title: `Add ${noun}`, fields, path: endpoint, done: `${label(noun)} created.` } : undefined}
        actions={(row) => [
            ...(extraActions ? extraActions(row, can) : []),
            can('update') && { label: 'Edit', method: 'PUT', path: (record) => `${endpoint}/${record.id}`, done: `${label(noun)} updated.`, form: { title: `Edit ${noun}`, fields, initial: (record) => Object.fromEntries(fields.map((field) => [field.name, record[field.name]])) } },
            can('delete') && { label: 'Delete', tone: 'danger', method: 'DELETE', path: (record) => `${endpoint}/${record.id}`, confirm: `Delete this ${noun}?`, done: `${label(noun)} deleted.` },
        ].filter(Boolean)} />;
}

export const ActiveBadge = (row) => [row.is_active === false ? 'Inactive' : 'Active', row.is_active === false ? 'neutral' : 'success'];
export const companyField = { name: 'company_id', label: 'Company', type: 'select', required: true, lookup: { endpoint: 'companies', label: (row) => row.name } };
export const activeField = { name: 'is_active', label: 'Active', type: 'checkbox' };
