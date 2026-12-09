import React, { useEffect, useRef, useState } from 'react';
import { defaultTheme } from '../../../../../packages/brand/theme.js';
import { Alert, Button, Card, TextField } from '../../components/ui/index.jsx';
import { branding as defaultBranding } from '../../theme/branding-config.js';
import { applyTheme } from '../../theme/theme-manager.js';

const colorFields = [
    ['primary', 'Primary'],
    ['secondary', 'Secondary'],
    ['accent', 'Accent'],
    ['sidebar', 'Sidebar'],
    ['header', 'Header'],
    ['page', 'Page background'],
    ['surface', 'Card surface'],
    ['text', 'Primary text'],
    ['muted', 'Secondary text'],
    ['border', 'Border'],
];

const presets = [
    { name: 'Ocean Blue', primary: '#075DF5', secondary: '#173F78', accent: '#20A9E8', sidebar: '#071B38' },
    { name: 'Emerald', primary: '#059669', secondary: '#065F46', accent: '#34D399', sidebar: '#052E2B' },
    { name: 'Violet', primary: '#7C3AED', secondary: '#4C1D95', accent: '#A78BFA', sidebar: '#1E1146' },
    { name: 'Rose', primary: '#E11D48', secondary: '#881337', accent: '#FB7185', sidebar: '#3B0A1C' },
    { name: 'Amber', primary: '#D97706', secondary: '#78350F', accent: '#FBBF24', sidebar: '#2A1A05' },
    { name: 'Slate', primary: '#334155', secondary: '#0F172A', accent: '#64748B', sidebar: '#0F172A' },
];

export default function ThemeSettings({ theme, brand, mode, onToggleMode, onSave, onSaveBrand, canManage }) {
    const [draft, setDraft] = useState(theme);
    const [brandDraft, setBrandDraft] = useState(brand);
    const [saving, setSaving] = useState(false);
    const [notice, setNotice] = useState('');
    const [error, setError] = useState('');

    const savedTheme = useRef(theme);
    savedTheme.current = theme;
    useEffect(() => { setDraft(theme); }, [theme]);
    useEffect(() => { applyTheme(draft, mode); }, [draft, mode]);
    useEffect(() => () => applyTheme(savedTheme.current, mode), [mode]);
    useEffect(() => { setBrandDraft(brand); }, [brand]);

    async function submit(event) {
        event.preventDefault();
        setSaving(true);
        setNotice('');
        setError('');
        try {
            await onSave(draft);
            setNotice('Theme settings saved for the ERP workspace.');
        } catch (exception) {
            setError(exception.message);
        } finally {
            setSaving(false);
        }
    }

    async function uploadBrandImage(field, file) {
        setError('');
        if (!file) return;
        if (!['image/png', 'image/jpeg', 'image/webp'].includes(file.type) || file.size > 3 * 1024 * 1024) {
            setError('Choose a PNG, JPEG, or WebP image under 3 MB. SVG uploads are disabled for safety.');
            return;
        }
        try {
            const data = await resizeImage(file, field === 'favicon' ? 256 : 768, field === 'favicon' ? 256 : 160);
            if (data.length > 46000) throw new Error('Image is too detailed to store safely. Use a simpler or smaller image.');
            setBrandDraft((current) => ({ ...current, [field]: data }));
        } catch (exception) {
            setError(exception.message || 'The image could not be read.');
        }
    }

    async function saveBranding() {
        setSaving(true);
        setNotice('');
        setError('');
        try {
            await onSaveBrand(brandDraft);
            setNotice('Branding assets saved for users who can view ERP settings.');
        } catch (exception) {
            setError(exception.message);
        } finally {
            setSaving(false);
        }
    }

    return <Card className="space-y-5">
        <div className="flex flex-col justify-between gap-3 sm:flex-row sm:items-start"><div><h2 className="font-semibold text-slate-900">Appearance and theme</h2><p className="mt-1 max-w-2xl text-sm text-slate-500">One theme controls the dashboard, forms, tables and navigation. Brand colors are stored in ERP Settings and previewed live while you edit.</p></div><Button variant="secondary" onClick={onToggleMode}>{mode === 'dark' ? 'Use light mode' : 'Use dark mode'}</Button></div>
        {notice && <Alert tone="success">{notice}</Alert>}{error && <Alert>{error}</Alert>}
        <form onSubmit={submit} className="space-y-5">
            <div><h3 className="text-sm font-semibold text-slate-900">Color presets</h3><p className="mt-1 text-xs text-slate-500">Pick a preset to preview it instantly across the whole app. Nothing is saved until you press Save theme.</p><div className="mt-3 flex flex-wrap gap-2">{presets.map((preset) => <button key={preset.name} type="button" disabled={!canManage} onClick={() => setDraft((current) => ({ ...current, primary: preset.primary, secondary: preset.secondary, accent: preset.accent, sidebar: preset.sidebar }))} className={`flex items-center gap-2 rounded-xl border px-3 py-2 text-sm font-semibold transition disabled:opacity-50 ${draft.primary === preset.primary ? 'border-[var(--erp-primary)] bg-blue-50' : 'border-slate-200 hover:bg-slate-50'}`}><span className="flex -space-x-1"><span className="size-4 rounded-full border border-white" style={{ background: preset.sidebar }} /><span className="size-4 rounded-full border border-white" style={{ background: preset.primary }} /><span className="size-4 rounded-full border border-white" style={{ background: preset.accent }} /></span>{preset.name}</button>)}</div></div>
            <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">{colorFields.map(([key, label]) => <label key={key} className="flex items-center justify-between gap-4 rounded-xl border border-slate-200 p-3 text-sm font-medium text-slate-700"><span>{label}<span className="mt-1 block font-mono text-xs font-normal text-slate-400">{draft[key]}</span></span><input aria-label={`${label} color`} type="color" value={draft[key]} disabled={!canManage} onChange={(event) => setDraft((current) => ({ ...current, [key]: event.target.value.toUpperCase() }))} className="size-10 cursor-pointer rounded-lg border-0 bg-transparent p-0 disabled:cursor-not-allowed" /></label>)}</div>
            <div className="grid gap-4 sm:grid-cols-2"><label className="block text-sm font-medium text-slate-700">Corner radius<select disabled={!canManage} value={draft.radius} onChange={(event) => setDraft((current) => ({ ...current, radius: event.target.value }))} className="field"><option>10px</option><option>12px</option><option>14px</option><option>16px</option><option>18px</option><option>20px</option></select></label><label className="block text-sm font-medium text-slate-700">Font family<select disabled={!canManage} value={draft.fontFamily} onChange={(event) => setDraft((current) => ({ ...current, fontFamily: event.target.value }))} className="field"><option value={defaultTheme.fontFamily}>Instrument Sans</option><option value="Inter, ui-sans-serif, system-ui, sans-serif">Inter</option><option value="ui-sans-serif, system-ui, sans-serif">System default</option></select></label></div>
            {canManage ? <div className="flex flex-wrap items-center gap-3"><Button type="submit" disabled={saving}>{saving ? 'Saving...' : 'Save theme'}</Button><Button type="button" variant="secondary" onClick={() => setDraft(defaultTheme)}>Restore defaults</Button></div> : <p className="text-sm text-slate-500">Theme changes are restricted to users with the ERP settings management permission.</p>}
        </form>
        <div className="border-t border-slate-100 pt-5"><h3 className="font-semibold text-slate-900">Company branding</h3><p className="mt-1 text-sm text-slate-500">Upload optimized raster versions for the signed-in workspace. The original SVG logo assets remain in the central branding folder.</p><div className="mt-4 flex flex-wrap items-center gap-4 rounded-xl p-4" style={{ background: 'var(--erp-sidebar)' }}><img src={brandDraft.logo ?? defaultBranding.logoLight} alt="Logo preview on the sidebar" className="max-h-12 max-w-56 object-contain" /><span className="text-xs text-slate-300">Live preview on the sidebar colour. Save branding to apply it for everyone.</span></div><div className="mt-4 grid gap-4 md:grid-cols-2"><BrandUpload label="Company logo" value={brandDraft.logo} fallback={defaultBranding.logo} disabled={!canManage} onUpload={(file) => uploadBrandImage('logo', file)} /><BrandUpload label="Favicon" value={brandDraft.favicon} fallback={defaultBranding.logoIcon} disabled={!canManage} onUpload={(file) => uploadBrandImage('favicon', file)} /></div>{canManage && <div className="mt-4 flex flex-wrap gap-2"><Button type="button" disabled={saving} onClick={saveBranding}>{saving ? 'Saving...' : 'Save branding'}</Button><Button type="button" variant="secondary" onClick={() => setBrandDraft({ logo: null, favicon: null })}>Use default logo</Button></div>}</div>
    </Card>;
}

function BrandUpload({ label, value, fallback, disabled, onUpload }) {
    return <label className="flex min-h-24 items-center gap-4 rounded-xl border border-dashed border-slate-300 p-4"><img src={value ?? fallback} alt="" className="max-h-14 max-w-56 object-contain"/><span className="flex-1"><span className="block text-sm font-semibold text-slate-800">{label}</span><span className="mt-1 block text-xs text-slate-500">PNG, JPEG, WebP; max 3 MB</span></span><input type="file" accept="image/png,image/jpeg,image/webp" disabled={disabled} onChange={(event) => onUpload(event.target.files?.[0])} className="sr-only"/><span className="rounded-lg border border-slate-200 px-3 py-2 text-xs font-semibold text-slate-600">Choose</span></label>;
}

function resizeImage(file, maxWidth, maxHeight) {
    return new Promise((resolve, reject) => {
        const source = URL.createObjectURL(file);
        const image = new Image();
        image.onload = () => {
            const scale = Math.min(1, maxWidth / image.width, maxHeight / image.height);
            const canvas = document.createElement('canvas');
            canvas.width = Math.max(1, Math.round(image.width * scale));
            canvas.height = Math.max(1, Math.round(image.height * scale));
            canvas.getContext('2d').drawImage(image, 0, 0, canvas.width, canvas.height);
            URL.revokeObjectURL(source);
            resolve(canvas.toDataURL('image/webp', 0.82));
        };
        image.onerror = () => { URL.revokeObjectURL(source); reject(new Error('Choose a valid image file.')); };
        image.src = source;
    });
}
