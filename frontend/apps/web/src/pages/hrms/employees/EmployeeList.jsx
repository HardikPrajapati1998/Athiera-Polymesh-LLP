import React, { useCallback, useEffect, useState } from 'react';
import { Alert, Button, ConfirmDialog, DataTable, EmptyState, FilterBar, Icon, IconButton, LoadingState, Pagination, SearchInput, SelectField, PageSizeSelect } from '../../../components/ui/index.jsx';
import { HRMS_API, useLookup } from '../ResourceManager.jsx';
import { Avatar, EMPLOYMENT_TYPES, EmployeeStatusBadge, STATUSES, labelOf, saveFile } from './shared.jsx';

const lookup = (endpoint, label, params) => ({ endpoint, label, params });
const named = (row) => `${row.name} (${row.code})`;

const toQuery = (params) => Object.entries(params).filter(([, value]) => value !== '' && value != null).map(([key, value]) => `${encodeURIComponent(key)}=${encodeURIComponent(value)}`).join('&');

function LookupFilter({ api, label, source, value, onChange }) {
    const options = useLookup(api, source);
    return <SelectField aria-label={label} value={value} onChange={(event) => onChange(event.target.value)}><option value="">{label}: All</option>{options.map((option) => <option key={option.value} value={option.value}>{option.label}</option>)}</SelectField>;
}

export default function EmployeeList({ api, permissions, onOpen, onEdit, onCreate }) {
    const can = (action) => permissions.includes(`hrms.employees.${action}`);
    const [rows, setRows] = useState([]);
    const [meta, setMeta] = useState({ total: 0, last_page: 1 });
    const [page, setPage] = useState(1);
    const [perPage, setPerPage] = useState(25);
    const [search, setSearch] = useState('');
    const [filters, setFilters] = useState({});
    const [selected, setSelected] = useState([]);
    const [loading, setLoading] = useState(true);
    const [error, setError] = useState('');
    const [notice, setNotice] = useState('');
    const [toDelete, setToDelete] = useState(null);
    const [exporting, setExporting] = useState(false);

    const params = { search, ...filters };
    const load = useCallback(async () => {
        setLoading(true);
        try {
            const response = await api.request(`${HRMS_API}/employees?${toQuery({ page, per_page: perPage, ...params })}`);
            setRows(response.data ?? []);
            setMeta(response.meta ?? { total: response.data?.length ?? 0, last_page: 1 });
            setSelected([]);
            setError('');
        } catch (exception) {
            setError(exception.message);
        } finally {
            setLoading(false);
        }
    }, [api, page, perPage, search, filters]);

    useEffect(() => { load(); }, [load]);

    const setFilter = (name, value) => { setPage(1); setFilters((current) => ({ ...current, [name]: value })); };
    const dirty = Boolean(search) || Object.values(filters).some(Boolean);

    async function exportFile(format) {
        setExporting(true);
        setError('');
        try {
            await saveFile(api, `${HRMS_API}/employees/export?${toQuery({ format, ...params })}`, `employees.${format}`);
        } catch (exception) {
            setError(exception.message);
        } finally {
            setExporting(false);
        }
    }

    async function bulk(action) {
        setError('');
        try {
            const response = await api.request(`${HRMS_API}/employees/bulk`, { method: 'POST', body: JSON.stringify({ action, ids: selected }) });
            setNotice(response.message);
            await load();
        } catch (exception) {
            setError(exception.message);
        }
    }

    async function remove(row) {
        setError('');
        try {
            await api.request(`${HRMS_API}/employees/${row.id}`, { method: 'DELETE' });
            setNotice(`${row.full_name} was deleted.`);
            await load();
        } catch (exception) {
            setError(exception.errors ? Object.values(exception.errors).flat()[0] : exception.message);
        }
    }

    return <section className="space-y-5">
        <FilterBar dirty={dirty} onReset={() => { setSearch(''); setFilters({}); setPage(1); }} actions={<>
            {can('export') && <><Button variant="secondary" disabled={exporting} onClick={() => exportFile('xlsx')}><Icon name="copy" size={16} />Export Excel</Button><Button variant="secondary" disabled={exporting} onClick={() => exportFile('csv')}>Export CSV</Button></>}
            {can('create') && <Button onClick={onCreate}><Icon name="plus" size={16} />Add Employee</Button>}
        </>}>
            <SearchInput aria-label="Search employees" name="employee-search" placeholder="Search by name, ID, email or mobile…" value={search} onChange={(event) => { setPage(1); setSearch(event.target.value); }} />
            <LookupFilter api={api} label="Company" source={lookup('companies', named)} value={filters.company_id ?? ''} onChange={(value) => setFilter('company_id', value)} />
            <LookupFilter api={api} label="Branch" source={lookup('branches', named, () => ({ company_id: filters.company_id ?? '' }))} value={filters.branch_id ?? ''} onChange={(value) => setFilter('branch_id', value)} />
            <LookupFilter api={api} label="Department" source={lookup('departments', named, () => ({ company_id: filters.company_id ?? '' }))} value={filters.department_id ?? ''} onChange={(value) => setFilter('department_id', value)} />
            <LookupFilter api={api} label="Designation" source={lookup('designations', (row) => row.name, () => ({ company_id: filters.company_id ?? '', department_id: filters.department_id ?? '' }))} value={filters.designation_id ?? ''} onChange={(value) => setFilter('designation_id', value)} />
            <SelectField aria-label="Status" value={filters.status ?? ''} onChange={(event) => setFilter('status', event.target.value)}><option value="">Status: All</option>{STATUSES.map((status) => <option key={status.value} value={status.value}>{status.label}</option>)}</SelectField>
            <SelectField aria-label="Employment type" value={filters.employment_type ?? ''} onChange={(event) => setFilter('employment_type', event.target.value)}><option value="">Type: All</option>{EMPLOYMENT_TYPES.map((type) => <option key={type.value} value={type.value}>{type.label}</option>)}</SelectField>
        </FilterBar>
        {notice && <Alert tone="success">{notice}</Alert>}{error && <Alert>{error}</Alert>}
        {selected.length > 0 && can('bulk-action') && <div className="flex flex-wrap items-center gap-3 rounded-xl border border-blue-100 bg-blue-50/70 px-4 py-3 text-sm"><span className="font-semibold text-slate-700">{selected.length} selected</span><Button size="small" variant="secondary" onClick={() => bulk('activate')}>Mark active</Button><Button size="small" variant="secondary" onClick={() => bulk('deactivate')}>Mark inactive</Button><Button size="small" variant="ghost" onClick={() => setSelected([])}>Clear</Button></div>}
        <PageSizeSelect perPage={perPage} onChange={(size) => { setPage(1); setPerPage(size); }} />
        <DataTable columns={[can('bulk-action') ? '' : '#', 'Employee ID', 'Employee', 'Mobile', 'Company / Branch', 'Department / Designation', 'Joined', 'Manager', 'Status', 'Actions']}>
            {loading ? <tr><td colSpan={10}><LoadingState label="Loading employees…" /></td></tr> : rows.length ? rows.map((row, index) => <tr key={row.id}>
                <td className="px-4 py-4 text-slate-500">{can('bulk-action') ? <input type="checkbox" aria-label={`Select ${row.full_name}`} className="size-4 rounded border-slate-300" checked={selected.includes(row.id)} onChange={(event) => setSelected((current) => event.target.checked ? [...current, row.id] : current.filter((id) => id !== row.id))} /> : (page - 1) * perPage + index + 1}</td>
                <td className="whitespace-nowrap px-4 py-4 font-mono text-xs text-slate-600">{row.employee_code}</td>
                <td className="px-4 py-4"><button type="button" onClick={() => onOpen(row.id)} className="flex min-w-48 items-center gap-3 text-left"><Avatar api={api} employee={row} /><span><span className="block font-semibold text-slate-900 hover:text-[var(--erp-primary)]">{row.full_name}</span><span className="block text-xs text-slate-500">{row.email || '—'}</span></span></button></td>
                <td className="whitespace-nowrap px-4 py-4 text-slate-600">{row.mobile}</td>
                <td className="px-4 py-4 text-slate-600">{row.company?.name}<span className="block text-xs text-slate-500">{row.branch?.name}</span></td>
                <td className="px-4 py-4 text-slate-600">{row.department?.name}<span className="block text-xs text-slate-500">{row.designation?.name}</span></td>
                <td className="whitespace-nowrap px-4 py-4 text-slate-600">{row.joining_date}<span className="block text-xs text-slate-500">{labelOf(EMPLOYMENT_TYPES, row.employment_type)}</span></td>
                <td className="px-4 py-4 text-slate-600">{row.reporting_manager?.name ?? '—'}</td>
                <td className="px-4 py-4"><EmployeeStatusBadge status={row.status} /></td>
                <td className="px-4 py-4"><div className="flex items-center gap-0.5"><IconButton icon="eye" label={`View ${row.full_name}`} onClick={() => onOpen(row.id)} />{can('update') && <IconButton icon="edit" label={`Edit ${row.full_name}`} onClick={() => onEdit(row.id)} />}{can('delete') && <IconButton icon="trash" tone="danger" label={`Delete ${row.full_name}`} onClick={() => setToDelete(row)} />}</div></td>
            </tr>) : <tr><td colSpan={10}><EmptyState title="No employees found" description={dirty ? 'Try changing or resetting the filters.' : 'Add your first employee to get started.'} /></td></tr>}
        </DataTable>
        <Pagination page={page} lastPage={meta.last_page ?? 1} loading={loading} onPageChange={setPage} total={meta.total} perPage={perPage} count={rows.length} />
        {toDelete && <ConfirmDialog danger title="Delete employee" description={`Delete ${toDelete.full_name}? The record is removed from lists but kept for audit and history.`} confirmLabel="Delete" onCancel={() => setToDelete(null)} onConfirm={() => { const row = toDelete; setToDelete(null); remove(row); }} />}
    </section>;
}
