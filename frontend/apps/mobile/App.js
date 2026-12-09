import React, { useEffect, useMemo, useState } from 'react';
import { ActivityIndicator, SafeAreaView, ScrollView, StatusBar, StyleSheet, Text, TextInput, TouchableOpacity, View } from 'react-native';
import * as SecureStore from 'expo-secure-store';
import { createApiClient } from '../../packages/api-client/index.js';

const API_URL = process.env.EXPO_PUBLIC_API_URL ?? 'http://localhost:8000';

export default function App() {
    const [token, setToken] = useState(null);
    const [account, setAccount] = useState(null);
    const [email, setEmail] = useState('');
    const [password, setPassword] = useState('');
    const [error, setError] = useState('');
    const [busy, setBusy] = useState(false);
    const [checkingSession, setCheckingSession] = useState(true);
    const api = useMemo(() => createApiClient({ baseUrl: API_URL, getToken: () => token }), [token]);

    useEffect(() => {
        let mounted = true;

        async function restoreSession() {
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

    async function signIn() {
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
            setPassword('');
        } catch (exception) {
            setError(exception.message);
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

    if (checkingSession) return <SafeAreaView style={[styles.safe, styles.center]}><ActivityIndicator color="#4338ca" /></SafeAreaView>;

    return <SafeAreaView style={styles.safe}>
        <StatusBar barStyle="dark-content" backgroundColor="#f6f7fb" />
        {account ? <ScrollView contentContainerStyle={styles.content}>
            <View style={styles.topline}><View style={styles.brandMark}><Text style={styles.brandLetter}>A</Text></View><TouchableOpacity onPress={signOut}><Text style={styles.signOut}>Sign out</Text></TouchableOpacity></View>
            <Text style={styles.eyebrow}>ATHIERA POLYMESH LLP</Text>
            <Text style={styles.title}>Hello, {account.data.name.split(' ')[0]}</Text>
            <Text style={styles.muted}>Your ERP workspace is ready.</Text>
            <View style={styles.panel}><Text style={styles.panelTitle}>Your access</Text><Text style={styles.muted}>Permissions assigned to your account</Text><View style={styles.permissionList}>{(account.permissions ?? []).length ? account.permissions.slice(0, 12).map((permission) => <Text key={permission} style={styles.permission}>{permission}</Text>) : <Text style={styles.muted}>No permissions are assigned yet.</Text>}</View></View>
            <View style={styles.panel}><Text style={styles.panelTitle}>Modules</Text><Module title="ERP Core" subtitle="Users, roles and access" /><Module title="HRMS" subtitle="Coming online next" /></View>
        </ScrollView> : <View style={styles.loginWrap}>
            <View style={styles.brandMark}><Text style={styles.brandLetter}>A</Text></View>
            <Text style={styles.eyebrow}>ATHIERA POLYMESH LLP</Text>
            <Text style={styles.title}>Sign in</Text>
            <Text style={styles.muted}>Use your ERP account to continue.</Text>
            <TextInput autoCapitalize="none" autoComplete="email" keyboardType="email-address" placeholder="Email address" placeholderTextColor="#8992a5" style={styles.input} value={email} onChangeText={setEmail} />
            <TextInput autoComplete="password" secureTextEntry placeholder="Password" placeholderTextColor="#8992a5" style={styles.input} value={password} onChangeText={setPassword} />
            {error ? <Text accessibilityRole="alert" style={styles.error}>{error}</Text> : null}
            <TouchableOpacity disabled={busy || !email || !password} onPress={signIn} style={[styles.button, (busy || !email || !password) && styles.disabled]}>{busy ? <ActivityIndicator color="#fff" /> : <Text style={styles.buttonText}>Continue securely</Text>}</TouchableOpacity>
            <Text style={styles.footnote}>Secure access powered by ERP Core</Text>
        </View>}
    </SafeAreaView>;
}

function Module({ title, subtitle }) {
    return <View style={styles.moduleRow}><View style={styles.moduleIcon}><Text style={styles.moduleIconText}>{title === 'HRMS' ? '?' : '?'}</Text></View><View style={styles.moduleCopy}><Text style={styles.moduleTitle}>{title}</Text><Text style={styles.muted}>{subtitle}</Text></View><Text style={styles.arrow}>›</Text></View>;
}

const styles = StyleSheet.create({
    safe: { flex: 1, backgroundColor: '#f6f7fb' },
    center: { alignItems: 'center', justifyContent: 'center' },
    content: { padding: 24, paddingTop: 18, gap: 20 },
    loginWrap: { flex: 1, justifyContent: 'center', padding: 28 },
    topline: { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', marginBottom: 18 },
    brandMark: { width: 48, height: 48, borderRadius: 16, backgroundColor: '#4338ca', alignItems: 'center', justifyContent: 'center', marginBottom: 20 },
    brandLetter: { color: '#fff', fontSize: 20, fontWeight: '800' },
    eyebrow: { color: '#4f46e5', fontSize: 11, fontWeight: '800', letterSpacing: 1.7, marginBottom: 10 },
    title: { color: '#111827', fontSize: 31, fontWeight: '750', letterSpacing: -0.7, marginBottom: 8 },
    muted: { color: '#667085', fontSize: 14, lineHeight: 21 },
    input: { height: 54, borderWidth: 1, borderColor: '#e0e4ec', borderRadius: 14, backgroundColor: '#fff', paddingHorizontal: 16, color: '#111827', marginTop: 15, fontSize: 15 },
    button: { height: 54, borderRadius: 14, backgroundColor: '#4338ca', alignItems: 'center', justifyContent: 'center', marginTop: 18 },
    disabled: { opacity: 0.55 },
    buttonText: { color: '#fff', fontSize: 15, fontWeight: '700' },
    error: { marginTop: 12, color: '#be123c', backgroundColor: '#fff1f2', borderRadius: 12, padding: 12, overflow: 'hidden' },
    footnote: { textAlign: 'center', color: '#98a2b3', marginTop: 20, fontSize: 12 },
    panel: { backgroundColor: '#fff', borderRadius: 20, borderWidth: 1, borderColor: '#e7eaf0', padding: 19 },
    panelTitle: { fontSize: 17, fontWeight: '700', color: '#111827', marginBottom: 5 },
    permissionList: { flexDirection: 'row', flexWrap: 'wrap', gap: 8, marginTop: 16 },
    permission: { fontSize: 11, color: '#475467', backgroundColor: '#f2f4f7', borderRadius: 8, overflow: 'hidden', paddingHorizontal: 9, paddingVertical: 7 },
    moduleRow: { flexDirection: 'row', alignItems: 'center', paddingVertical: 15, borderBottomWidth: 1, borderBottomColor: '#f0f1f4' },
    moduleIcon: { width: 38, height: 38, alignItems: 'center', justifyContent: 'center', borderRadius: 12, backgroundColor: '#eef2ff', marginRight: 12 },
    moduleIconText: { color: '#4338ca', fontSize: 18 },
    moduleCopy: { flex: 1, gap: 2 },
    moduleTitle: { color: '#1d2939', fontSize: 14, fontWeight: '650' },
    arrow: { color: '#98a2b3', fontSize: 25 },
    signOut: { color: '#4f46e5', fontWeight: '600', padding: 10 },
});

