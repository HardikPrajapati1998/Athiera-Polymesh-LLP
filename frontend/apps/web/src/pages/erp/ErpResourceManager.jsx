import React, { useCallback, useEffect, useState } from 'react';
import { Alert, Badge, Button, ConfirmDialog, DataTable, EmptyState, FilterBar, FormActions, FormModal, Icon, IconButton, LoadingState, Modal, PageSizeSelect, Pagination, SearchInput, SelectField } from '../../components/ui/index.jsx';
import { ERP_API, ErpField, StatusPill, clearLookupCache, firstError, formatMoney, formatNumber, humanize, initialForm, toPayload, toQuery, useLookup } from './erpCommon.jsx';

function CellValue({ field, row, name }) {
    const value = row[name];
    if (name === 'status') return <StatusPill status={value} />;
    if (['qc_status', 'decision', 'approval_status', 'match_status'].includes(name) && value) return <StatusPill status={value} />;
    if (field?.type === 'lookup') return row[`${name}_label`] ?? (value ?? '—');
    if (field?.type === 'checkbox' || typeof value === 'boolean') return value ? <Badge tone="warning">Yes</Badge> : <span className="text-slate-400">No</span>;
    if (value === null || value === undefined || value === '') return <span className="text-slate-400">—</span>;
    if (/(amount|value|total|credit_limit|rate_per|taxable|cgst|sgst|igst)/.test(name) && !Number.isNaN(Number(value))) return formatMoney(value);
    if (field?.type === 'number' || field?.type === 'integer') return formatNumber(value, 3);
    if (field?.type === 'select') return humanize(value);
    return String(value);
}

function LinesEditor({ api, fields, lines, errors, onChange }) {
    const editable = fields.filter((field) => !field.readonly && !field.hidden);
    const blank = () => Object.fromEntries(editable.map((field) => [field.name, field.default ?? '']));
    const update = (index, name, value) => onChange(lines.map((line, position) => (position === index ? { ...line, [name]: value } : line)));

    return <div className="sm:col-span-2">
        <div className="mb-2 flex items-center justify-between"><h3 className="text-sm font-semibold text-slate-800">Lines</h3><Button type="button" size="small" variant="secondary" onClick={() => onChange([...lines, blank()])}><Icon name="plus" size={14} />Add line</Button></div>
        {errors.lines && <p className="mb-2 text-xs text-rose-600">{errors.lines[0]}</p>}
        <div className="space-y-2">{lines.map((line, index) => <div key={index} className="grid items-start gap-2 rounded-xl border border-slate-200 p-3 sm:grid-cols-3 lg:grid-cols-4">
            {editable.map((field) => <ErpField key={field.name} api={api} field={{ ...field, wide: false }} compact value={line[field.name]} error={errors[`lines.${index}.${field.name}`]?.[0]} onChange={(name, value) => update(index, name, value)} />)}
            <div className="flex justify-end"><IconButton icon="trash" tone="danger" label={`Remove line ${index + 1}`} onClick={() => onChange(lines.filter((_, position) => position !== index))} /></div>
        </div>)}{!lines.length && <p className="rounded-xl border border-dashed border-slate-200 p-4 text-center text-sm text-slate-500">No lines yet.</p>}</div>
    </div>;
}

const NEGATIVE = /^(cancel|lost|expired|reject|closed short|unload)/i;

/** Compact outlined action button; tone follows the meaning of the action. */
function ActionButton({ tone, children, ...props }) {
    const tones = {
        primary: 'border-blue-200 bg-blue-50 text-blue-700 hover:bg-blue-100',
        neutral: 'border-slate-200 bg-white text-slate-700 hover:bg-slate-50',
        danger: 'border-rose-200 bg-rose-50 text-rose-700 hover:bg-rose-100',
    };
    return <button type="button" className={`inline-flex h-8 items-center whitespace-nowrap rounded-lg border px-2.5 text-xs font-semibold transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 ${tones[tone]}`} {...props}>{children}</button>;
}

function PromptModal({ action, row, onClose, onSubmit }) {
    const fields = action.prompt ?? [];
    const [form, setForm] = useState(() => Object.fromEntries(fields.map((field) => [field.name, field.default ?? ''])));
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState('');
    const submit = async (event) => {
        event.preventDefault();
        setBusy(true);
        setError('');
        try { await onSubmit(form); } catch (exception) { setError(firstError(exception)); setBusy(false); }
    };

    return <FormModal label={action.label} onClose={onClose}><form onSubmit={submit} className="grid gap-4 sm:grid-cols-2">
        <h2 className="text-lg font-semibold sm:col-span-2">{action.label}{row.name || row.dispatch_no || row.inspection_no || row.invoice_no ? ` — ${row.name ?? row.dispatch_no ?? row.inspection_no ?? row.invoice_no}` : ''}</h2>
        {action.description && <p className="text-sm text-slate-500 sm:col-span-2">{action.description}</p>}
        {error && <Alert className="sm:col-span-2">{error}</Alert>}
        {fields.map((field) => <ErpField key={field.name} api={null} field={{ ...field, wide: field.type === 'textarea' }} value={form[field.name]} onChange={(name, value) => setForm((current) => ({ ...current, [name]: value }))} />)}
        <FormActions saving={busy} saveLabel={action.submitLabel ?? action.label} onCancel={onClose} />
    </form></FormModal>;
}

function DetailModal({ api, resource, id, meta, onClose }) {
    const [data, setData] = useState(null);
    useEffect(() => { api.request(`${ERP_API}/resources/${resource}/${id}`).then((response) => setData(response.data)).catch(() => setData({})); }, [api, resource, id]);
    const fieldMap = Object.fromEntries(meta.fields.map((field) => [field.name, field]));

    return <Modal title={`${meta.singular} details`} onClose={onClose} footer={<Button variant="secondary" onClick={onClose}>Close</Button>}>
        {!data ? <LoadingState /> : <div className="space-y-4 text-sm">
            <dl className="grid gap-x-6 gap-y-2 sm:grid-cols-2">{meta.fields.filter((field) => !field.hidden).map((field) => <div key={field.name}><dt className="text-xs uppercase tracking-wide text-slate-400">{field.label}</dt><dd className="font-medium text-slate-800"><CellValue field={field} row={data} name={field.name} /></dd></div>)}
                {data.status && <div><dt className="text-xs uppercase tracking-wide text-slate-400">Status</dt><dd><StatusPill status={data.status} /></dd></div>}</dl>
            {data.lines?.length > 0 && <div className="overflow-x-auto rounded-xl border border-slate-200"><table className="w-full text-left text-xs"><thead className="bg-slate-50 text-slate-500"><tr>{meta.lines.fields.filter((field) => !field.hidden).map((field) => <th key={field.name} className="px-3 py-2 font-semibold">{field.label}</th>)}</tr></thead>
                <tbody>{data.lines.map((line) => <tr key={line.id} className="border-t border-slate-100">{meta.lines.fields.filter((field) => !field.hidden).map((field) => <td key={field.name} className="px-3 py-2"><CellValue field={field} row={line} name={field.name} /></td>)}</tr>)}</tbody></table></div>}
        </div>}
        {fieldMap && null}
    </Modal>;
}

function FilterControl({ api, field, value, onChange }) {
    const options = useLookup(api, field.type === 'lookup' ? field.lookup : null);
    const choices = field.type === 'lookup' ? options.map((option) => ({ value: option.id, label: option.label })) : (field.choices ?? field.statuses ?? []).map((choice) => ({ value: choice, label: humanize(choice) }));
    return <SelectField aria-label={field.label} value={value} onChange={(event) => onChange(event.target.value)}><option value="">{field.label}: All</option>{choices.map((choice) => <option key={choice.value} value={choice.value}>{choice.label}</option>)}</SelectField>;
}

/**
 * Metadata-driven list + form + workflow manager for any ERP catalog resource.
 * `rowActions`: [{ label, permission, when(row), path(row), prompt?, confirm?, success? }] — extra POST workflow actions per row.
 */
export default function ErpResourceManager({ api, permissions, resource, rowActions = [], toolbar = null, reloadKey = 0 }) {
    const [meta, setMeta] = useState(null);
    const [rows, setRows] = useState([]);
    const [pageMeta, setPageMeta] = useState({ total: 0, last_page: 1 });
    const [page, setPage] = useState(1);
    const [perPage, setPerPage] = useState(25);
    const [search, setSearch] = useState('');
    const [filters, setFilters] = useState({});
    const [loading, setLoading] = useState(true);
    const [form, setForm] = useState({});
    const [lines, setLines] = useState([]);
    const [editing, setEditing] = useState(null);
    const [showForm, setShowForm] = useState(false);
    const [saving, setSaving] = useState(false);
    const [error, setError] = useState('');
    const [notice, setNotice] = useState('');
    const [fieldErrors, setFieldErrors] = useState({});
    const [detailId, setDetailId] = useState(null);
    const [prompt, setPrompt] = useState(null);
    const [confirm, setConfirm] = useState(null);
    const can = (action) => permissions.includes(`erp.${resource}.${action}`);

    useEffect(() => {
        setMeta(null);
        setRows([]);
        setPage(1);
        setFilters({});
        setSearch('');
        api.request(`${ERP_API}/meta/${resource}`).then((response) => setMeta(response.data)).catch((exception) => setError(firstError(exception)));
    }, [api, resource]);

    const load = useCallback(async () => {
        if (!meta) return;
        setLoading(true);
        try {
            const response = await api.request(`${ERP_API}/resources/${resource}?${toQuery({ page, per_page: perPage, search, ...filters })}`);
            setRows(response.data ?? []);
            setPageMeta(response.meta ?? { total: 0, last_page: 1 });
            setError('');
        } catch (exception) {
            setError(firstError(exception));
        } finally {
            setLoading(false);
        }
    }, [api, meta, resource, page, perPage, search, filters, reloadKey]);

    useEffect(() => { load(); }, [load]);

    if (!meta) return error ? <Alert>{error}</Alert> : <LoadingState label="Loading…" />;

    const fieldMap = Object.fromEntries(meta.fields.map((field) => [field.name, field]));
    const canWrite = meta.writes && !meta.no_update;
    const isEditable = (row) => canWrite && can('update') && (meta.mode === 'master' || meta.editable.includes(row.status));
    const filterFields = [...meta.filters.map((name) => (name === 'status' ? { name, label: 'Status', choices: meta.statuses } : fieldMap[name])).filter(Boolean)].filter((field) => field.type !== 'text' && field.type !== 'integer' && field.type !== 'date' && field.type !== 'number');

    function begin(row = null) {
        setEditing(row);
        setForm(initialForm(meta.fields, row));
        setLines(row?.lines?.map((line) => initialForm(meta.lines.fields, line)) ?? (meta.lines ? [initialForm(meta.lines.fields)] : []));
        setFieldErrors({});
        setError('');
        setShowForm(true);
    }

    async function beginEdit(row) {
        if (!meta.lines) { begin(row); return; }
        try { begin((await api.request(`${ERP_API}/resources/${resource}/${row.id}`)).data); } catch (exception) { setError(firstError(exception)); }
    }

    async function save(event) {
        event.preventDefault();
        setSaving(true);
        setError('');
        setFieldErrors({});
        try {
            const payload = toPayload(meta.fields, form);
            if (meta.lines) payload.lines = lines.map((line) => toPayload(meta.lines.fields, line));
            await api.request(editing ? `${ERP_API}/resources/${resource}/${editing.id}` : `${ERP_API}/resources/${resource}`, { method: editing ? 'PUT' : 'POST', body: JSON.stringify(payload) });
            clearLookupCache();
            setNotice(`${meta.singular} ${editing ? 'updated' : 'created'}.`);
            setShowForm(false);
            await load();
        } catch (exception) {
            setFieldErrors(exception.errors ?? {});
            setError(exception.message);
        } finally {
            setSaving(false);
        }
    }

    async function run(request, success) {
        setError('');
        try {
            await request();
            clearLookupCache();
            setNotice(success);
            await load();
        } catch (exception) {
            setError(firstError(exception));
            throw exception;
        }
    }

    const post = (path, body = {}) => api.request(`${ERP_API}/${path}`, { method: 'POST', body: JSON.stringify(body) });
    const transition = (row, to) => run(() => post(`resources/${resource}/${row.id}/transition`, { to }), `${meta.singular} moved to ${humanize(to)}.`).catch(() => {});
    const cancel = (row) => run(() => post(`resources/${resource}/${row.id}/cancel`), `${meta.singular} cancelled.`).catch(() => {});
    const remove = (row) => run(() => api.request(`${ERP_API}/resources/${resource}/${row.id}`, { method: 'DELETE' }), `${meta.singular} deleted.`).catch(() => {});

    function perform(action, row) {
        if (action.prompt) { setPrompt({ action, row }); return; }
        const execute = () => run(() => post(action.path(row)), action.success ?? `${action.label} done.`).catch(() => {});
        if (action.confirm) setConfirm({ title: action.label, description: action.confirm, run: execute }); else execute();
    }

    const dirty = Boolean(search) || Object.values(filters).some((value) => value !== '' && value !== undefined);
    const columns = meta.columns.filter((name) => name !== 'status' || meta.statuses.length);
    const colSpan = columns.length + 2;

    return <section className="space-y-5">
        <FilterBar dirty={dirty} onReset={() => { setSearch(''); setFilters({}); setPage(1); }} actions={<>{toolbar}{canWrite && can('create') && <Button onClick={() => begin()}><Icon name="plus" size={16} />New {meta.singular.toLowerCase()}</Button>}</>}>
            {meta.search && <SearchInput aria-label={`Search ${meta.title}`} placeholder={`Search ${meta.title.toLowerCase()}…`} value={search} onChange={(event) => { setPage(1); setSearch(event.target.value); }} />}
            {filterFields.map((field) => <FilterControl key={field.name} api={api} field={field} value={filters[field.name] ?? ''} onChange={(value) => { setPage(1); setFilters((current) => ({ ...current, [field.name]: value })); }} />)}
            {meta.mode === 'master' && <SelectField aria-label="Active" value={filters.is_active ?? ''} onChange={(event) => { setPage(1); setFilters((current) => ({ ...current, is_active: event.target.value })); }}><option value="">Active: All</option><option value="1">Active</option><option value="0">Inactive</option></SelectField>}
        </FilterBar>
        {notice && <Alert tone="success">{notice}</Alert>}{error && !showForm && !prompt && <Alert>{error}</Alert>}

        {showForm && <FormModal label={`${meta.singular} form`} onClose={() => setShowForm(false)}><form onSubmit={save} className="grid gap-4 sm:grid-cols-2">
            <h2 className="text-lg font-semibold sm:col-span-2">{editing ? `Edit ${meta.singular.toLowerCase()}` : `New ${meta.singular.toLowerCase()}`}</h2>
            {error && <Alert className="sm:col-span-2">{error}</Alert>}
            {meta.fields.filter((field) => !field.readonly && !field.hidden).map((field) => <ErpField key={field.name} api={api} field={field} value={form[field.name]} error={fieldErrors[field.name]?.[0]} onChange={(name, value) => setForm((current) => ({ ...current, [name]: value }))} />)}
            {meta.lines && <LinesEditor api={api} fields={meta.lines.fields} lines={lines} errors={fieldErrors} onChange={setLines} />}
            <FormActions saving={saving} saveLabel={`Save ${meta.singular.toLowerCase()}`} onCancel={() => setShowForm(false)} />
        </form></FormModal>}

        {prompt && <PromptModal action={prompt.action} row={prompt.row} onClose={() => setPrompt(null)} onSubmit={async (values) => { await run(() => post(prompt.action.path(prompt.row), values), prompt.action.success ?? `${prompt.action.label} done.`); setPrompt(null); }} />}
        {confirm && <ConfirmDialog title={confirm.title} description={confirm.description} confirmLabel="Confirm" onCancel={() => setConfirm(null)} onConfirm={() => { const execute = confirm.run; setConfirm(null); execute(); }} />}
        {detailId && <DetailModal api={api} resource={resource} id={detailId} meta={meta} onClose={() => setDetailId(null)} />}

        <PageSizeSelect perPage={perPage} onChange={(size) => { setPage(1); setPerPage(size); }} />
        <DataTable columns={['#', ...columns.map((name) => (name === 'status' ? 'Status' : fieldMap[name]?.label ?? humanize(name))), 'Actions']}>
            {loading ? <tr><td colSpan={colSpan}><LoadingState label={`Loading ${meta.title.toLowerCase()}…`} /></td></tr> : rows.length ? rows.map((row, index) => <tr key={row.id}>
                <td className="px-5 py-4 text-slate-500">{(page - 1) * perPage + index + 1}</td>
                {columns.map((name) => <td key={name} className="px-5 py-4 text-slate-600"><CellValue field={fieldMap[name]} row={row} name={name} /></td>)}
                <td className="px-5 py-4"><div className="flex min-w-44 flex-wrap items-center gap-1.5">
                    <IconButton icon="eye" label="View details" onClick={() => setDetailId(row.id)} />
                    {isEditable(row) && <IconButton icon="edit" label="Edit" onClick={() => beginEdit(row)} />}
                    {rowActions.filter((action) => can(action.permission) && (!action.when || action.when(row))).map((action) => <ActionButton key={action.label} tone={NEGATIVE.test(action.label) ? 'danger' : 'primary'} onClick={() => perform(action, row)}>{action.label}</ActionButton>)}
                    {Object.entries(meta.transitions[row.status] ?? {}).filter(([, permission]) => can(permission)).map(([to]) => <ActionButton key={to} tone={NEGATIVE.test(humanize(to)) ? 'danger' : 'neutral'} onClick={() => transition(row, to)}>{humanize(to)}</ActionButton>)}
                    {(meta.mode === 'document' || meta.actions.includes('cancel')) && can('cancel') && !['cancelled', 'rejected'].includes(row.status) && <ActionButton tone="danger" onClick={() => setConfirm({ title: 'Cancel', description: `Cancel this ${meta.singular.toLowerCase()}? Posted stock is reversed and the record is kept for audit.`, run: () => cancel(row) })}>Cancel</ActionButton>}
                    {meta.mode === 'master' && can('delete') && <IconButton icon="trash" tone="danger" label="Delete" onClick={() => setConfirm({ title: 'Delete', description: `Delete this ${meta.singular.toLowerCase()}? It is hidden from lists but kept in the audit history.`, run: () => remove(row) })} />}
                </div></td>
            </tr>) : <tr><td colSpan={colSpan}><EmptyState title={`No ${meta.title.toLowerCase()} found`} description={dirty ? 'Try changing or resetting the filters.' : 'Nothing has been recorded yet.'} /></td></tr>}
        </DataTable>
        <Pagination page={page} lastPage={pageMeta.last_page ?? 1} loading={loading} onPageChange={setPage} total={pageMeta.total} perPage={perPage} count={rows.length} />
    </section>;
}
