import React, { useEffect, useState } from 'react';

export const ERP_API = '/api/v1/erp';

export const toQuery = (params) => Object.entries(params)
    .filter(([, value]) => value !== '' && value !== null && value !== undefined)
    .map(([key, value]) => `${encodeURIComponent(key)}=${encodeURIComponent(value)}`)
    .join('&');

export const humanize = (value) => String(value ?? '').replace(/_id$/, '').replace(/[-_]/g, ' ').replace(/^\w/, (letter) => letter.toUpperCase());

export const firstError = (exception) => (exception.errors ? Object.values(exception.errors).flat()[0] : exception.message);

export const formatNumber = (value, digits = 2) => (value === null || value === undefined || value === '' ? '—' : Number(value).toLocaleString('en-IN', { maximumFractionDigits: digits }));

export const formatMoney = (value) => (value === null || value === undefined || value === '' ? '—' : Number(value).toLocaleString('en-IN', { style: 'currency', currency: 'INR', maximumFractionDigits: 2 }));

const STATUS_TONES = {
    approved: 'success', accepted: 'success', verified: 'success', completed: 'success', paid: 'success', delivered: 'success', won: 'success', confirmed: 'success', pass: 'success', closed: 'success', posted: 'success', einvoiced: 'success', in_stock: 'success', received: 'success', active: 'success', decided: 'success',
    credit_hold: 'danger', rejected: 'danger', cancelled: 'danger', lost: 'danger', reject: 'danger', hold: 'danger', expired: 'danger', open: 'warning',
    pending_approval: 'warning', qc_pending: 'warning', partly_received: 'warning', partly_accepted: 'warning', partly_paid: 'warning', partly_dispatched: 'warning', pending: 'warning', downgrade: 'warning', loading: 'warning', in_production: 'brand', in_progress: 'brand', released: 'brand', loaded: 'brand', invoiced: 'brand', submitted: 'brand', sent: 'brand',
};

export const statusTone = (status) => STATUS_TONES[status] ?? 'neutral';

const lookupCache = new Map();

/** Loads `{ id, label }` options for a lookup resource; results are cached briefly so forms open instantly. */
export function useLookup(api, resource, filter = null) {
    const key = `${resource}|${filter ? JSON.stringify(filter) : ''}`;
    const [options, setOptions] = useState(() => lookupCache.get(key)?.options ?? []);

    useEffect(() => {
        if (!resource) return undefined;
        const cached = lookupCache.get(key);
        if (cached && Date.now() - cached.at < 20000) { setOptions(cached.options); return undefined; }
        let current = true;
        const query = toQuery(Object.fromEntries(Object.entries(filter ?? {}).map(([name, value]) => [`filter[${name}]`, value])));
        api.request(`${ERP_API}/lookups/${resource}${query ? `?${query}` : ''}`).then((response) => {
            lookupCache.set(key, { at: Date.now(), options: response.data ?? [] });
            if (current) setOptions(response.data ?? []);
        }).catch(() => { if (current) setOptions([]); });
        return () => { current = false; };
    }, [api, key]);

    return options;
}

export function clearLookupCache() { lookupCache.clear(); }

/** Single form control rendered from a catalog field definition. */
export function ErpField({ api, field, value, error, onChange, compact = false }) {
    const options = useLookup(api, field.type === 'lookup' ? field.lookup : null);
    const wrapper = `block text-sm font-medium text-slate-700 ${field.wide && !compact ? 'sm:col-span-2' : ''}`;
    const label = compact ? null : <>{field.label}{field.required && <span className="text-rose-600"> *</span>}</>;
    const message = error && <span className="mt-1 block text-xs text-rose-600">{error}</span>;
    const className = `field ${compact ? 'mt-0' : ''} ${error ? 'border-rose-500' : ''}`;

    if (field.type === 'checkbox') {
        return <label className="flex items-center gap-2 text-sm font-medium text-slate-700 sm:col-span-2"><input type="checkbox" className="size-4 rounded border-slate-300" checked={Boolean(value)} onChange={(event) => onChange(field.name, event.target.checked)} />{field.label}</label>;
    }
    if (field.type === 'select' || field.type === 'lookup') {
        const choices = field.type === 'lookup' ? options.map((option) => ({ value: option.id, label: option.label })) : (field.choices ?? []).map((choice) => ({ value: choice, label: humanize(choice) }));
        return <label className={wrapper}>{label}<select aria-label={field.label} className={className} value={value ?? ''} onChange={(event) => onChange(field.name, event.target.value)}><option value="">{compact ? field.label : 'Select'}</option>{choices.map((choice) => <option key={choice.value} value={choice.value}>{choice.label}</option>)}</select>{message}</label>;
    }
    if (field.type === 'textarea') {
        return <label className={wrapper}>{label}<textarea aria-label={field.label} className={`${className} min-h-20`} maxLength={field.max} value={value ?? ''} onChange={(event) => onChange(field.name, event.target.value)} />{message}</label>;
    }

    const inputType = field.type === 'integer' ? 'number' : field.type;
    const step = field.type === 'integer' ? 1 : field.type === 'number' ? (field.step ?? 'any') : undefined;

    return <label className={wrapper}>{label}<input aria-label={field.label} className={className} type={inputType} step={step} min={field.min ?? undefined} maxLength={field.max} placeholder={compact ? field.label : undefined} value={value ?? ''} onChange={(event) => onChange(field.name, field.upper ? event.target.value.toUpperCase() : event.target.value)} />{message}</label>;
}

/** Turns raw form state into an API payload: blanks become null and numeric fields become numbers. */
export function toPayload(fields, form) {
    const payload = {};
    fields.filter((field) => !field.readonly && !field.hidden).forEach((field) => {
        const value = form[field.name];
        if (field.type === 'checkbox') { payload[field.name] = Boolean(value); return; }
        if (value === '' || value === undefined || value === null) { payload[field.name] = null; return; }
        payload[field.name] = ['number', 'integer', 'lookup'].includes(field.type) ? Number(value) : value;
    });
    return payload;
}

export function initialForm(fields, row = null) {
    return Object.fromEntries(fields.filter((field) => !field.readonly && !field.hidden).map((field) => {
        if (row) {
            const raw = row[field.name];
            return [field.name, field.type === 'datetime-local' && raw ? String(raw).replace(' ', 'T').slice(0, 16) : (raw ?? (field.type === 'checkbox' ? false : ''))];
        }
        return [field.name, field.type === 'checkbox' ? Boolean(field.default) : (field.default ?? '')];
    }));
}

const PILL = {
    slate: 'bg-slate-100 text-slate-700 ring-slate-200', amber: 'bg-amber-50 text-amber-700 ring-amber-200', sky: 'bg-sky-50 text-sky-700 ring-sky-200', indigo: 'bg-indigo-50 text-indigo-700 ring-indigo-200',
    emerald: 'bg-emerald-50 text-emerald-700 ring-emerald-200', teal: 'bg-teal-50 text-teal-700 ring-teal-200', orange: 'bg-orange-50 text-orange-700 ring-orange-200', violet: 'bg-violet-50 text-violet-700 ring-violet-200',
    rose: 'bg-rose-50 text-rose-700 ring-rose-200', yellow: 'bg-yellow-50 text-yellow-800 ring-yellow-200', blue: 'bg-blue-50 text-blue-700 ring-blue-200',
};
const DOT = { slate: 'bg-slate-400', amber: 'bg-amber-500', sky: 'bg-sky-500', indigo: 'bg-indigo-500', emerald: 'bg-emerald-500', teal: 'bg-teal-500', orange: 'bg-orange-500', violet: 'bg-violet-500', rose: 'bg-rose-500', yellow: 'bg-yellow-500', blue: 'bg-blue-500' };

/** One distinct colour per workflow status so lists can be scanned at a glance. */
const STATUS_COLOURS = {
    draft: 'slate', new: 'slate', planned: 'slate', pending: 'slate', open: 'slate', logged: 'slate', inactive: 'slate',
    pending_approval: 'amber', qc_pending: 'amber', submitted: 'amber', sample: 'amber', assigned: 'amber',
    sent: 'sky', quoted: 'sky', released: 'sky', loading: 'sky', loaded: 'sky',
    in_progress: 'indigo', in_production: 'indigo',
    confirmed: 'blue', approved: 'blue', accepted: 'blue', posted: 'blue', matched: 'blue', active: 'blue',
    verified: 'emerald', pass: 'emerald', received: 'emerald', in_stock: 'emerald', decided: 'emerald',
    won: 'teal', completed: 'teal', delivered: 'teal', paid: 'teal', closed: 'teal',
    partly_received: 'orange', partly_accepted: 'orange', partly_paid: 'orange', partly_dispatched: 'orange', credit_hold: 'orange', hold: 'orange', mismatch: 'orange',
    invoiced: 'violet', einvoiced: 'violet', consumed: 'violet',
    downgrade: 'yellow', closed_short: 'yellow',
    rejected: 'rose', reject: 'rose', cancelled: 'rose', lost: 'rose', expired: 'rose',
};

export function StatusPill({ status }) {
    if (!status) return null;
    const colour = STATUS_COLOURS[status] ?? 'slate';

    return <span className={`inline-flex items-center gap-1.5 whitespace-nowrap rounded-full px-2.5 py-1 text-xs font-semibold ring-1 ring-inset ${PILL[colour]}`}><span className={`size-1.5 rounded-full ${DOT[colour]}`} />{humanize(status)}</span>;
}
