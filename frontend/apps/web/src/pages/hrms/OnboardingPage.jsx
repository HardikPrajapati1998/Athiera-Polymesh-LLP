import React, { useCallback, useEffect, useState } from 'react';
import { Alert, Button, Card, LoadingState, PageHeader } from '../../components/ui/index.jsx';
import { HRMS_API } from './ResourceManager.jsx';
import { ListPanel, NoteDialog, StatusPill, send } from './recruitment/shared.jsx';

const SUB = 'mt-0.5 block text-xs text-slate-500';

function Progress({ done, total }) {
    const percent = total ? Math.round((done / total) * 100) : 0;
    return <div className="flex items-center gap-3"><div className="h-2 w-28 overflow-hidden rounded-full bg-slate-100"><div className="h-full rounded-full bg-[var(--erp-primary)]" style={{ width: `${percent}%` }} /></div><span className="text-xs font-semibold text-slate-600">{done}/{total}</span></div>;
}

function Checklist({ api, permissions, id, onBack, onChanged }) {
    const [data, setData] = useState(null);
    const [error, setError] = useState('');
    const [waive, setWaive] = useState(null);
    const canEdit = permissions.includes('hrms.onboarding.update');

    const load = useCallback(() => api.request(`${HRMS_API}/onboarding/${id}`).then((response) => setData(response.data)).catch((exception) => setError(exception.message)), [api, id]);
    useEffect(() => { load(); }, [load]);

    async function update(task, status, notes) {
        setError('');
        try {
            const response = await send(api, `onboarding/tasks/${task.id}`, 'PATCH', { status, notes });
            setData(response.data);
            onChanged();
        } catch (exception) {
            setError(exception.errors ? Object.values(exception.errors).flat()[0] : exception.message);
        }
    }

    if (!data) return <section className="space-y-5"><Button variant="secondary" onClick={onBack}>← Back</Button>{error ? <Alert>{error}</Alert> : <LoadingState />}</section>;
    const done = data.tasks.filter((task) => task.status !== 'pending').length;

    return <section className="space-y-5">
        <PageHeader breadcrumb="HRMS / Onboarding / Checklist" title={data.employee.full_name} description={`${data.employee.employee_code} · ${data.employee.designation ?? ''} · ${data.employee.department ?? ''} · joined ${data.employee.joining_date}`}
            actions={<Button variant="secondary" onClick={onBack}>← Back</Button>} />
        {error && <Alert>{error}</Alert>}
        <Card className="p-6"><div className="mb-4 flex items-center justify-between"><StatusPill status={data.status} /><Progress done={done} total={data.tasks.length} /></div>
            <ul className="divide-y divide-slate-100">{data.tasks.map((task) => <li key={task.id} className="flex flex-wrap items-center justify-between gap-3 py-3">
                <div><span className="font-semibold text-slate-900">{task.title}{!task.is_required && <span className="ml-2 text-xs font-normal text-slate-400">optional</span>}</span><span className={SUB}>{task.description}</span>{task.notes && <span className="mt-1 block text-xs text-slate-600">Note: {task.notes}</span>}</div>
                <div className="flex items-center gap-2"><StatusPill status={task.status} />{canEdit && (task.status === 'pending'
                    ? <><Button size="small" onClick={() => update(task, 'done')}>Mark done</Button><Button size="small" variant="secondary" onClick={() => setWaive(task)}>Waive</Button></>
                    : <Button size="small" variant="secondary" onClick={() => update(task, 'pending')}>Reopen</Button>)}</div></li>)}</ul></Card>
        {waive && <NoteDialog title={`Waive "${waive.title}"`} noteRequired confirmLabel="Waive" onClose={() => setWaive(null)} onConfirm={async (note) => { await update(waive, 'waived', note); setWaive(null); }} />}
    </section>;
}

/** Onboarding: checklists for new joiners created when a candidate is converted. */
export default function OnboardingPage({ api, permissions }) {
    const [openId, setOpenId] = useState(null);
    const [refreshKey, setRefreshKey] = useState(0);

    if (openId) return <Checklist api={api} permissions={permissions} id={openId} onBack={() => { setOpenId(null); setRefreshKey((key) => key + 1); }} onChanged={() => setRefreshKey((key) => key + 1)} />;

    return <section className="space-y-5">
        <PageHeader breadcrumb="HRMS / Onboarding" title="Onboarding" description="Track checklists for new joiners: verification, assignments, policies and assets." />
        <ListPanel api={api} endpoint="onboarding" refreshKey={refreshKey} statuses={['pending', 'in_progress', 'completed']} searchLabel="Search name or employee ID…" emptyTitle="No onboarding records" emptyDescription="Converting a candidate to an employee starts onboarding automatically."
            columns={[
                { label: 'Employee', className: '', render: (row) => <button type="button" className="text-left" onClick={() => setOpenId(row.id)}><span className="font-semibold text-slate-900 hover:underline">{row.employee?.full_name}</span><span className={SUB}>{row.employee?.employee_code}</span></button> },
                { label: 'Position', render: (row) => <>{row.employee?.designation}<span className={SUB}>{row.employee?.department}</span></> },
                { label: 'Joining', render: (row) => row.employee?.joining_date },
                { label: 'Progress', render: (row) => <Progress done={row.done_count ?? 0} total={row.tasks_count ?? 0} /> },
                { label: 'Status', render: (row) => <StatusPill status={row.status} /> },
            ]}
            rowActions={(row) => [{ label: 'Open checklist', run: () => setOpenId(row.id) }]} />
    </section>;
}
