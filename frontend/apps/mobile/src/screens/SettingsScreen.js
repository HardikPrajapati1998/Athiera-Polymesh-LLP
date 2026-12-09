import React, { useEffect, useRef, useState } from 'react';
import { ActivityIndicator, Image, ScrollView, StyleSheet, Text, TouchableOpacity, View } from 'react-native';
import { defaultTheme, normalizeTheme } from '../../../../packages/brand/theme.js';
import { Button, Card, Field, Notice, PageHeading, Segmented, Select, ToggleRow, errorMessage } from '../components.js';
import { pickBrandImage } from '../imageUpload.js';
import { useStyles, useTheme } from '../theme.js';

const tabs = ['General', 'Theme & Branding', 'Email (SMTP)', 'Security', 'System'];
const colorFields = [['primary', 'Primary'], ['secondary', 'Secondary'], ['accent', 'Accent'], ['sidebar', 'Sidebar'], ['header', 'Header'], ['page', 'Page background'], ['surface', 'Card surface'], ['text', 'Primary text'], ['muted', 'Secondary text'], ['border', 'Border']];
const presets = [
    { name: 'Ocean Blue', primary: '#075DF5', secondary: '#173F78', accent: '#20A9E8', sidebar: '#071B38' },
    { name: 'Emerald', primary: '#059669', secondary: '#065F46', accent: '#34D399', sidebar: '#052E2B' },
    { name: 'Violet', primary: '#7C3AED', secondary: '#4C1D95', accent: '#A78BFA', sidebar: '#1E1146' },
    { name: 'Rose', primary: '#E11D48', secondary: '#881337', accent: '#FB7185', sidebar: '#3B0A1C' },
    { name: 'Amber', primary: '#D97706', secondary: '#78350F', accent: '#FBBF24', sidebar: '#2A1A05' },
    { name: 'Slate', primary: '#334155', secondary: '#0F172A', accent: '#64748B', sidebar: '#0F172A' },
];
const infoText = {
    'Email (SMTP)': ['Mail delivery is controlled by the server environment to protect credentials.', 'SMTP host, port and credentials are configured in the deployment environment.'],
    Security: ['Authentication and access rules are managed by ERP Core policies.', 'Password policy, active sessions and login throttling are enforced by the authentication service.'],
    System: ['Application services and maintenance are managed by your system administrator.', 'The access registry and audit log are available in their workspace sections.'],
};

export default function SettingsScreen({ api, permissions }) {
    const canManage = permissions.includes('core.settings.manage');
    const { colors, theme, brand, mode, toggleMode, saveTheme, saveBrand, previewTheme } = useTheme();
    const s = useStyles((c) => StyleSheet.create({
        container: { padding: 16, paddingBottom: 48, gap: 12 },
        section: { fontSize: 17, fontWeight: '800', color: c.text },
        muted: { color: c.muted, fontSize: 13, lineHeight: 19 },
        swatch: { width: 34, height: 34, borderRadius: 10, borderWidth: 1, borderColor: c.border },
        presetRow: { flexDirection: 'row', alignItems: 'center', gap: 8, borderWidth: 1, borderRadius: 12, paddingHorizontal: 10, paddingVertical: 8, backgroundColor: c.surface },
        presetText: { color: c.text, fontWeight: '700', fontSize: 13 },
        dot: { width: 14, height: 14, borderRadius: 7, marginRight: -4, borderWidth: 1, borderColor: '#fff' },
        logoBox: { borderRadius: 14, padding: 14, alignItems: 'flex-start' },
        info: { backgroundColor: c.primarySubtle, borderRadius: 12, padding: 14 },
        uploadRow: { flexDirection: 'row', alignItems: 'center', gap: 12, borderWidth: 1, borderStyle: 'dashed', borderColor: c.border, borderRadius: 14, padding: 12 },
        uploadPreview: { width: 110, height: 64, borderRadius: 10, alignItems: 'center', justifyContent: 'center', overflow: 'hidden' },
        uploadLabel: { color: c.text, fontWeight: '700', fontSize: 14 },
    }));
    const [tab, setTab] = useState('General');
    const [rows, setRows] = useState([]);
    const [loading, setLoading] = useState(true);
    const [general, setGeneral] = useState({ appName: 'Athiera ERP', companyName: 'Athiera Polymesh LLP', timezone: 'Asia/Kolkata', dateFormat: 'DD MMM YYYY', allowRegistration: false, auditLogging: true });
    const [draft, setDraft] = useState(theme);
    const [brandDraft, setBrandDraft] = useState(brand);
    const [saving, setSaving] = useState(false);
    const [picking, setPicking] = useState('');
    const [notice, setNotice] = useState('');
    const [error, setError] = useState('');
    const savedTheme = useRef(theme);
    savedTheme.current = theme;

    useEffect(() => {
        let current = true;
        api.request('/api/v1/settings?per_page=100')
            .then((response) => {
                if (!current) return;
                const list = response.data?.data ?? response.data ?? [];
                setRows(list);
                const values = Object.fromEntries(list.map((row) => [row.key, row.value]));
                setGeneral({
                    appName: values['app.name'] ?? 'Athiera ERP',
                    companyName: values['company.name'] ?? 'Athiera Polymesh LLP',
                    timezone: values['app.timezone'] ?? 'Asia/Kolkata',
                    dateFormat: values['app.date_format'] ?? 'DD MMM YYYY',
                    allowRegistration: values['app.allow_registration'] === '1' || values['app.allow_registration'] === 'true',
                    auditLogging: values['app.audit_logging'] !== '0' && values['app.audit_logging'] !== 'false',
                });
            })
            .catch((exception) => { if (current) setError(errorMessage(exception)); })
            .finally(() => { if (current) setLoading(false); });
        return () => { current = false; };
    }, [api]);

    useEffect(() => { setDraft(theme); }, [theme]);
    useEffect(() => { setBrandDraft(brand); }, [brand]);
    useEffect(() => { previewTheme(draft === theme ? null : draft); }, [draft]);
    useEffect(() => () => previewTheme(null), []);

    async function saveGeneral() {
        setSaving(true);
        setNotice('');
        setError('');
        try {
            const values = [
                ['app.name', general.appName, 'string'],
                ['company.name', general.companyName, 'string'],
                ['app.timezone', general.timezone, 'string'],
                ['app.date_format', general.dateFormat, 'string'],
                ['app.allow_registration', general.allowRegistration ? '1' : '0', 'boolean'],
                ['app.audit_logging', general.auditLogging ? '1' : '0', 'boolean'],
            ];
            await Promise.all(values.map(([key, value, value_type]) => api.request(`/api/v1/settings/${encodeURIComponent(key)}`, { method: 'PUT', body: JSON.stringify({ key, value, value_type, is_encrypted: false, is_public: false }) })));
            setNotice('General settings saved.');
        } catch (exception) {
            setError(errorMessage(exception));
        } finally {
            setSaving(false);
        }
    }

    async function submitTheme() {
        setSaving(true);
        setNotice('');
        setError('');
        try {
            await saveTheme(normalizeTheme(draft));
            setNotice('Theme settings saved for the ERP workspace.');
        } catch (exception) {
            setError(errorMessage(exception));
        } finally {
            setSaving(false);
        }
    }

    async function chooseImage(field) {
        setNotice('');
        setError('');
        setPicking(field);
        try {
            const dataUri = await pickBrandImage(field);
            if (dataUri) setBrandDraft((current) => ({ ...current, [field]: dataUri }));
        } catch (exception) {
            setError(exception.message || 'The image could not be read.');
        } finally {
            setPicking('');
        }
    }

    async function submitBrand() {
        setSaving(true);
        setNotice('');
        setError('');
        try {
            await saveBrand(brandDraft);
            setNotice('Branding assets saved for users who can view ERP settings.');
        } catch (exception) {
            setError(errorMessage(exception));
        } finally {
            setSaving(false);
        }
    }

    const setColor = (key, value) => setDraft((current) => ({ ...current, [key]: value.startsWith('#') ? value.toUpperCase() : `#${value.toUpperCase()}` }));
    const validHex = (value) => /^#[0-9a-f]{6}$/i.test(value);

    return <ScrollView contentContainerStyle={s.container} keyboardShouldPersistTaps="handled">
        <PageHeading breadcrumb="Settings / List" title="Settings" description="Configure your ERP workspace." />
        <ScrollView horizontal showsHorizontalScrollIndicator={false}><Segmented value={tab} onChange={setTab} options={tabs.map((item) => ({ value: item, label: item }))} /></ScrollView>
        {loading ? <ActivityIndicator style={{ margin: 16 }} /> : null}
        <Notice tone="success">{notice}</Notice>
        <Notice>{error}</Notice>

        {tab === 'General' && !loading ? <Card style={{ gap: 14 }}>
            <Text style={s.section}>General settings</Text>
            <Text style={s.muted}>Configure the identity and display preferences for your ERP workspace.</Text>
            <Field label="Application name" editable={canManage} value={general.appName} onChangeText={(value) => setGeneral((current) => ({ ...current, appName: value }))} />
            <Field label="Company name" editable={canManage} value={general.companyName} onChangeText={(value) => setGeneral((current) => ({ ...current, companyName: value }))} />
            <Select label="Default time zone" disabled={!canManage} value={general.timezone} onChange={(value) => setGeneral((current) => ({ ...current, timezone: value }))} options={[{ value: 'Asia/Kolkata', label: '(GMT+05:30) India Standard Time' }, { value: 'UTC', label: '(GMT+00:00) Coordinated Universal Time' }, { value: 'America/New_York', label: '(GMT-05:00) Eastern Time' }]} />
            <Select label="Date format" disabled={!canManage} value={general.dateFormat} onChange={(value) => setGeneral((current) => ({ ...current, dateFormat: value }))} options={['DD MMM YYYY', 'DD/MM/YYYY', 'MM/DD/YYYY', 'YYYY-MM-DD'].map((value) => ({ value, label: value }))} />
            <ToggleRow label="Allow user registration" disabled={!canManage} value={general.allowRegistration} onChange={(value) => setGeneral((current) => ({ ...current, allowRegistration: value }))} />
            <ToggleRow label="Enable audit logging" disabled={!canManage} value={general.auditLogging} onChange={(value) => setGeneral((current) => ({ ...current, auditLogging: value }))} />
            {canManage ? <Button title="Save settings" busy={saving} onPress={saveGeneral} /> : null}
        </Card> : null}

        {tab === 'Theme & Branding' ? <>
            <Card style={{ gap: 14 }}>
                <Text style={s.section}>Appearance and theme</Text>
                <Text style={s.muted}>One theme controls the dashboard, forms, tables and navigation. Colors preview live while you edit; nothing is saved until you press Save theme.</Text>
                <Button variant="secondary" title={mode === 'dark' ? 'Use light mode' : 'Use dark mode'} onPress={toggleMode} />
                <Text style={[s.section, { fontSize: 14 }]}>Color presets</Text>
                <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: 8 }}>{presets.map((preset) => <TouchableOpacity key={preset.name} disabled={!canManage} onPress={() => setDraft((current) => ({ ...current, primary: preset.primary, secondary: preset.secondary, accent: preset.accent, sidebar: preset.sidebar }))} style={[s.presetRow, { borderColor: draft.primary === preset.primary ? colors.primary : colors.border, opacity: canManage ? 1 : 0.5 }]}>
                    <View style={{ flexDirection: 'row', paddingRight: 4 }}>{[preset.sidebar, preset.primary, preset.accent].map((color) => <View key={color} style={[s.dot, { backgroundColor: color }]} />)}</View>
                    <Text style={s.presetText}>{preset.name}</Text>
                </TouchableOpacity>)}</View>
                {colorFields.map(([key, label]) => <View key={key} style={{ flexDirection: 'row', alignItems: 'flex-end', gap: 10 }}>
                    <View style={[s.swatch, { backgroundColor: validHex(draft[key]) ? draft[key] : 'transparent', marginBottom: 8 }]} />
                    <Field style={{ flex: 1 }} label={label} editable={canManage} autoCapitalize="characters" maxLength={7} value={draft[key]} error={validHex(draft[key]) ? '' : 'Use a 6-digit hex color, e.g. #075DF5'} onChangeText={(value) => setColor(key, value)} />
                </View>)}
                <Select label="Corner radius" disabled={!canManage} value={draft.radius} onChange={(value) => setDraft((current) => ({ ...current, radius: value }))} options={['10px', '12px', '14px', '16px', '18px', '20px'].map((value) => ({ value, label: value }))} />
                {canManage ? <View style={{ gap: 10 }}>
                    <Button title="Save theme" busy={saving} disabled={!colorFields.every(([key]) => validHex(draft[key]))} onPress={submitTheme} />
                    <Button variant="secondary" title="Restore defaults" onPress={() => setDraft(defaultTheme)} />
                </View> : <Text style={s.muted}>Theme changes are restricted to users with the ERP settings management permission.</Text>}
            </Card>
            <Card style={{ gap: 12 }}>
                <Text style={s.section}>Company branding</Text>
                <Text style={s.muted}>Upload optimized raster versions for the signed-in workspace. PNG, JPEG or WebP, max 3 MB.</Text>
                {[['logo', 'Company logo'], ['favicon', 'Favicon']].map(([field, label]) => <View key={field} style={s.uploadRow}>
                    <View style={[s.uploadPreview, { backgroundColor: field === 'logo' ? colors.sidebar : colors.surfaceMuted }]}>
                        {brandDraft[field] ? <Image source={{ uri: brandDraft[field] }} style={{ height: 44, width: 150 }} resizeMode="contain" /> : <Image source={require('../../assets/logo-icon.png')} style={{ height: 44, width: 44 }} resizeMode="contain" />}
                    </View>
                    <View style={{ flex: 1, gap: 6 }}>
                        <Text style={s.uploadLabel}>{label}</Text>
                        <Button small variant="secondary" title={picking === field ? 'Reading…' : 'Choose image'} disabled={!canManage || Boolean(picking)} onPress={() => chooseImage(field)} />
                    </View>
                </View>)}
                {canManage ? <View style={{ gap: 10 }}>
                    <Button title="Save branding" busy={saving} onPress={submitBrand} />
                    <Button variant="secondary" title="Use default logo" onPress={() => setBrandDraft({ logo: null, favicon: null })} />
                </View> : null}
            </Card>
        </> : null}

        {infoText[tab] ? <Card style={{ gap: 10 }}>
            <Text style={s.section}>{tab}</Text>
            <Text style={s.muted}>{infoText[tab][0]}</Text>
            <View style={s.info}><Text style={{ color: colors.primary, fontSize: 13 }}>{infoText[tab][1]}</Text></View>
        </Card> : null}
    </ScrollView>;
}
