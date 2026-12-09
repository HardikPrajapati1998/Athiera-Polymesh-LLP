import React, { useCallback, useEffect, useState } from 'react';
import { Alert, Button, ConfirmDialog, DataTable, EmptyState, FilterBar, FormActions, FormModal, Icon, IconButton, LoadingState, Pagination, SearchInput, SelectField, StatusBadge, TextField, PageSizeSelect } from '../../components/ui/index.jsx';

export const HRMS_API = '/api/v1/hrms';

const toQuery = (params) => Object.entries(params)
    .filter(([, value]) => value !== '' && value !== null && value !== undefined)
    .map(([key, value]) => `${encodeURIComponent(key)}=${encodeURIComponent(value)}`)
    .join('&');

/** Loads `{ value, label }` options for a select from an HRMS list endpoint. */
export function useLookup(api, lookup, form = {}) {
    const [options, setOptions] = useState([]);
    const params = lookup ? { per_page: 100, is_active: 1, ...(lookup.params?.(form) ?? {}) } : null;
    const key = lookup ? `${lookup.endpoint}?${toQuery(params)}` : '';

    useEffect(() => {
        if (!lookup) return undefined;
        let current = true;
        api.request(`${HRMS_API}/${key}`).then((response) => {
            if (current) setOptions((response.data ?? []).map((row) => ({ value: row.id, label: lookup.label(row), row })));
        }).catch(() => { if (current) setOptions([]); });
        return () => { current = false; };
    }, [api, key]);

    return options;
}

export function FieldControl({ api, field, form, errors, onChange }) {
    const options = useLookup(api, field.lookup, form);
    const error = errors[field.name]?.[0];
    const common = { label: field.label, name: field.name, required: field.required, error, className: field.wide ? 'sm:col-span-2' : '' };

    if (field.type === 'select') {
        const choices = field.lookup ? options : field.choices;
        return <label className={`block text-sm font-medium text-slate-700 ${common.className}`}>{field.label}{field.required && <span className="text-rose-600"> *</span>}
            <select className={`field ${error ? 'border-rose-500' : ''}`} name={field.name} required={field.required} value={form[field.name] ?? ''} onChange={(event) => onChange(field.name, event.target.value)}>
                <option value="">{field.placeholder ?? 'Select'}</option>
                {choices.map((choice) => <option key={choice.value} value={choice.value}>{choice.label}</option>)}
            </select>{error && <span className="mt-1 block text-xs text-rose-600">{error}</span>}</label>;
    }
    if (field.type === 'textarea') {
        return <label className={`block text-sm font-medium text-slate-700 ${common.className}`}>{field.label}
            <textarea className="field min-h-24" name={field.name} maxLength={field.maxLength} value={form[field.name] ?? ''} onChange={(event) => onChange(field.name, event.target.value)} />{error && <span className="mt-1 block text-xs text-rose-600">{error}</span>}</label>;
    }
    if (field.type === 'weekdays') {
        const selected = Array.isArray(form[field.name]) ? form[field.name] : [];
        const toggle = (day) => onChange(field.name, selected.includes(day) ? selected.filter((item) => item !== day) : [...selected, day].sort());
        return <fieldset className="sm:col-span-2"><legend className="text-sm font-medium text-slate-700">{field.label}</legend>
            <div className="mt-2 flex flex-wrap gap-2">{['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'].map((day, index) => <label key={day} className={`cursor-pointer rounded-lg border px-3 py-1.5 text-sm font-medium ${selected.includes(index) ? 'border-[var(--erp-primary)] bg-indigo-50 text-[var(--erp-primary)]' : 'border-slate-200 text-slate-600'}`}><input type="checkbox" className="sr-only" checked={selected.includes(index)} onChange={() => toggle(index)} />{day}</label>)}</div></fieldset>;
    }
    if (field.type === 'checkbox') {
        return <label className="flex items-center gap-2 text-sm font-medium text-slate-700 sm:col-span-2"><input type="checkbox" className="size-4 rounded border-slate-300" checked={Boolean(form[field.name])} onChange={(event) => onChange(field.name, event.target.checked)} />{field.label}</label>;
    }
    if (field.type === 'file') {
        return <label className={`block text-sm font-medium text-slate-700 ${common.className}`}>{field.label}
            <input className="field" type="file" name={field.name} accept={field.accept} onChange={(event) => onChange(field.name, event.target.files?.[0] ?? null)} />{error && <span className="mt-1 block text-xs text-rose-600">{error}</span>}</label>;
    }

    return <TextField {...common} type={field.type ?? 'text'} maxLength={field.maxLength} min={field.min} step={field.step ?? (field.type === 'number' ? 'any' : undefined)} value={form[field.name] ?? ''} onChange={(event) => onChange(field.name, field.upper ? event.target.value.toUpperCase() : event.target.value)} />;
}

const initialFormFor = (config, row) => Object.fromEntries(config.fields.map((field) => [
    field.name,
    row ? (field.fromApi ? field.fromApi(row[field.name]) : row[field.name] ?? (field.type === 'checkbox' ? false : '')) : (config.defaults?.[field.name] ?? (field.type === 'checkbox' ? true : '')),
]));

/**
 * Config-driven list + form + delete manager for HRMS master data.
 * `config`: { title, singular, description, endpoint, permission, columns, fields, filters?, searchLabel, logo? }
 */
export default function ResourceManager({ api, permissions, config }) {
    const [rows, setRows] = useState([]);
    const [meta, setMeta] = useState({ total: 0, last_page: 1 });
    const [page, setPage] = useState(1);
    const [perPage, setPerPage] = useState(25);
    const [search, setSearch] = useState('');
    const [filters, setFilters] = useState({});
    const [form, setForm] = useState({});
    const [editing, setEditing] = useState(null);
    const [showForm, setShowForm] = useState(false);
    const [loading, setLoading] = useState(true);
    const [saving, setSaving] = useState(false);
    const [error, setError] = useState('');
    const [notice, setNotice] = useState('');
    const [fieldErrors, setFieldErrors] = useState({});
    const [toDelete, setToDelete] = useState(null);
    const can = (action) => permissions.includes(`hrms.${config.permission}.${action}`);

    const load = useCallback(async () => {
        setLoading(true);
        try {
            const response = await api.request(`${HRMS_API}/${config.endpoint}?${toQuery({ page, per_page: perPage, search, ...filters })}`);
            setRows(response.data ?? []);
            setMeta(response.meta ?? { total: response.data?.length ?? 0, last_page: 1 });
            setError('');
        } catch (exception) {
            setError(exception.message);
        } finally {
            setLoading(false);
        }
    }, [api, config.endpoint, page, perPage, search, filters]);

    useEffect(() => { load(); }, [load]);

    function begin(row = null) {
        setEditing(row);
        setForm(initialFormFor(config, row));
        setFieldErrors({});
        setError('');
        setShowForm(true);
    }

    function change(name, value) {
        setForm((current) => {
            const next = { ...current, [name]: value };
            config.fields.filter((field) => field.resets === name).forEach((field) => { next[field.name] = ''; });
            return next;
        });
    }

    async function save(event) {
        event.preventDefault();
        setSaving(true);
        setError('');
        setFieldErrors({});
        try {
            const payload = {};
            config.fields.filter((field) => field.type !== 'file').forEach((field) => {
                const value = form[field.name];
                if (field.toApi) { payload[field.name] = field.toApi(value); return; }
                payload[field.name] = field.type === 'checkbox' ? Boolean(value) : value === '' || value === undefined ? (field.required ? value : null) : (field.type === 'number' || field.type === 'select' && field.numeric !== false && /^\d+$/.test(String(value)) ? Number(value) : value);
            });
            const response = await api.request(editing ? `${HRMS_API}/${config.endpoint}/${editing.id}` : `${HRMS_API}/${config.endpoint}`, { method: editing ? 'PUT' : 'POST', body: JSON.stringify(payload) });
            const logoField = config.fields.find((field) => field.type === 'file');
            if (logoField && form[logoField.name]) {
                const body = new FormData();
                body.append(logoField.name, form[logoField.name]);
                await api.request(`${HRMS_API}/${config.endpoint}/${response.data.id}/${logoField.endpoint}`, { method: 'POST', body });
            }
            setNotice(`${config.singular} ${editing ? 'updated' : 'created'}.`);
            setShowForm(false);
            setEditing(null);
            await load();
        } catch (exception) {
            setFieldErrors(exception.errors ?? {});
            setError(exception.message);
        } finally {
            setSaving(false);
        }
    }

    async function remove(row) {
        setError('');
        try {
            await api.request(`${HRMS_API}/${config.endpoint}/${row.id}`, { method: 'DELETE' });
            setNotice(`${config.singular} deleted.`);
            if (rows.length === 1 && page > 1) setPage(page - 1); else await load();
        } catch (exception) {
            setError(exception.errors ? Object.values(exception.errors).flat()[0] : exception.message);
        }
    }

    const filterDirty = Boolean(search) || Object.values(filters).some((value) => value !== '' && value !== undefined);
    const columnCount = config.columns.length + 3;

    return <section className="space-y-5">
        <FilterBar dirty={filterDirty} onReset={() => { setSearch(''); setFilters({}); setPage(1); }} actions={can('create') && <Button onClick={() => begin()}><Icon name="plus" size={16} />Add {config.singular}</Button>}>
            <SearchInput aria-label={`Search ${config.title}`} name={`${config.endpoint}-search`} placeholder={config.searchLabel ?? `Search ${config.title.toLowerCase()}…`} value={search} onChange={(event) => { setPage(1); setSearch(event.target.value); }} />
            {(config.filters ?? []).map((filter) => <FilterSelect key={filter.name} api={api} filter={filter} value={filters[filter.name] ?? ''} onChange={(value) => { setPage(1); setFilters((current) => ({ ...current, [filter.name]: value })); }} />)}
            <SelectField aria-label="Status" value={filters.is_active ?? ''} onChange={(event) => { setPage(1); setFilters((current) => ({ ...current, is_active: event.target.value })); }}><option value="">Status: All</option><option value="1">Active</option><option value="0">Inactive</option></SelectField>
        </FilterBar>
        {notice && <Alert tone="success">{notice}</Alert>}{error && !showForm && <Alert>{error}</Alert>}
        {showForm && <FormModal label={`${config.singular} form`} onClose={() => setShowForm(false)}><form onSubmit={save} className="grid gap-4 sm:grid-cols-2">
            <h2 className="text-lg font-semibold sm:col-span-2">{editing ? `Edit ${config.singular}` : `Add ${config.singular}`}</h2>
            {error && <Alert className="sm:col-span-2">{error}</Alert>}
            {config.fields.map((field) => <FieldControl key={field.name} api={api} field={field} form={form} errors={fieldErrors} onChange={change} />)}
            <FormActions saving={saving} saveLabel={`Save ${config.singular.toLowerCase()}`} onCancel={() => setShowForm(false)} />
        </form></FormModal>}
        <PageSizeSelect perPage={perPage} onChange={(size) => { setPage(1); setPerPage(size); }} />
        <DataTable columns={['#', ...config.columns.map((column) => column.label), 'Status', 'Actions']}>
            {loading ? <tr><td colSpan={columnCount}><LoadingState label={`Loading ${config.title.toLowerCase()}…`} /></td></tr> : rows.length ? rows.map((row, index) => <tr key={row.id}>
                <td className="px-5 py-4 text-slate-500">{(page - 1) * perPage + index + 1}</td>
                {config.columns.map((column) => <td key={column.label} className={`px-5 py-4 ${column.className ?? 'text-slate-600'}`}>{column.render(row)}</td>)}
                <td className="px-5 py-4"><StatusBadge active={row.is_active} /></td>
                <td className="px-5 py-4"><div className="flex items-center gap-1">{can('update') && <IconButton icon="edit" label={`Edit ${row.name}`} onClick={() => begin(row)} />}{can('delete') && <IconButton icon="trash" tone="danger" label={`Delete ${row.name}`} onClick={() => setToDelete(row)} />}</div></td>
            </tr>) : <tr><td colSpan={columnCount}><EmptyState title={`No ${config.title.toLowerCase()} found`} description={filterDirty ? 'Try changing or resetting the filters.' : config.emptyDescription} /></td></tr>}
        </DataTable>
        <Pagination page={page} lastPage={meta.last_page ?? 1} loading={loading} onPageChange={setPage} total={meta.total} perPage={perPage} count={rows.length} />
        {toDelete && <ConfirmDialog danger title={`Delete ${config.singular.toLowerCase()}`} description={`Delete ${toDelete.name}? It will be removed from lists but kept in the audit history.`} confirmLabel="Delete" onCancel={() => setToDelete(null)} onConfirm={() => { const row = toDelete; setToDelete(null); remove(row); }} />}
    </section>;
}

function FilterSelect({ api, filter, value, onChange }) {
    const options = useLookup(api, filter.lookup);
    return <SelectField aria-label={filter.label} value={value} onChange={(event) => onChange(event.target.value)}><option value="">{filter.label}: All</option>{options.map((option) => <option key={option.value} value={option.value}>{option.label}</option>)}</SelectField>;
}
