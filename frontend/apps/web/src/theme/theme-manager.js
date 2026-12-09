import { defaultTheme, normalizeTheme } from '../../../../packages/brand/theme.js';

const darkPalette = {
    sidebar: '#080E1A',
    header: '#111C2E',
    page: '#0B1220',
    surface: '#111C2E',
    text: '#F1F5F9',
    muted: '#94A3B8',
    border: '#26364D',
};

export function applyTheme(theme = defaultTheme, mode = 'light') {
    const root = document.documentElement;
    const normalized = normalizeTheme(theme);
    const palette = mode === 'dark' ? { ...normalized, ...darkPalette } : normalized;

    root.dataset.theme = mode;
    root.style.setProperty('--erp-primary', normalized.primary);
    root.style.setProperty('--erp-primary-hover', `color-mix(in srgb, ${normalized.primary} 82%, #000)`);
    root.style.setProperty('--erp-primary-soft', `color-mix(in srgb, ${normalized.primary} 16%, #fff)`);
    root.style.setProperty('--erp-primary-subtle', `color-mix(in srgb, ${normalized.primary} 7%, #fff)`);
    root.style.setProperty('--erp-secondary', normalized.secondary);
    root.style.setProperty('--erp-accent', normalized.accent);
    root.style.setProperty('--erp-sidebar', palette.sidebar);
    root.style.setProperty('--erp-sidebar-foreground', '#F8FAFC');
    root.style.setProperty('--erp-sidebar-muted', '#94A3B8');
    root.style.setProperty('--erp-header', palette.header);
    root.style.setProperty('--erp-page', palette.page);
    root.style.setProperty('--erp-surface', palette.surface);
    root.style.setProperty('--erp-surface-muted', mode === 'dark' ? '#1B2A40' : '#F1F5F9');
    root.style.setProperty('--erp-text', palette.text);
    root.style.setProperty('--erp-text-secondary', mode === 'dark' ? '#CBD5E1' : normalized.secondary);
    root.style.setProperty('--erp-text-muted', palette.muted);
    root.style.setProperty('--erp-border', palette.border);
    root.style.setProperty('--erp-border-strong', mode === 'dark' ? '#3B4D66' : '#CBD5E1');
    root.style.setProperty('--erp-radius', normalized.radius);
    root.style.setProperty('--erp-font-family', normalized.fontFamily);
}

export function readSavedMode() {
    return window.localStorage.getItem('athiera.theme.mode') === 'dark' ? 'dark' : 'light';
}

export function saveMode(mode) {
    window.localStorage.setItem('athiera.theme.mode', mode);
}
