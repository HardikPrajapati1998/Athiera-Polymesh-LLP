import { createContext, useContext, useMemo } from 'react';
import { Dimensions, Platform, StatusBar } from 'react-native';
import { defaultTheme } from '../../../packages/brand/theme.js';

/** Android draws under the status bar, so screens add this to their top padding. */
export const topInset = Platform.OS === 'android' ? (StatusBar.currentHeight ?? 24) : 0;

/** Top inset for full-screen overlays (drawer, modal sheets) that sit outside the SafeAreaView; covers the iPhone notch / Dynamic Island. */
function computeOverlayTopInset() {
    if (Platform.OS === 'android') return StatusBar.currentHeight ?? 24;
    const { height, width } = Dimensions.get('screen');
    const long = Math.max(height, width);
    if (long >= 852) return 59;
    if (long >= 812) return 47;
    return 20;
}
export const overlayTopInset = computeOverlayTopInset();

/**
 * Bottom inset for modals and bottom sheets so content clears the Android 3-button / gesture bar and the iPhone home indicator.
 * Android modals can draw edge-to-edge, so a safe minimum (taller than the 3-button bar) is used when the window gives no hint.
 */
function computeOverlayBottomInset() {
    const screen = Dimensions.get('screen');
    const window = Dimensions.get('window');
    if (Platform.OS === 'android') return Math.max(screen.height - window.height - (StatusBar.currentHeight ?? 0), 0) || 40;
    return Math.max(screen.height, screen.width) >= 812 ? 34 : 0;
}
export const overlayBottomInset = computeOverlayBottomInset();

function parse(hex) {
    const value = hex.replace('#', '');
    return [0, 2, 4].map((index) => parseInt(value.slice(index, index + 2), 16));
}

/** Mixes two hex colours; `weightA` is the share of the first colour (0..1). */
export function mix(first, second, weightA) {
    const a = parse(first);
    const b = parse(second);
    return `#${[0, 1, 2].map((index) => Math.round(a[index] * weightA + b[index] * (1 - weightA)).toString(16).padStart(2, '0')).join('')}`;
}

const darkPalette = { sidebar: '#080E1A', header: '#111C2E', page: '#0B1220', surface: '#111C2E', text: '#F1F5F9', muted: '#94A3B8', border: '#26364D' };

/** Builds the colour set used by every component, mirroring the web theme manager. */
export function buildColors(theme = defaultTheme, mode = 'light') {
    const dark = mode === 'dark';
    const palette = dark ? { ...theme, ...darkPalette } : theme;
    const surface = palette.surface;
    return {
        mode,
        primary: theme.primary,
        primaryDark: mix(theme.primary, '#000000', 0.82),
        primarySoft: dark ? '#1E3A8A' : mix(theme.primary, '#ffffff', 0.16),
        primarySubtle: dark ? '#172554' : mix(theme.primary, '#ffffff', 0.07),
        secondary: theme.secondary,
        accent: theme.accent,
        sidebar: palette.sidebar,
        header: palette.header,
        page: palette.page,
        surface,
        surfaceMuted: dark ? '#1B2A40' : '#F1F5F9',
        text: palette.text,
        textSecondary: dark ? '#CBD5E1' : '#475569',
        muted: palette.muted,
        border: palette.border,
        success: dark ? '#34D399' : '#047857',
        successSoft: dark ? '#052E22' : '#ECFDF5',
        warning: dark ? '#FBBF24' : '#B45309',
        warningSoft: dark ? '#3A2A07' : '#FFFBEB',
        danger: dark ? '#FB7185' : '#BE123C',
        dangerSoft: dark ? '#3B0F1A' : '#FFF1F2',
        tints: dark
            ? { blue: mix(theme.primary, surface, 0.16), amber: '#2B2208', violet: '#231A3F', green: '#0A2A21' }
            : { blue: mix(theme.primary, '#ffffff', 0.07), amber: '#FFFBEB', violet: '#F5F3FF', green: '#ECFDF5' },
    };
}

export const radius = { sm: 10, md: 14, lg: 20 };

export const navIcons = { overview: '🏠', users: '👥', roles: '🛡️', modules: '🧩', permissions: '🔑', audit: '🕒', settings: '⚙️', admin: '💼', bank: '🏦', lock: '🔒' };

export const ThemeContext = createContext(null);

export function useTheme() {
    return useContext(ThemeContext);
}

/** Memoises a style factory against the current colours. */
export function useStyles(factory) {
    const { colors } = useTheme();
    return useMemo(() => factory(colors), [colors]);
}

export const cardShadow = { shadowColor: '#1F467B', shadowOpacity: 0.07, shadowRadius: 12, shadowOffset: { width: 0, height: 6 }, elevation: 2 };
