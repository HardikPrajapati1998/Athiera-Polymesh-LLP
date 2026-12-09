import React, { useCallback, useEffect, useState } from 'react';
import { Alert, Badge, Button, DataTable, EmptyState, FilterBar, FormActions, FormModal, IconButton, LoadingState, Modal, PageSizeSelect, Pagination, SearchInput, SelectField, Icon } from '../../../components/ui/index.jsx';
import { FieldControl, HRMS_API } from '../ResourceManager.jsx';

export const label = (value) => (value ? String(value).replace(/_/g, ' ').replace(/^\w/, (char) => char.toUpperCase()) : '—');
export const money = (value) => (value === null || value === undefined ? 'Restricted' : new Intl.NumberFormat('en-IN', { style: 'currency', currency: 'INR', maximumFractionDigits: 0 }).format(value));
export const when = (value) => (value ? new Date(value).toLocaleString([], { dateStyle: 'medium', timeStyle: 'short' }) : '—');

const TONES = {
    draft: 'neutral', pending_approval: 'warning', approved: 'success', rejected: 'danger', closed: 'neutral', published: 'success',
    applied: 'neutral', shortlisted: 'brand', interview_scheduled: 'warning', interviewed: 'brand', selected: 'success', offered: 'warning', hired: 'success',
    sent: 'warning', accepted: 'success', declined: 'danger', withdrawn: 'neutral', scheduled: 'warning', completed: 'success', cancelled: 'neutral', no_show: 'danger',
    pending: 'neutral', in_progress: 'warning', done: 'success', waived: 'neutral',
    calculated: 'brand', validated: 'brand', hr_review: 'warning', processed: 'success', locked: 'neutral', active: 'success', submitted: 'warning', paid: 'success',
    pending_self: 'neutral', self_submitted: 'warning', manager_reviewed: 'brand', proposed: 'warning', achieved: 'success', enrolled: 'brand', failed: 'danger', verified: 'success', missing: 'danger', returned: 'success',
};

export const StatusPill = ({ status }) => <Badge tone={TONES[status] ?? 'neutral'}>{label(status)}</Badge>;
export const options = (values) => values.map((value) => ({ value, label: label(value) }));
export const EMPLOYMENT_TYPES = options(['full_time', 'part_time', 'contract', 'intern', 'consultant']);

const toQuery = (params) => Object.entries(params).filter(([, value]) => value !== '' && value != null).map(([key, value]) => `${encodeURIComponent(key)}=${encodeURIComponent(value)}`).join('&');

/** Paginated, searchable list with a status filter; `refreshKey` forces a reload after an action. */
export function ListPanel({ api, endpoint, columns, statuses, searchLabel, toolbar, rowActions, refreshKey = 0, filters, emptyTitle, emptyDescription, extraParams = {}, searchable = true }) {
    const [rows, setRows] = useState([]);
    const [meta, setMeta] = useState({ total: 0, last_page: 1 });
    const [page, setPage] = useState(1);
    const [perPage, setPerPage] = useState(25);
    const [search, setSearch] = useState('');
    const [status, setStatus] = useState('');
    const [loading, setLoading] = useState(true);
    const [error, setError] = useState('');
    const extra = JSON.stringify(extraParams);

    const load = useCallback(async () => {
        setLoading(true);
        try {
            const response = await api.request(`${HRMS_API}/${endpoint}?${toQuery({ page, per_page: perPage, search, status, ...JSON.parse(extra) })}`);
            setRows(response.data ?? []);
            setMeta(response.meta ?? { total: response.data?.length ?? 0, last_page: 1 });
            setError('');
        } catch (exception) {
            setError(exception.message);
        } finally {
            setLoading(false);
        }
    }, [api, endpoint, page, perPage, search, status, extra]);

    useEffect(() => { load(); }, [load, refreshKey]);

    const dirty = Boolean(search || status);
    const colCount = columns.length + 2;

    return <div className="space-y-5">
        <FilterBar dirty={dirty} onReset={() => { setSearch(''); setStatus(''); setPage(1); }} actions={toolbar}>
            {searchable && <SearchInput aria-label={searchLabel} name={`${endpoint}-search`} placeholder={searchLabel} value={search} onChange={(event) => { setPage(1); setSearch(event.target.value); }} />}
            {statuses && <SelectField aria-label="Status" value={status} onChange={(event) => { setPage(1); setStatus(event.target.value); }}><option value="">Status: All</option>{statuses.map((value) => <option key={value} value={value}>{label(value)}</option>)}</SelectField>}
            {filters}
        </FilterBar>
        {error && <Alert>{error}</Alert>}
        <PageSizeSelect perPage={perPage} onChange={(size) => { setPage(1); setPerPage(size); }} />
        <DataTable columns={['#', ...columns.map((column) => column.label), 'Actions']}>
            {loading ? <tr><td colSpan={colCount}><LoadingState /></td></tr> : rows.length ? rows.map((row, index) => <tr key={row.id}>
                <td className="px-5 py-4 text-slate-500">{(page - 1) * perPage + index + 1}</td>
                {columns.map((column) => <td key={column.label} className={`px-5 py-4 ${column.className ?? 'text-slate-600'}`}>{column.render(row)}</td>)}
                <td className="px-5 py-4"><div className="flex flex-wrap items-center gap-1">{(rowActions?.(row) ?? []).map((action) => action.icon
                    ? <IconButton key={action.label} icon={action.icon} tone={action.tone} label={action.label} onClick={action.run} />
                    : <Button key={action.label} size="small" variant={action.tone === 'danger' ? 'danger' : 'secondary'} onClick={action.run}>{action.label}</Button>)}</div></td>
            </tr>) : <tr><td colSpan={colCount}><EmptyState title={emptyTitle} description={dirty ? 'Try changing or resetting the filters.' : emptyDescription} /></td></tr>}
        </DataTable>
        <Pagination page={page} lastPage={meta.last_page ?? 1} loading={loading} onPageChange={setPage} total={meta.total} perPage={perPage} count={rows.length} />
    </div>;
}

const coerce = (field, value) => {
    if (field.type === 'file') return undefined;
    if (value === '' || value === undefined) return field.required ? value : null;
    if (field.type === 'number' || (field.type === 'select' && field.numeric !== false && /^\d+$/.test(String(value)))) return Number(value);
    return value;
};

/** Modal form driven by a field list; `submit(payload, form)` performs the request. */
export function FormDialog({ api, title, fields, initial = {}, saveLabel = 'Save', submit, onClose, onDone }) {
    const [form, setForm] = useState(() => Object.fromEntries(fields.map((field) => [field.name, initial[field.name] ?? ''])));
    const [errors, setErrors] = useState({});
    const [error, setError] = useState('');
    const [saving, setSaving] = useState(false);

    const change = (name, value) => setForm((current) => {
        const next = { ...current, [name]: value };
        fields.filter((field) => field.resets === name).forEach((field) => { next[field.name] = ''; });
        return next;
    });

    async function save(event) {
        event.preventDefault();
        setSaving(true);
        setError('');
        setErrors({});
        try {
            const payload = {};
            fields.forEach((field) => { const value = coerce(field, form[field.name]); if (value !== undefined) payload[field.name] = value; });
            const result = await submit(payload, form);
            onDone(result);
        } catch (exception) {
            setErrors(exception.errors ?? {});
            setError(exception.message);
        } finally {
            setSaving(false);
        }
    }

    return <FormModal label={title} onClose={onClose}><form onSubmit={save} className="grid gap-4 sm:grid-cols-2">
        <h2 className="text-lg font-semibold sm:col-span-2">{title}</h2>
        {error && <Alert className="sm:col-span-2">{error}</Alert>}
        {fields.map((field) => <FieldControl key={field.name} api={api} field={field} form={form} errors={errors} onChange={change} />)}
        <FormActions saving={saving} saveLabel={saveLabel} onCancel={onClose} />
    </form></FormModal>;
}

/** Small confirm-with-note dialog used for approvals, rejections and similar decisions. */
export function NoteDialog({ title, description, noteRequired, confirmLabel, danger, onConfirm, onClose }) {
    const [note, setNote] = useState('');
    const [error, setError] = useState('');
    const [busy, setBusy] = useState(false);

    async function confirm() {
        if (noteRequired && !note.trim()) { setError('A reason is required.'); return; }
        setBusy(true);
        try { await onConfirm(note.trim() || null); } catch (exception) { setError(exception.errors ? Object.values(exception.errors).flat()[0] : exception.message); setBusy(false); }
    }

    return <Modal title={title} description={description} onClose={onClose} footer={<><Button variant="secondary" onClick={onClose}>Cancel</Button><Button variant={danger ? 'danger' : 'primary'} disabled={busy} onClick={confirm}>{busy ? 'Working…' : confirmLabel}</Button></>}>
        {error && <Alert className="mb-3">{error}</Alert>}
        <label className="block text-sm font-medium text-slate-700">{noteRequired ? 'Reason' : 'Note (optional)'}{noteRequired && <span className="text-rose-600"> *</span>}
            <textarea className="field min-h-20" maxLength={255} value={note} onChange={(event) => setNote(event.target.value)} /></label>
    </Modal>;
}

/** Hook that owns whichever dialog is open and a reload counter for the lists. */
export function useDialogs() {
    const [dialog, setDialog] = useState(null);
    const [refreshKey, setRefreshKey] = useState(0);
    const [notice, setNotice] = useState('');
    const [error, setError] = useState('');
    const close = () => setDialog(null);
    const done = (message) => { setNotice(message); setError(''); setDialog(null); setRefreshKey((key) => key + 1); };

    return {
        refreshKey, notice, error, setError, setNotice, done, close,
        showForm: (spec) => setDialog({ kind: 'form', ...spec }),
        showNote: (spec) => setDialog({ kind: 'note', ...spec }),
        showConfirm: (spec) => setDialog({ kind: 'confirm', ...spec }),
        render: (api) => dialog && (dialog.kind === 'form'
            ? <FormDialog api={api} {...dialog} onClose={close} onDone={() => done(dialog.message)} />
            : dialog.kind === 'note'
                ? <NoteDialog {...dialog} onClose={close} onConfirm={async (note) => { await dialog.run(note); done(dialog.message); }} />
                : <Modal title={dialog.title} description={dialog.description} onClose={close} footer={<><Button variant="secondary" onClick={close}>Cancel</Button><Button variant={dialog.danger ? 'danger' : 'primary'} onClick={async () => { try { await dialog.run(); done(dialog.message); } catch (exception) { setError(exception.message); close(); } }}>{dialog.confirmLabel ?? 'Confirm'}</Button></>} />),
    };
}

export const post = (api, path, body) => api.request(`${HRMS_API}/${path}`, { method: 'POST', body: body ? JSON.stringify(body) : undefined });
export const send = (api, path, method, body) => api.request(`${HRMS_API}/${path}`, { method, body: JSON.stringify(body) });
export { Icon };
