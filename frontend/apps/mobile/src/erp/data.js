/** Pure helpers for ERP requests, form state and formatting (same rules as the web `erpCommon.jsx`). */
export const ERP_API = '/api/v1/erp';

export const toQuery = (params) => Object.entries(params)
    .filter(([, value]) => value !== '' && value !== null && value !== undefined)
    .map(([key, value]) => `${encodeURIComponent(key)}=${encodeURIComponent(value)}`)
    .join('&');

export const humanize = (value) => String(value ?? '').replace(/_id$/, '').replace(/[-_]/g, ' ').replace(/^\w/, (letter) => letter.toUpperCase());

const blank = (value) => value === null || value === undefined || value === '';

export const formatNumber = (value, digits = 2) => (blank(value) ? '—' : Number(value).toLocaleString('en-IN', { maximumFractionDigits: digits }));
export const formatMoney = (value) => (blank(value) ? '—' : `₹${Number(value).toLocaleString('en-IN', { maximumFractionDigits: 2 })}`);

/** Short rupee figure for tiles and charts (lakh / crore), without relying on Intl compact notation. */
export function rupees(value) {
    const amount = Number(value ?? 0);
    const [divisor, suffix] = [[1e7, ' Cr'], [1e5, ' L'], [1e3, ' K']].find(([size]) => Math.abs(amount) >= size) ?? [1, ''];
    return `₹${Number((amount / divisor).toFixed(2))}${suffix}`;
}

const SUCCESS = ['approved', 'accepted', 'verified', 'completed', 'paid', 'delivered', 'won', 'confirmed', 'pass', 'closed', 'posted', 'einvoiced', 'in_stock', 'received', 'active', 'decided', 'matched'];
const DANGER = ['credit_hold', 'rejected', 'cancelled', 'lost', 'reject', 'hold', 'expired', 'mismatch'];
const WARNING = ['open', 'pending_approval', 'qc_pending', 'partly_received', 'partly_accepted', 'partly_paid', 'partly_dispatched', 'pending', 'downgrade', 'loading', 'submitted', 'sample', 'assigned', 'closed_short'];
const BRAND = ['in_production', 'in_progress', 'released', 'loaded', 'invoiced', 'sent', 'quoted'];

export const statusTone = (status) => (SUCCESS.includes(status) ? 'success' : DANGER.includes(status) ? 'danger' : WARNING.includes(status) ? 'warning' : BRAND.includes(status) ? 'brand' : 'neutral');

/** Display text for one value of a catalog row. */
export function formatCell(field, row, name) {
    const value = row[name];
    if (field?.type === 'lookup') return String(row[`${name}_label`] ?? value ?? '—');
    if (field?.type === 'checkbox' || typeof value === 'boolean') return value ? 'Yes' : 'No';
    if (blank(value)) return '—';
    if (/(amount|value|total|credit_limit|rate_per|taxable|cgst|sgst|igst)/.test(name) && !Number.isNaN(Number(value))) return formatMoney(value);
    if (field?.type === 'number' || field?.type === 'integer') return formatNumber(value, 3);
    if (field?.type === 'select' || ['status', 'qc_status', 'decision', 'approval_status', 'match_status', 'txn_type', 'source_type', 'entity_type'].includes(name)) return humanize(value);
    return String(value);
}

const writableFields = (fields) => fields.filter((field) => !field.readonly && !field.hidden);

/** Turns raw form state into an API payload: blanks become null and numeric fields become numbers. */
export function toPayload(fields, form) {
    return Object.fromEntries(writableFields(fields).map((field) => {
        const value = form[field.name];
        if (field.type === 'checkbox') return [field.name, Boolean(value)];
        if (blank(value)) return [field.name, null];
        return [field.name, ['number', 'integer', 'lookup'].includes(field.type) ? Number(value) : value];
    }));
}

export function initialForm(fields, row = null) {
    return Object.fromEntries(writableFields(fields).map((field) => {
        if (!row) return [field.name, field.type === 'checkbox' ? Boolean(field.default) : (field.default ?? '')];
        const raw = row[field.name];
        if (raw && field.type === 'date') return [field.name, String(raw).slice(0, 10)];
        if (raw && field.type === 'datetime-local') return [field.name, String(raw).replace('T', ' ').slice(0, 16)];
        return [field.name, raw ?? (field.type === 'checkbox' ? false : '')];
    }));
}

/** Drops blanks and converts numeric-looking strings, for the calculator panels and production entry. */
export const clean = (values) => Object.fromEntries(Object.entries(values).filter(([, value]) => !blank(value)).map(([key, value]) => [key, Number.isNaN(Number(value)) ? value : Number(value)]));
