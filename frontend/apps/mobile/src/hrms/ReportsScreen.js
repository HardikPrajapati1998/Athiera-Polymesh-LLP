import React, { useEffect, useState } from 'react';
import { ActivityIndicator, Text, View } from 'react-native';
import { Button, Card, DateField, EmptyState, Field, Notice, Pager, Select, errorMessage } from '../components.js';
import { useTheme } from '../theme.js';
import { HRMS, KeyValues, Page, Section, dash, label, query } from './kit.js';

const FILTER_FIELDS = { from: ['From', 'date'], to: ['To', 'date'], month: ['Month', 'month'], period: ['Pay period', 'month'], year: ['Year', 'number'], days: ['Within (days)', 'number'] };
const GROUPS = ['department', 'branch', 'designation', 'company'];

export default function ReportsScreen({ api }) {
    const { colors } = useTheme();
    const [catalog, setCatalog] = useState([]);
    const [key, setKey] = useState('');
    const [filters, setFilters] = useState({});
    const [report, setReport] = useState(null);
    const [meta, setMeta] = useState(null);
    const [page, setPage] = useState(1);
    const [loading, setLoading] = useState(false);
    const [error, setError] = useState('');
    const current = catalog.find((item) => item.key === key);

    useEffect(() => { api.request(`${HRMS}/reports`).then((response) => { setCatalog(response.data); setKey(response.data[0]?.key ?? ''); }).catch((exception) => setError(errorMessage(exception))); }, [api]);
    useEffect(() => { setReport(null); setFilters({}); }, [key]);

    async function run(nextPage = 1) {
        setLoading(true);
        try {
            const response = await api.request(`${HRMS}/reports/${key}?${query({ ...filters, page: nextPage, per_page: 20 })}`);
            setReport(response.data);
            setMeta(response.meta);
            setPage(nextPage);
            setError('');
        } catch (exception) { setReport(null); setError(errorMessage(exception)); } finally { setLoading(false); }
    }

    return <Page title="HR Reports" breadcrumb="HRMS / Reports" description="Reports cover only the employees you are allowed to see. Export to Excel or CSV from the web app.">
        <Notice>{error}</Notice>
        <Select label="Report" value={key} options={catalog.map((item) => ({ value: item.key, label: item.title }))} onChange={setKey} />
        {current ? <Text style={{ color: colors.muted, fontSize: 13 }}>{current.description}</Text> : null}
        {(current?.filters ?? []).map((name) => (name === 'group_by'
            ? <Select key={name} label="Group by" value={filters[name] ?? 'department'} options={GROUPS.map((value) => ({ value, label: label(value) }))} onChange={(value) => setFilters({ ...filters, [name]: value })} />
            : FILTER_FIELDS[name] && ['date', 'month'].includes(FILTER_FIELDS[name][1]) ? <DateField key={name} label={FILTER_FIELDS[name][0]} mode={FILTER_FIELDS[name][1]} value={String(filters[name] ?? '')} onChange={(value) => setFilters({ ...filters, [name]: value })} />
            : FILTER_FIELDS[name] ? <Field key={name} label={FILTER_FIELDS[name][0]} value={String(filters[name] ?? '')} keyboardType={FILTER_FIELDS[name][1] === 'number' ? 'number-pad' : 'default'} onChangeText={(value) => setFilters({ ...filters, [name]: value })} /> : null))}
        <Button title="Run report" busy={loading} onPress={() => run(1)} disabled={!key} />
        {loading ? <ActivityIndicator /> : null}
        {report && !loading ? <>
            <Section title="Summary"><KeyValues rows={Object.entries(report.summary ?? {}).map(([name, value]) => [label(name), dash(value)])} /></Section>
            {report.rows.length ? report.rows.map((row, index) => <Card key={index} style={{ gap: 4 }}>{report.columns.map((column, position) => <View key={column.key} style={{ flexDirection: 'row', justifyContent: 'space-between', gap: 10 }}>
                <Text style={{ color: colors.muted, fontSize: 12, flexShrink: 0, maxWidth: '40%' }}>{column.label}</Text><Text style={{ color: colors.text, fontSize: 13, fontWeight: position === 0 ? '700' : '500', flex: 1, textAlign: 'right' }}>{dash(row[column.key])}</Text></View>)}</Card>)
                : <EmptyState title="No data" description="Nothing matches these filters." />}
            {meta ? <Pager page={page} lastPage={meta.last_page ?? 1} total={meta.total ?? report.rows.length} perPage={20} count={report.rows.length} loading={loading} onPage={run} /> : null}
        </> : null}
    </Page>;
}
