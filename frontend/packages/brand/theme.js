const defaultTheme = {
    primary: '#075DF5',
    secondary: '#173F78',
    accent: '#20A9E8',
    sidebar: '#071B38',
    header: '#FFFFFF',
    page: '#F3F7FD',
    surface: '#FFFFFF',
    text: '#0F172A',
    muted: '#64748B',
    border: '#DCE6F4',
    radius: '12px',
    fontFamily: "'Instrument Sans', Inter, ui-sans-serif, system-ui, sans-serif",
};

const colorKeys = ['primary', 'secondary', 'accent', 'sidebar', 'header', 'page', 'surface', 'text', 'muted', 'border'];
const fontFamilies = [
    defaultTheme.fontFamily,
    'Inter, ui-sans-serif, system-ui, sans-serif',
    'ui-sans-serif, system-ui, sans-serif',
];

export { defaultTheme, fontFamilies };
export const themeSettingKey = 'ui.theme';

export function normalizeTheme(theme = {}) {
    const normalized = { ...defaultTheme };
    for (const key of colorKeys) {
        if (typeof theme[key] === 'string' && /^#[\da-f]{6}$/i.test(theme[key])) {
            normalized[key] = theme[key].toUpperCase();
        }
    }
    if (typeof theme.radius === 'string' && /^(?:10|12|14|16|18|20)px$/.test(theme.radius)) {
        normalized.radius = theme.radius;
    }
    if (fontFamilies.includes(theme.fontFamily)) {
        normalized.fontFamily = theme.fontFamily;
    }
    return normalized;
}
