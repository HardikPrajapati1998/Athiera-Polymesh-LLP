import React, { useCallback, useEffect, useState } from 'react';
import { ActivityIndicator, Text, View } from 'react-native';
import { Button, Check, Field, Notice, errorMessage } from '../components.js';
import { useTheme } from '../theme.js';
import { HRMS, Page, Section, Tabs, call } from './kit.js';

export default function HrmsSettingsScreen({ api, permissions }) {
    const { colors } = useTheme();
    const canManage = permissions.includes('hrms.settings.manage');
    const [data, setData] = useState(null);
    const [values, setValues] = useState({});
    const [templates, setTemplates] = useState({});
    const [sequences, setSequences] = useState({});
    const [tab, setTab] = useState('Policy');
    const [error, setError] = useState('');
    const [notice, setNotice] = useState('');
    const [busy, setBusy] = useState(false);

    const load = useCallback(() => api.request(`${HRMS}/settings`).then((response) => {
        setData(response.data);
        setValues(Object.fromEntries(response.data.settings.map((item) => [item.key, item.value])));
        setTemplates(Object.fromEntries(response.data.templates.map((item) => [item.type, { ...item.current }])));
        setSequences(Object.fromEntries(response.data.sequences.map((item) => [item.key, { prefix: item.prefix, padding: String(item.padding), next_number: String(item.next_number) }])));
    }).catch((exception) => setError(errorMessage(exception))), [api]);
    useEffect(() => { load(); }, [load]);

    async function save(request, success) {
        setBusy(true); setError(''); setNotice('');
        try { await request(); setNotice(success); await load(); } catch (exception) { setError(errorMessage(exception)); } finally { setBusy(false); }
    }

    if (!data) return <Page title="HRMS Settings" breadcrumb="HRMS / Settings">{error ? <Notice>{error}</Notice> : <ActivityIndicator style={{ margin: 24 }} />}</Page>;

    return <Page title="HRMS Settings" breadcrumb={`HRMS / Settings / ${tab}`} description="Policy values, ID formats and notification wording.">
        <Tabs tabs={['Policy', 'Numbers', 'Notifications']} value={tab} onChange={setTab} />
        <Notice>{error}</Notice>
        <Notice tone="success">{notice}</Notice>
        {tab === 'Policy' ? <Section title="Policy values">
            {data.settings.map((item) => item.type === 'boolean'
                ? <Check key={item.key} checked={Boolean(values[item.key])} disabled={!canManage} onChange={(value) => setValues({ ...values, [item.key]: value })} label={`${item.group}: ${item.label}`} />
                : <View key={item.key}><Field label={`${item.group}: ${item.label}`} editable={canManage} keyboardType="number-pad" value={String(values[item.key] ?? '')} onChangeText={(value) => setValues({ ...values, [item.key]: value === '' ? '' : Number(value) })} /><Text style={{ color: colors.muted, fontSize: 12, marginTop: 4 }}>{item.help}</Text></View>)}
            {canManage ? <Button title="Save settings" busy={busy} onPress={() => save(() => call(api, 'settings', 'PUT', { values }), 'Settings saved.')} /> : null}
        </Section> : null}
        {tab === 'Numbers' ? data.sequences.map((item) => <Section key={item.key} title={item.label}>
            <Text style={{ color: colors.muted, fontSize: 12 }}>Next: {item.example}. The next number can be raised but never lowered.</Text>
            <Field label="Prefix" editable={canManage} maxLength={10} value={sequences[item.key]?.prefix ?? ''} onChangeText={(value) => setSequences({ ...sequences, [item.key]: { ...sequences[item.key], prefix: value } })} />
            <Field label="Digits" editable={canManage} keyboardType="number-pad" value={sequences[item.key]?.padding ?? ''} onChangeText={(value) => setSequences({ ...sequences, [item.key]: { ...sequences[item.key], padding: value } })} />
            <Field label="Next number" editable={canManage} keyboardType="number-pad" value={sequences[item.key]?.next_number ?? ''} onChangeText={(value) => setSequences({ ...sequences, [item.key]: { ...sequences[item.key], next_number: value } })} />
            {canManage ? <Button title="Save" variant="secondary" busy={busy} onPress={() => save(() => call(api, `settings/sequences/${item.key}`, 'PUT', { prefix: sequences[item.key].prefix, padding: Number(sequences[item.key].padding), next_number: Number(sequences[item.key].next_number) }), 'Number sequence saved.')} /> : null}
        </Section>) : null}
        {tab === 'Notifications' ? <>
            {data.templates.map((item) => <Section key={item.type} title={item.label}>
                <Text style={{ color: colors.muted, fontSize: 12 }}>{item.placeholders.map((name) => `{${name}}`).join(' ')}</Text>
                <Field label="Title" editable={canManage} maxLength={150} value={templates[item.type]?.title ?? ''} onChangeText={(value) => setTemplates({ ...templates, [item.type]: { ...templates[item.type], title: value } })} />
                <Field label="Message" editable={canManage} maxLength={500} multiline value={templates[item.type]?.message ?? ''} onChangeText={(value) => setTemplates({ ...templates, [item.type]: { ...templates[item.type], message: value } })} />
            </Section>)}
            {canManage ? <Button title="Save wording" busy={busy} onPress={() => save(() => call(api, 'settings', 'PUT', { templates }), 'Notification wording saved.')} /> : null}
        </> : null}
    </Page>;
}
