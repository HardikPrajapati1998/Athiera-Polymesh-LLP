import React, { useCallback, useEffect, useMemo, useState } from 'react';
import { ActivityIndicator, StatusBar, StyleSheet, View } from 'react-native';
import * as SecureStore from 'expo-secure-store';
import { createApiClient } from '../../packages/api-client/index.js';
import { defaultTheme, normalizeTheme, themeSettingKey } from '../../packages/brand/theme.js';
import LoginScreen from './src/screens/LoginScreen.js';
import Shell from './src/Shell.js';
import { ThemeContext, buildColors } from './src/theme.js';

const API_URL = process.env.EXPO_PUBLIC_API_URL ?? 'http://localhost:8000';

/** Same rules as the web app: only small raster data URIs are accepted as a logo. */
function normalizeBranding(value = {}) {
    const safeImage = (candidate) => (typeof candidate === 'string' && /^data:image\/(?:png|webp|jpeg);base64,[a-z\d+/]+=*$/i.test(candidate) && candidate.length <= 48000 ? candidate : null);
    return { logo: safeImage(value.logo), favicon: safeImage(value.favicon) };
}

const parseSetting = (value) => (typeof value === 'string' ? JSON.parse(value) : value);

export default function App() {
    const [token, setToken] = useState(null);
    const [account, setAccount] = useState(null);
    const [error, setError] = useState('');
    const [busy, setBusy] = useState(false);
    const [checkingSession, setCheckingSession] = useState(true);
    const [theme, setTheme] = useState(defaultTheme);
    const [previewing, setPreviewing] = useState(null);
    const [brand, setBrand] = useState(normalizeBranding());
    const [mode, setMode] = useState('light');
    const api = useMemo(() => createApiClient({ baseUrl: API_URL, getToken: () => token }), [token]);

    useEffect(() => {
        let mounted = true;

        async function restoreSession() {
            try {
                const savedMode = await SecureStore.getItemAsync('athiera_erp_mode');
                const savedTheme = await SecureStore.getItemAsync('athiera_erp_theme');
                if (mounted && savedMode === 'dark') setMode('dark');
                if (mounted && savedTheme) setTheme(normalizeTheme(JSON.parse(savedTheme)));
            } catch { /* keep defaults */ }

            const savedToken = await SecureStore.getItemAsync('athiera_erp_token');
            if (!savedToken) {
                if (mounted) setCheckingSession(false);
                return;
            }

            try {
                const profile = await createApiClient({ baseUrl: API_URL, getToken: () => savedToken }).me();
                if (mounted) {
                    setToken(savedToken);
                    setAccount(profile);
                }
            } catch {
                await SecureStore.deleteItemAsync('athiera_erp_token');
            } finally {
                if (mounted) setCheckingSession(false);
            }
        }

        restoreSession();

        return () => { mounted = false; };
    }, []);

    useEffect(() => {
        if (!account?.permissions?.includes('core.settings.view')) return undefined;
        let current = true;
        api.request('/api/v1/settings?per_page=100').then((response) => {
            const settings = response.data?.data ?? response.data ?? [];
            const themeSetting = settings.find((setting) => setting.key === themeSettingKey);
            const brandingSetting = settings.find((setting) => setting.key === 'ui.branding');
            if (!current) return;
            try { if (themeSetting?.value) setTheme(normalizeTheme(parseSetting(themeSetting.value))); } catch { setTheme(defaultTheme); }
            try { if (brandingSetting?.value) setBrand(normalizeBranding(parseSetting(brandingSetting.value))); } catch { setBrand(normalizeBranding()); }
        }).catch(() => {});
        return () => { current = false; };
    }, [account?.data?.id, api]);

    useEffect(() => {
        SecureStore.setItemAsync('athiera_erp_theme', JSON.stringify(theme)).catch(() => {});
    }, [theme]);

    const toggleMode = useCallback(() => {
        setMode((current) => {
            const next = current === 'dark' ? 'light' : 'dark';
            SecureStore.setItemAsync('athiera_erp_mode', next).catch(() => {});
            return next;
        });
    }, []);

    const saveTheme = useCallback(async (nextTheme) => {
        const normalized = normalizeTheme(nextTheme);
        await api.request(`/api/v1/settings/${themeSettingKey}`, { method: 'PUT', body: JSON.stringify({ key: themeSettingKey, value: JSON.stringify(normalized), value_type: 'json', is_encrypted: false, is_public: true }) });
        setTheme(normalized);
    }, [api]);

    const saveBrand = useCallback(async (nextBrand) => {
        const normalized = normalizeBranding(nextBrand);
        await api.request('/api/v1/settings/ui.branding', { method: 'PUT', body: JSON.stringify({ key: 'ui.branding', value: JSON.stringify(normalized), value_type: 'json', is_encrypted: false, is_public: true }) });
        setBrand(normalized);
    }, [api]);

    const colors = useMemo(() => buildColors(previewing ?? theme, mode), [previewing, theme, mode]);
    const themeValue = useMemo(() => ({ colors, theme, brand, mode, toggleMode, saveTheme, saveBrand, previewTheme: setPreviewing }), [colors, theme, brand, mode, toggleMode, saveTheme, saveBrand]);

    async function signIn(email, password, clearPassword) {
        setBusy(true);
        setError('');
        try {
            const response = await api.request('/api/v1/auth/login', {
                method: 'POST',
                body: JSON.stringify({ email, password }),
            });
            await SecureStore.setItemAsync('athiera_erp_token', response.token);
            setToken(response.token);
            const profile = await createApiClient({ baseUrl: API_URL, getToken: () => response.token }).me();
            setAccount(profile);
            clearPassword?.();
        } catch (exception) {
            setError(Object.values(exception.errors ?? {}).flat()[0] ?? exception.message);
        } finally {
            setBusy(false);
        }
    }

    async function signOut() {
        try {
            await api.logout();
        } finally {
            await SecureStore.deleteItemAsync('athiera_erp_token');
            setToken(null);
            setAccount(null);
        }
    }

    return <ThemeContext.Provider value={themeValue}>
        <View style={[styles.safe, { backgroundColor: colors.page }, checkingSession && styles.center]}>
            <StatusBar barStyle={mode === 'dark' || !account ? 'light-content' : 'dark-content'} backgroundColor={account ? colors.header : colors.sidebar} />
            {checkingSession
                ? <ActivityIndicator color={colors.primary} />
                : account
                    ? <Shell account={account} api={api} onSignOut={signOut} />
                    : <LoginScreen api={api} onSignIn={signIn} busy={busy} error={error} />}
        </View>
    </ThemeContext.Provider>;
}

const styles = StyleSheet.create({
    safe: { flex: 1 },
    center: { alignItems: 'center', justifyContent: 'center' },
});
