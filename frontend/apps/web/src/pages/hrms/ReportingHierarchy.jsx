import React, { useEffect, useMemo, useState } from 'react';
import { Alert, Badge, Card, EmptyState, LoadingState } from '../../components/ui/index.jsx';
import { HRMS_API } from './ResourceManager.jsx';

function Node({ node, byManager, depth, path }) {
    const children = byManager.get(node.id) ?? [];
    const [open, setOpen] = useState(depth < 1);

    return <li>
        <div className="flex items-center gap-2 rounded-lg px-2 py-1.5 hover:bg-slate-50">
            {children.length ? <button type="button" aria-expanded={open} aria-label={`${open ? 'Collapse' : 'Expand'} ${node.name}`} onClick={() => setOpen(!open)} className="grid size-6 place-items-center rounded text-xs font-bold text-slate-500 hover:bg-slate-100">{open ? '−' : '+'}</button> : <span className="size-6" />}
            <span className="font-semibold text-slate-900">{node.name}</span>
            <span className="text-xs text-slate-500">{[node.designation, node.department].filter(Boolean).join(' · ')}</span>
            <Badge>{node.employee_code}</Badge>
            {children.length > 0 && <span className="text-xs text-slate-400">{children.length} direct report{children.length > 1 ? 's' : ''}</span>}
        </div>
        {open && children.length > 0 && <ul className="ml-5 space-y-0.5 border-l border-slate-200 pl-3">{children.filter((child) => !path.includes(child.id)).map((child) => <Node key={child.id} node={child} byManager={byManager} depth={depth + 1} path={[...path, node.id]} />)}</ul>}
    </li>;
}

/** Employee reporting tree built from the employees visible to the signed-in user. */
export default function ReportingHierarchy({ api }) {
    const [rows, setRows] = useState(null);
    const [error, setError] = useState('');

    useEffect(() => { api.request(`${HRMS_API}/employees/hierarchy`).then((response) => setRows(response.data ?? [])).catch((exception) => setError(exception.message)); }, [api]);

    const { roots, byManager } = useMemo(() => {
        const list = (rows ?? []).filter((row) => row.status !== 'separated');
        const ids = new Set(list.map((row) => row.id));
        const grouped = new Map();
        list.forEach((row) => { if (row.manager_id && ids.has(row.manager_id)) grouped.set(row.manager_id, [...(grouped.get(row.manager_id) ?? []), row]); });
        return { roots: list.filter((row) => !row.manager_id || !ids.has(row.manager_id)), byManager: grouped };
    }, [rows]);

    if (error) return <Alert>{error}</Alert>;
    if (!rows) return <LoadingState label="Loading hierarchy…" />;
    if (!roots.length) return <EmptyState title="No employees yet" description="Add employees and assign reporting managers to see the hierarchy." />;

    return <Card><p className="mb-3 text-sm text-slate-500">Showing employees you can access, grouped by reporting manager.</p><ul className="space-y-0.5">{roots.map((root) => <Node key={root.id} node={root} byManager={byManager} depth={0} path={[]} />)}</ul></Card>;
}
