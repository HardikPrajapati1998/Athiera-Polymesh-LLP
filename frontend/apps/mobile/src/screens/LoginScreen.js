import React, { useState } from 'react';
import { ImageBackground, Image, KeyboardAvoidingView, Platform, ScrollView, StyleSheet, Text, TouchableOpacity, View } from 'react-native';
import { Button, Field, Notice } from '../components.js';
import { useStyles, useTheme } from '../theme.js';

export default function LoginScreen({ api, onSignIn, busy, error }) {
    const { colors, mode, toggleMode, brand } = useTheme();
    const styles = useStyles(makeStyles);
    const [view, setView] = useState('login');
    const [email, setEmail] = useState('');
    const [password, setPassword] = useState('');
    const [showPassword, setShowPassword] = useState(false);
    const [localBusy, setLocalBusy] = useState(false);
    const [notice, setNotice] = useState('');
    const [localError, setLocalError] = useState('');

    async function sendResetLink() {
        setLocalBusy(true);
        setNotice('');
        setLocalError('');
        try {
            const result = await api.request('/api/v1/auth/password/forgot', { method: 'POST', body: JSON.stringify({ email }) });
            setNotice(result?.message ?? 'If the account exists, a reset link has been sent.');
        } catch (exception) {
            setLocalError(Object.values(exception.errors ?? {}).flat()[0] ?? exception.message);
        } finally {
            setLocalBusy(false);
        }
    }

    const login = view === 'login';
    const shownError = login ? error : localError;
    return <KeyboardAvoidingView style={{ flex: 1, backgroundColor: colors.page }} behavior={Platform.OS === 'ios' ? 'padding' : undefined}>
        <ScrollView keyboardShouldPersistTaps="handled" contentContainerStyle={{ flexGrow: 1 }}>
            <ImageBackground source={require('../../assets/login-facility.png')} resizeMode="cover" style={styles.hero}>
                <View style={styles.overlay} />
                <View style={styles.brandRow}>
                    {brand.logo ? <Image source={{ uri: brand.logo }} style={{ width: 170, height: 44 }} resizeMode="contain" /> : <>
                        <Image source={require('../../assets/logo-icon.png')} style={styles.heroLogo} />
                        <View><Text style={styles.brandName}>Athiera</Text><Text style={styles.brandSub}>POLYMESH LLP</Text></View>
                    </>}
                    <View style={styles.erpPill}><Text style={styles.erpPillText}>ERP</Text></View>
                </View>
                <Text style={styles.heroTitle}>Enterprise Resource Planning (ERP)</Text>
                <Text style={styles.heroCopy}>Integrated business management for Athiera Polymesh LLP</Text>
            </ImageBackground>
            <View style={styles.card}>
                <TouchableOpacity accessibilityLabel={`Switch to ${mode === 'dark' ? 'light' : 'dark'} mode`} onPress={toggleMode} style={styles.modeToggle}><Text style={{ fontSize: 16 }}>{mode === 'dark' ? '☀️' : '🌙'}</Text></TouchableOpacity>
                <Text style={styles.title}>{login ? 'Sign In to ERP' : 'Reset your password'}</Text>
                <Text style={styles.subtitle}>{login ? 'Access your Athiera Polymesh LLP account' : 'Enter your work email and we will send a reset link if the account exists.'}</Text>
                <Field label="Email *" autoCapitalize="none" autoComplete="email" keyboardType="email-address" placeholder="Enter your email" value={email} onChangeText={setEmail} style={{ marginTop: 22 }} />
                {login ? <View style={{ marginTop: 14 }}>
                    <Field label="Password *" autoComplete="password" secureTextEntry={!showPassword} placeholder="Enter password" value={password} onChangeText={setPassword} />
                    <TouchableOpacity accessibilityLabel={showPassword ? 'Hide password' : 'Show password'} onPress={() => setShowPassword((value) => !value)} style={styles.eye}><Text style={{ fontSize: 18 }}>{showPassword ? '🙈' : '👁️'}</Text></TouchableOpacity>
                </View> : null}
                {shownError ? <View style={{ marginTop: 14 }}><Notice>{shownError}</Notice></View> : null}
                {notice ? <View style={{ marginTop: 14 }}><Notice tone="success">{notice}</Notice></View> : null}
                {login
                    ? <Button title="Sign In  →" busy={busy} disabled={!email || !password} onPress={() => onSignIn(email, password, () => setPassword(''))} style={{ marginTop: 20 }} />
                    : <Button title="Send reset link" busy={localBusy} disabled={!email} onPress={sendResetLink} style={{ marginTop: 20 }} />}
                <TouchableOpacity onPress={() => { setView(login ? 'forgot' : 'login'); setNotice(''); setLocalError(''); }} style={{ alignSelf: 'center', padding: 14 }}>
                    <Text style={styles.link}>{login ? 'Forgot password?' : 'Back to sign in'}</Text>
                </TouchableOpacity>
                <Text style={styles.footnote}>Protected by ERP Core authentication</Text>
            </View>
        </ScrollView>
    </KeyboardAvoidingView>;
}

const makeStyles = (colors) => StyleSheet.create({
    hero: { paddingHorizontal: 24, paddingTop: 56, paddingBottom: 72, backgroundColor: colors.sidebar },
    overlay: { ...StyleSheet.absoluteFillObject, backgroundColor: 'rgba(7, 38, 100, 0.72)' },
    brandRow: { flexDirection: 'row', alignItems: 'center', gap: 12, marginBottom: 26 },
    heroLogo: { width: 44, height: 44, resizeMode: 'contain' },
    brandName: { color: '#fff', fontSize: 22, fontWeight: '800' },
    brandSub: { color: '#BBD3FF', fontSize: 10, fontWeight: '700', letterSpacing: 2 },
    erpPill: { backgroundColor: colors.primary, borderRadius: 8, paddingHorizontal: 10, paddingVertical: 4, marginLeft: 6 },
    erpPillText: { color: '#fff', fontWeight: '800', fontSize: 13 },
    heroTitle: { color: '#fff', fontSize: 28, fontWeight: '800', lineHeight: 34, letterSpacing: -0.5 },
    heroCopy: { color: '#DCE9FF', fontSize: 14, marginTop: 10, lineHeight: 20 },
    card: { marginTop: -40, marginHorizontal: 16, marginBottom: 24, backgroundColor: colors.surface, borderRadius: 28, padding: 22, shadowColor: '#1F467B', shadowOpacity: 0.12, shadowRadius: 24, shadowOffset: { width: 0, height: 12 }, elevation: 6 },
    title: { fontSize: 26, fontWeight: '800', color: colors.text, textAlign: 'center', letterSpacing: -0.5 },
    subtitle: { color: colors.muted, textAlign: 'center', marginTop: 6, fontSize: 14, lineHeight: 20 },
    modeToggle: { position: 'absolute', right: 14, top: 12, width: 36, height: 36, alignItems: 'center', justifyContent: 'center', zIndex: 2 },
    eye: { position: 'absolute', right: 6, bottom: 4, height: 44, width: 44, alignItems: 'center', justifyContent: 'center' },
    link: { color: colors.primary, fontWeight: '700', fontSize: 14 },
    footnote: { textAlign: 'center', color: '#98A2B3', fontSize: 12, marginTop: 4 },
});
