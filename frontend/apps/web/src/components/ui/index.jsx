import React from 'react';

const iconPaths = {
    overview: <><path d="m3 10 9-7 9 7v10a1 1 0 0 1-1 1h-5v-6H9v6H4a1 1 0 0 1-1-1V10Z"/><path d="M8 21h8"/></>,
    users: <><path d="M16 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="10" cy="7" r="4"/><path d="M20 8v6M23 11h-6"/></>,
    roles: <><path d="M12 3 4 6v5c0 5 3.5 8.5 8 10 4.5-1.5 8-5 8-10V6l-8-3Z"/><path d="m9 12 2 2 4-4"/></>,
    permissions: <><circle cx="8" cy="15" r="4"/><path d="m10.8 12.2 8-8 3 3-8 8M17 7l3 3"/></>,
    modules: <><rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/></>,
    audit: <><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></>,
    settings: <><circle cx="12" cy="12" r="3"/><path d="m19.4 15 .1.1 1.4 1.1-1.4 2.4-1.7-.6a8 8 0 0 1-1.6.9l-.3 1.8h-2.8l-.3-1.8a8 8 0 0 1-1.6-.9l-1.7.6-1.4-2.4 1.4-1.1a7 7 0 0 1 0-1.9l-1.4-1.1 1.4-2.4 1.7.6a8 8 0 0 1 1.6-.9l.3-1.8h2.8l.3 1.8a8 8 0 0 1 1.6.9l1.7-.6 1.4 2.4-1.4 1.1a7 7 0 0 1-.1 1.8Z"/></>,
    search: <><circle cx="10.5" cy="10.5" r="6.5"/><path d="m16 16 5 5"/></>,
    bell: <><path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9"/><path d="M10 21h4"/></>,
    sun: <><circle cx="12" cy="12" r="4"/><path d="M12 2v2m0 16v2m10-10h-2M4 12H2m17.1-7.1-1.4 1.4M6.3 17.7l-1.4 1.4m14.2 0-1.4-1.4M6.3 6.3 4.9 4.9"/></>,
    moon: <path d="M20.8 14.1A8.5 8.5 0 0 1 9.9 3.2 8.5 8.5 0 1 0 20.8 14.1Z"/>,
    menu: <><path d="M4 6h16M4 12h16M4 18h16"/></>,
    close: <><path d="m18 6-12 12M6 6l12 12"/></>,
    chevron: <path d="m9 18 6-6-6-6"/>,
    logout: <><path d="M10 17l5-5-5-5M15 12H3"/><path d="M12 3h6a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-6"/></>,
    check: <path d="m5 12 4 4L19 6"/>,
    plus: <><path d="M12 5v14M5 12h14"/></>,
    eye: <><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7-10-7-10-7Z"/><circle cx="12" cy="12" r="3"/></>,
    admin: <><rect x="3" y="7" width="18" height="13" rx="2"/><path d="M9 7V5a2 2 0 0 1 2-2h2a2 2 0 0 1 2 2v2M3 13h18"/></>,
    panelLeft: <><rect x="3" y="4" width="18" height="16" rx="2"/><path d="M9 4v16"/></>,
    mail: <><rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3 7 9 6 9-6"/></>,
    lock: <><rect x="4" y="11" width="16" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/></>,
    bank: <><path d="m3 9 9-6 9 6M5 9v9M9.5 9v9M14.5 9v9M19 9v9M3 21h18"/></>,
    edit: <><path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4Z"/></>,
    trash: <><path d="M3 6h18M8 6V4h8v2m-9 0 1 14h8l1-14"/></>,
    copy: <><rect x="9" y="9" width="11" height="11" rx="2"/><path d="M5 15V5a2 2 0 0 1 2-2h8"/></>,
    power: <><path d="M12 2v10"/><path d="M18.4 6.6a9 9 0 1 1-12.8 0"/></>,
    chevronDown: <path d="m6 9 6 6 6-6"/>,
    reset: <><path d="M3 12a9 9 0 1 0 3-6.7L3 8"/><path d="M3 3v5h5"/></>,
    eyeOff: <><path d="m3 3 18 18M10.6 10.6a2 2 0 0 0 2.8 2.8"/><path d="M9.9 5.2A10.8 10.8 0 0 1 12 5c6.5 0 10 7 10 7a15.7 15.7 0 0 1-3.1 3.8M6.2 6.2C3.5 8 2 12 2 12s3.5 7 10 7c1.1 0 2.1-.2 3-.5"/></>,
};

export function Icon({ name, size = 20, className = '', strokeWidth = 1.8 }) {
    return <svg aria-hidden="true" className={className} width={size} height={size} viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth={strokeWidth} strokeLinecap="round" strokeLinejoin="round">{iconPaths[name] ?? iconPaths.overview}</svg>;
}

export function Button({ children, variant = 'primary', size = 'default', className = '', ...props }) {
    const variants = {
        primary: 'bg-[var(--erp-primary)] text-white shadow-sm hover:bg-[var(--erp-primary-hover)]',
        secondary: 'border border-slate-200 bg-white text-slate-700 hover:bg-slate-50',
        ghost: 'text-slate-600 hover:bg-slate-100',
        danger: 'bg-rose-600 text-white hover:bg-rose-700',
    };
    const sizes = { default: 'h-10 min-h-10 px-4 text-sm', small: 'h-9 min-h-9 px-3 text-xs', icon: 'size-10 shrink-0 p-0' };
    return <button className={`inline-flex shrink-0 items-center justify-center gap-2 whitespace-nowrap rounded-xl font-semibold leading-none transition disabled:cursor-not-allowed disabled:opacity-55 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 focus-visible:ring-offset-2 ${variants[variant]} ${sizes[size]} ${className}`} {...props}>{children}</button>;
}

export function Card({ children, className = '', ...props }) {
    return <section className={`erp-panel rounded-2xl p-5 shadow-sm sm:p-6 ${className}`} {...props}>{children}</section>;
}

export function Badge({ children, tone = 'neutral', className = '' }) {
    const tones = {
        neutral: 'bg-slate-100 text-slate-600',
        success: 'bg-emerald-50 text-emerald-700',
        warning: 'bg-amber-50 text-amber-700',
        danger: 'bg-rose-50 text-rose-700',
        brand: 'bg-indigo-50 text-indigo-700',
    };
    return <span className={`inline-flex items-center rounded-full px-2.5 py-1 text-xs font-semibold ${tones[tone]} ${className}`}>{children}</span>;
}

export function TextField({ label, error, className = '', inputClassName = '', id, ...props }) {
    const inputId = id ?? props.name;
    return <label htmlFor={inputId} className={`block text-sm font-medium text-slate-700 ${className}`}>{label}{props.required && <span className="text-rose-600"> *</span>}<input id={inputId} className={`field ${error ? 'border-rose-500' : ''} ${inputClassName}`} aria-invalid={Boolean(error)} aria-describedby={error ? `${inputId}-error` : undefined} {...props} />{error && <span id={`${inputId}-error`} className="mt-1 block text-xs font-normal text-rose-700">{error}</span>}</label>;
}

export function PageHeader({ eyebrow, breadcrumb, title, description, actions }) {
    return <div className="flex flex-col justify-between gap-4 sm:flex-row sm:items-end"><div>{breadcrumb && <p className="text-xs text-slate-400">{breadcrumb}</p>}{eyebrow && <p className="text-sm font-medium text-indigo-700">{eyebrow}</p>}<h1 className="mt-1 text-2xl font-semibold tracking-tight text-slate-900">{title}</h1>{description && <p className="mt-2 text-sm text-slate-500">{description}</p>}</div>{actions && <div className="flex flex-wrap gap-2">{actions}</div>}</div>;
}

export function Alert({ children, tone = 'danger', className = '' }) {
    const colors = { danger: 'border-rose-200 bg-rose-50 text-rose-800', success: 'border-emerald-200 bg-emerald-50 text-emerald-800', info: 'border-blue-200 bg-blue-50 text-blue-800' };
    return <div role={tone === 'danger' ? 'alert' : 'status'} className={`rounded-xl border px-4 py-3 text-sm ${colors[tone]} ${className}`}>{children}</div>;
}

export function LoadingState({ label = 'Loading...' }) {
    return <div role="status" className="flex min-h-32 items-center justify-center gap-3 text-sm text-slate-500"><span className="size-4 animate-spin rounded-full border-2 border-slate-300 border-t-indigo-700" />{label}</div>;
}

export function EmptyState({ title, description, action }) {
    return <div className="flex min-h-40 flex-col items-center justify-center px-6 py-10 text-center"><span className="grid size-11 place-items-center rounded-2xl bg-slate-100 text-slate-500"><Icon name="search" /></span><h3 className="mt-4 font-semibold text-slate-800">{title}</h3>{description && <p className="mt-1 max-w-md text-sm text-slate-500">{description}</p>}{action && <div className="mt-4">{action}</div>}</div>;
}

export function DataTable({ columns, children, className = '' }) {
    return <div className={`erp-table-wrap w-full max-w-full overflow-hidden rounded-2xl border bg-white shadow-sm ${className}`}><div className="w-full max-w-full overflow-x-auto"><table className="w-full text-left text-sm"><thead className="text-xs uppercase tracking-wide text-slate-500"><tr>{columns.map((column) => <th key={column} scope="col" className="whitespace-nowrap px-5 py-3.5 font-semibold">{column}</th>)}</tr></thead><tbody className="divide-y divide-slate-100">{children}</tbody></table></div></div>;
}


export function Breadcrumbs({ items }) {
    return <nav aria-label="Breadcrumb" className="text-xs text-slate-400"><ol className="flex flex-wrap items-center gap-1">{items.map((item, index) => <li key={item.label} className="flex items-center gap-1">{index > 0 && <span aria-hidden="true">/</span>}{item.onClick && index < items.length - 1 ? <button type="button" onClick={item.onClick} className="hover:text-slate-600">{item.label}</button> : <span aria-current={index === items.length - 1 ? 'page' : undefined} className={index === items.length - 1 ? 'text-slate-600' : ''}>{item.label}</span>}</li>)}</ol></nav>;
}

export function StatusBadge({ active, activeLabel = 'Active', inactiveLabel = 'Inactive' }) {
    return <Badge tone={active ? 'success' : 'neutral'}>{active ? activeLabel : inactiveLabel}</Badge>;
}

export function IconButton({ icon, label, tone = 'default', className = '', ...props }) {
    const tones = { default: 'text-slate-500 hover:bg-slate-100 hover:text-[var(--erp-primary)]', danger: 'text-rose-600 hover:bg-rose-50 hover:text-rose-700' };
    return <button type="button" aria-label={label} title={label} className={`inline-grid size-9 place-items-center rounded-lg transition disabled:cursor-not-allowed disabled:opacity-40 ${tones[tone]} ${className}`} {...props}><Icon name={icon} size={16} /></button>;
}

export function SearchInput({ className = '', ...props }) {
    return <div className={`relative min-w-48 flex-1 sm:max-w-sm ${className}`}><Icon name="search" size={16} className="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-slate-400" /><input type="search" className="field mt-0 pl-9" {...props} /></div>;
}

export function SelectField({ label, children, className = '', selectClassName = '', ...props }) {
    return <label className={`block text-sm font-medium text-slate-700 ${className}`}>{label && <span>{label}</span>}<select className={`field ${label ? '' : 'mt-0'} ${selectClassName}`} {...props}>{children}</select></label>;
}

export function Tabs({ tabs, active, onChange, label = 'Sections' }) {
    return <div role="tablist" aria-label={label} className="flex gap-1 overflow-x-auto overflow-y-hidden border-b border-slate-200 pb-px">{tabs.map((tab) => <button key={tab} role="tab" type="button" aria-selected={active === tab} onClick={() => onChange(tab)} className={`-mb-px whitespace-nowrap border-b-2 px-4 py-2.5 text-sm font-semibold transition ${active === tab ? 'border-[var(--erp-primary)] text-[var(--erp-primary)]' : 'border-transparent text-slate-500 hover:text-slate-700'}`}>{tab}</button>)}</div>;
}

export function FormSection({ title, description, children, className = '' }) {
    return <fieldset className={`grid gap-4 sm:grid-cols-2 ${className}`}>{title && <legend className="mb-1 w-full"><span className="block text-base font-semibold text-slate-900">{title}</span>{description && <span className="mt-1 block text-sm font-normal text-slate-500">{description}</span>}</legend>}{children}</fieldset>;
}

export function FormActions({ saving, saveLabel = 'Save', savingLabel = 'Saving…', onCancel, disabled = false }) {
    return <div className="flex flex-wrap justify-end gap-2 border-t border-slate-100 pt-4 sm:col-span-2"><Button type="button" variant="secondary" onClick={onCancel}>Cancel</Button><Button disabled={saving || disabled}>{saving ? savingLabel : saveLabel}</Button></div>;
}

export function Modal({ title, description, onClose, children, footer }) {
    React.useEffect(() => {
        const onKey = (event) => { if (event.key === 'Escape') onClose(); };
        window.addEventListener('keydown', onKey);
        return () => window.removeEventListener('keydown', onKey);
    }, [onClose]);
    return <div className="fixed inset-0 z-[60] grid place-items-center p-4"><button type="button" aria-label="Close dialog" className="absolute inset-0 bg-slate-950/50 backdrop-blur-[2px]" onClick={onClose} /><div role="dialog" aria-modal="true" aria-label={title} className="erp-panel relative w-full max-w-md rounded-2xl bg-white p-6 shadow-xl"><h2 className="text-lg font-semibold text-slate-900">{title}</h2>{description && <p className="mt-2 text-sm text-slate-500">{description}</p>}{children && <div className="mt-4">{children}</div>}{footer && <div className="mt-6 flex justify-end gap-2">{footer}</div>}</div></div>;
}

export function FormModal({ label, onClose, children }) {
    React.useEffect(() => {
        const onKey = (event) => { if (event.key === 'Escape') onClose(); };
        window.addEventListener('keydown', onKey);
        return () => window.removeEventListener('keydown', onKey);
    }, [onClose]);
    return <div className="fixed inset-0 z-[60] grid place-items-center overflow-y-auto p-4"><button type="button" aria-label="Close dialog" className="fixed inset-0 bg-slate-950/50 backdrop-blur-[2px]" onClick={onClose} /><div role="dialog" aria-modal="true" aria-label={label} className="relative my-auto w-full max-w-3xl rounded-2xl border border-slate-200 bg-white p-6 shadow-xl sm:p-7">{children}</div></div>;
}

export function ConfirmDialog({ title, description, confirmLabel = 'Confirm', danger = false, onConfirm, onCancel }) {
    return <Modal title={title} description={description} onClose={onCancel} footer={<><Button variant="secondary" onClick={onCancel}>Cancel</Button><Button variant={danger ? 'danger' : 'primary'} onClick={onConfirm}>{confirmLabel}</Button></>} />;
}

/** "Show N entries" selector placed at the top left of a list. */
export function PageSizeSelect({ perPage, onChange, options = [5, 10, 25, 50, 100] }) {
    return <label className="flex w-fit items-center gap-2 text-sm text-slate-500">Show<select aria-label="Rows per page" value={perPage} onChange={(event) => onChange(Number(event.target.value))} className="field mt-0 h-9 min-h-9 w-auto py-0 pr-8 text-sm">{[...new Set([...options, perPage])].sort((x, y) => x - y).map((size) => <option key={size} value={size}>{size}</option>)}</select>entries</label>;
}

export function Pagination({ page, lastPage, onPageChange, loading = false, total, perPage, count, onPerPageChange, perPageOptions = [5, 10, 25, 50, 100] }) {
    const pages = [];
    for (let number = Math.max(1, page - 2); number <= Math.min(lastPage, page + 2); number += 1) pages.push(number);
    const hasTotal = typeof total === 'number' && perPage && count;
    const from = hasTotal ? (page - 1) * perPage + 1 : null;
    const pageButton = 'grid size-8 place-items-center rounded-lg border text-xs font-semibold transition disabled:cursor-not-allowed disabled:opacity-40';
    return <div className="flex flex-col items-center justify-between gap-3 text-sm text-slate-500 sm:flex-row"><span>{hasTotal ? `Showing ${from} to ${from + count - 1} of ${total} entries` : total === 0 ? 'Showing 0 entries' : `Page ${page} of ${lastPage}`}</span><div className="flex items-center gap-2"><nav aria-label="Pagination" className="flex items-center gap-1"><button type="button" aria-label="Previous page" className={`${pageButton} border-slate-200 bg-white text-slate-600 hover:bg-slate-50`} disabled={page <= 1 || loading} onClick={() => onPageChange(page - 1)}>‹</button>{pages.map((number) => <button type="button" key={number} aria-current={number === page ? 'page' : undefined} disabled={loading} onClick={() => onPageChange(number)} className={`${pageButton} ${number === page ? 'border-[var(--erp-primary)] bg-[var(--erp-primary)] text-white' : 'border-slate-200 bg-white text-slate-600 hover:bg-slate-50'}`}>{number}</button>)}<button type="button" aria-label="Next page" className={`${pageButton} border-slate-200 bg-white text-slate-600 hover:bg-slate-50`} disabled={page >= lastPage || loading} onClick={() => onPageChange(page + 1)}>›</button></nav>{onPerPageChange && <select aria-label="Rows per page" value={perPage} onChange={(event) => onPerPageChange(Number(event.target.value))} className="field mt-0 h-8 min-h-8 w-auto py-0 pr-8 text-xs">{[...new Set([...perPageOptions, perPage])].sort((x, y) => x - y).map((size) => <option key={size} value={size}>{size}</option>)}</select>}</div></div>;
}

export function FilterBar({ children, onReset, dirty, actions }) {
    return <div className="flex flex-wrap items-center gap-3">{children}{dirty && <Button variant="ghost" size="small" onClick={onReset}><Icon name="reset" size={14} />Reset filters</Button>}{actions && <div className="flex flex-wrap gap-2 sm:ml-auto">{actions}</div>}</div>;
}
