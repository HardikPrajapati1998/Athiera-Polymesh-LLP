import React, { useCallback, useEffect, useState } from 'react';
import { Alert, Button, LoadingState, PageHeader, TextField } from '../../components/ui/index.jsx';
import { HRMS_API } from './ResourceManager.jsx';

const errorText = (exception) => (exception.errors ? Object.values(exception.errors).flat().join(' ') : exception.message);

function Card({ title, description, children }) {
    return <div className="space-y-4 rounded-2xl border border-slate-100 bg-white p-5"><div><h3 className="font-semibold text-slate-900">{title}</h3>{description && <p className="text-xs text-slate-500">{description}</p>}</div>{children}</div>;
}

/** HRMS settings: policy values, number sequences and notification wording. Changes are audited. */
export default function SettingsPage({ api, permissions }) {
    const canManage = permissions.includes('hrms.settings.manage');
    const [data, setData] = useState(null);
    const [values, setValues] = useState({});
    const [templates, setTemplates] = useState({});
    const [sequences, setSequences] = useState({});
    const [error, setError] = useState('');
    const [notice, setNotice] = useState('');

    const load = useCallback(() => api.request(`${HRMS_API}/settings`).then((response) => {
        setData(response.data);
        setValues(Object.fromEntries(response.data.settings.map((item) => [item.key, item.value])));
        setTemplates(Object.fromEntries(response.data.templates.map((item) => [item.type, { ...item.current }])));
        setSequences(Object.fromEntries(response.data.sequences.map((item) => [item.key, { prefix: item.prefix, padding: item.padding, next_number: item.next_number }])));
    }).catch((exception) => setError(errorText(exception))), [api]);

    useEffect(() => { load(); }, [load]);

    const run = async (action, success) => {
        setError('');
        setNotice('');
        try { await action(); setNotice(success); await load(); } catch (exception) { setError(errorText(exception)); }
    };

    const saveValues = () => run(() => api.request(`${HRMS_API}/settings`, { method: 'PUT', body: JSON.stringify({ values }) }), 'Settings saved.');
    const saveTemplates = () => run(() => api.request(`${HRMS_API}/settings`, { method: 'PUT', body: JSON.stringify({ templates }) }), 'Notification wording saved.');
    const saveSequence = (key) => run(() => api.request(`${HRMS_API}/settings/sequences/${key}`, { method: 'PUT', body: JSON.stringify({ ...sequences[key], padding: Number(sequences[key].padding), next_number: Number(sequences[key].next_number) }) }), 'Number sequence saved.');

    if (!data) return error ? <Alert>{error}</Alert> : <LoadingState />;

    const groups = data.settings.reduce((all, item) => ({ ...all, [item.group]: [...(all[item.group] ?? []), item] }), {});

    return <section className="space-y-5">
        <PageHeader breadcrumb="HRMS / Settings" title="HRMS Settings" description="Policy values, ID formats and notification wording. Company structure, leave types, shifts and payroll components are managed on their own pages." />
        {error && <Alert>{error}</Alert>}
        {notice && <Alert tone="success">{notice}</Alert>}
        <Card title="Policy values">
            <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">{Object.entries(groups).flatMap(([group, items]) => items.map((item) => item.type === 'boolean'
                ? <label key={item.key} className="flex items-start gap-3 text-sm text-slate-700"><input type="checkbox" className="mt-1" disabled={!canManage} checked={!!values[item.key]} onChange={(event) => setValues({ ...values, [item.key]: event.target.checked })} /><span><span className="block font-medium">{group}: {item.label}</span><span className="text-xs text-slate-500">{item.help}</span></span></label>
                : <div key={item.key}><TextField label={`${group}: ${item.label}`} type="number" min={item.min} max={item.max} disabled={!canManage} value={values[item.key] ?? ''} onChange={(event) => setValues({ ...values, [item.key]: event.target.value === '' ? '' : Number(event.target.value) })} /><p className="mt-1 text-xs text-slate-500">{item.help}</p></div>))}</div>
            {canManage && <Button onClick={saveValues}>Save settings</Button>}
        </Card>
        <Card title="Number sequences" description="Prefix and padding apply to new numbers only. The next number can be raised but never lowered, so existing numbers are never repeated.">
            <div className="space-y-3">{data.sequences.map((item) => <div key={item.key} className="flex flex-wrap items-end gap-3">
                <div className="w-40 text-sm font-medium text-slate-900">{item.label}<span className="block text-xs font-normal text-slate-500">Next: {item.example}</span></div>
                <TextField label="Prefix" maxLength={10} disabled={!canManage} value={sequences[item.key]?.prefix ?? ''} onChange={(event) => setSequences({ ...sequences, [item.key]: { ...sequences[item.key], prefix: event.target.value } })} />
                <TextField label="Digits" type="number" min="1" max="10" disabled={!canManage} value={sequences[item.key]?.padding ?? ''} onChange={(event) => setSequences({ ...sequences, [item.key]: { ...sequences[item.key], padding: event.target.value } })} />
                <TextField label="Next number" type="number" min="1" disabled={!canManage} value={sequences[item.key]?.next_number ?? ''} onChange={(event) => setSequences({ ...sequences, [item.key]: { ...sequences[item.key], next_number: event.target.value } })} />
                {canManage && <Button variant="secondary" onClick={() => saveSequence(item.key)}>Save</Button>}
            </div>)}</div>
        </Card>
        <Card title="Notification wording" description="Placeholders in curly braces are replaced when the notification is sent. Clear a field to return to the default.">
            <div className="space-y-4">{data.templates.map((item) => <div key={item.type} className="space-y-2 rounded-xl border border-slate-100 p-3">
                <div className="text-sm font-medium text-slate-900">{item.label} <span className="text-xs font-normal text-slate-500">{item.placeholders.map((name) => `{${name}}`).join(' ')}</span></div>
                <TextField label="Title" maxLength={150} disabled={!canManage} value={templates[item.type]?.title ?? ''} onChange={(event) => setTemplates({ ...templates, [item.type]: { ...templates[item.type], title: event.target.value } })} />
                <TextField label="Message" maxLength={500} disabled={!canManage} value={templates[item.type]?.message ?? ''} onChange={(event) => setTemplates({ ...templates, [item.type]: { ...templates[item.type], message: event.target.value } })} />
            </div>)}</div>
            {canManage && <Button onClick={saveTemplates}>Save wording</Button>}
        </Card>
    </section>;
}
