import React, { useCallback, useEffect, useState } from 'react';
import { Alert, Button, DataTable, EmptyState, LoadingState, PageHeader, SelectField, TextField } from '../../components/ui/index.jsx';
import { HRMS_API, useLookup } from './ResourceManager.jsx';
import { saveFile } from './employees/shared.jsx';
import { label } from './recruitment/shared.jsx';

const company = { endpoint: 'companies', label: (row) => `${row.name} (${row.code})` };
const department = { endpoint: 'departments', label: (row) => row.name };
const branch = { endpoint: 'branches', label: (row) => row.name };
const STATUSES = ['active', 'on_notice', 'inactive', 'separated'];
const GROUPS = ['department', 'branch', 'designation', 'company'];
const toQuery = (params) => new URLSearchParams(Object.entries(params).filter(([, value]) => value !== '' && value !== null && value !== undefined)).toString();

function LookupFilter({ api, name, text, lookup, value, onChange }) {
    const options = useLookup(api, lookup);
    return <SelectField aria-label={text} value={value ?? ''} onChange={(event) => onChange(name, event.target.value)}><option value="">{text}: all</option>{options.map((option) => <option key={option.value} value={option.value}>{option.label}</option>)}</SelectField>;
}

/** Filter control for one report parameter. */
function Filter({ api, name, filters, setFilter }) {
    const value = filters[name];
    if (name === 'company_id') return <LookupFilter api={api} name={name} text="Company" lookup={company} value={value} onChange={setFilter} />;
    if (name === 'department_id') return <LookupFilter api={api} name={name} text="Department" lookup={department} value={value} onChange={setFilter} />;
    if (name === 'branch_id') return <LookupFilter api={api} name={name} text="Branch" lookup={branch} value={value} onChange={setFilter} />;
    if (name === 'status') return <SelectField aria-label="Status" value={value ?? ''} onChange={(event) => setFilter(name, event.target.value)}><option value="">Status: all</option>{STATUSES.map((status) => <option key={status} value={status}>{label(status)}</option>)}</SelectField>;
    if (name === 'group_by') return <SelectField aria-label="Group by" value={value ?? 'department'} onChange={(event) => setFilter(name, event.target.value)}>{GROUPS.map((group) => <option key={group} value={group}>Group by {group}</option>)}</SelectField>;
    if (name === 'from' || name === 'to') return <TextField label={name === 'from' ? 'From' : 'To'} type="date" value={value ?? ''} onChange={(event) => setFilter(name, event.target.value)} />;
    if (name === 'month' || name === 'period') return <TextField label={name === 'month' ? 'Month' : 'Pay period'} type="month" value={value ?? ''} onChange={(event) => setFilter(name, event.target.value)} />;
    if (name === 'year') return <TextField label="Year" type="number" min="2000" max="2100" value={value ?? ''} onChange={(event) => setFilter(name, event.target.value)} />;
    if (name === 'days') return <TextField label="Within (days)" type="number" min="1" max="730" value={value ?? ''} onChange={(event) => setFilter(name, event.target.value)} />;
    return null;
}

/** HR reports: choose a report, filter it, page through the result and export the complete data. */
export default function ReportsPage({ api, permissions }) {
    const [catalog, setCatalog] = useState([]);
    const [key, setKey] = useState('');
    const [filters, setFilters] = useState({});
    const [page, setPage] = useState(1);
    const [report, setReport] = useState(null);
    const [meta, setMeta] = useState(null);
    const [loading, setLoading] = useState(false);
    const [error, setError] = useState('');
    const canExport = permissions.includes('hrms.reports.export');
    const current = catalog.find((item) => item.key === key);

    useEffect(() => { api.request(`${HRMS_API}/reports`).then((response) => { setCatalog(response.data); setKey((existing) => existing || response.data[0]?.key || ''); }).catch((exception) => setError(exception.message)); }, [api]);

    const run = useCallback(async (nextPage = 1) => {
        if (!key) return;
        setLoading(true);
        setError('');
        try {
            const response = await api.request(`${HRMS_API}/reports/${key}?${toQuery({ ...filters, page: nextPage, per_page: 50 })}`);
            setReport(response.data);
            setMeta(response.meta);
            setPage(nextPage);
        } catch (exception) {
            setReport(null);
            setError(exception.errors ? Object.values(exception.errors).flat().join(' ') : exception.message);
        } finally {
            setLoading(false);
        }
    }, [api, key, filters]);

    useEffect(() => { setReport(null); setFilters({}); }, [key]);

    const download = (format) => saveFile(api, `${HRMS_API}/reports/${key}/export?${toQuery({ ...filters, format })}`, `${key}.${format}`).catch((exception) => setError(exception.message));

    return <section className="space-y-5">
        <PageHeader breadcrumb="HRMS / Reports" title="HR Reports" description="Reports cover only the employees you are allowed to see." />
        {error && <Alert>{error}</Alert>}
        <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">{catalog.map((item) => <button key={item.key} type="button" onClick={() => setKey(item.key)} className={`rounded-2xl border p-4 text-left ${item.key === key ? 'border-[var(--erp-primary)] bg-slate-50' : 'border-slate-100 bg-white hover:bg-slate-50'}`}>
            <span className="block font-semibold text-slate-900">{item.title}</span><span className="mt-1 block text-xs text-slate-500">{item.description}</span></button>)}</div>
        {current && <div className="flex flex-wrap items-end gap-3 rounded-2xl border border-slate-100 bg-white p-4">
            {current.filters.map((name) => <Filter key={name} api={api} name={name} filters={filters} setFilter={(field, value) => setFilters((existing) => ({ ...existing, [field]: value }))} />)}
            <Button onClick={() => run(1)} disabled={loading}>Run report</Button>
            {canExport && report && <><Button variant="secondary" onClick={() => download('xlsx')}>Export Excel</Button><Button variant="secondary" onClick={() => download('csv')}>Export CSV</Button></>}
        </div>}
        {loading && <LoadingState />}
        {report && !loading && <div className="space-y-3">
            <div className="flex flex-wrap gap-x-6 gap-y-1 text-sm text-slate-600">{Object.entries(report.summary).map(([name, value]) => <span key={name}><span className="text-slate-500">{label(name)}:</span> <strong className="text-slate-900">{value ?? '—'}</strong></span>)}</div>
            <DataTable columns={report.columns.map((column) => column.label)}>
                {report.rows.length ? report.rows.map((row, index) => <tr key={index}>{report.columns.map((column, position) => <td key={column.key} className={`px-5 py-3 ${position === 0 ? 'font-medium text-slate-900' : 'text-slate-600'}`}>{row[column.key] ?? '—'}</td>)}</tr>)
                    : <tr><td colSpan={report.columns.length}><EmptyState title="No data" description="Nothing matches these filters." /></td></tr>}
            </DataTable>
            {meta && meta.last_page > 1 && <div className="flex items-center justify-between text-sm text-slate-600"><span>Page {page} of {meta.last_page} · {meta.total} rows</span><span className="flex gap-2"><Button size="small" variant="secondary" disabled={page <= 1} onClick={() => run(page - 1)}>Previous</Button><Button size="small" variant="secondary" disabled={page >= meta.last_page} onClick={() => run(page + 1)}>Next</Button></span></div>}
        </div>}
    </section>;
}
