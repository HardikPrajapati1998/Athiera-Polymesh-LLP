import React, { useCallback, useEffect, useState } from 'react';
import { ActivityIndicator, RefreshControl, ScrollView, StyleSheet, Text, View } from 'react-native';
import { Badge, Button, Card, EmptyState, Notice, PageHeading, Pager, RowsPerPage, SearchBox, Select, errorMessage } from '../components.js';
import { useStyles } from '../theme.js';

const moduleOf = (row) => row.subject_type?.split('\\').pop() ?? '-';

export default function AuditScreen({ api }) {
    const s = useStyles((c) => StyleSheet.create({
        container: { padding: 16, paddingBottom: 48, gap: 12 },
        name: { fontSize: 15, fontWeight: '700', color: c.text },
        sub: { fontSize: 13, color: c.textSecondary },
        meta: { fontSize: 12, color: c.muted },
        top: { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', gap: 8 },
    }));
    const [rows, setRows] = useState([]);
    const [page, setPage] = useState(1);
    const [lastPage, setLastPage] = useState(1);
    const [total, setTotal] = useState(0);
    const [perPage, setPerPage] = useState(25);
    const [search, setSearch] = useState('');
    const [actionFilter, setActionFilter] = useState('');
    const [moduleFilter, setModuleFilter] = useState('');
    const [actionOptions, setActionOptions] = useState([]);
    const [loading, setLoading] = useState(true);
    const [refreshing, setRefreshing] = useState(false);
    const [error, setError] = useState('');

    const load = useCallback(async () => {
        setLoading(true);
        try {
            const response = await api.request(`/api/v1/audit-logs?page=${page}&per_page=${perPage}${actionFilter ? `&action=${encodeURIComponent(actionFilter)}` : ''}`);
            setRows(response.data ?? []);
            setLastPage(response.meta?.last_page ?? 1);
            setTotal(response.meta?.total ?? (response.data ?? []).length);
            setActionOptions((current) => [...new Set([...current, ...(response.data ?? []).map((row) => row.action)])].sort());
            setError('');
        } catch (exception) {
            setError(errorMessage(exception));
        } finally {
            setLoading(false);
            setRefreshing(false);
        }
    }, [api, page, perPage, actionFilter]);

    useEffect(() => { load(); }, [load]);

    const moduleOptions = [...new Set(rows.map(moduleOf))].sort();
    const visibleRows = rows.filter((row) => `${row.action} ${row.actor?.name ?? ''} ${row.subject_type ?? ''} ${row.ip_address ?? ''}`.toLowerCase().includes(search.toLowerCase()) && (!moduleFilter || moduleOf(row) === moduleFilter));

    return <ScrollView contentContainerStyle={s.container} keyboardShouldPersistTaps="handled" refreshControl={<RefreshControl refreshing={refreshing} onRefresh={() => { setRefreshing(true); load(); }} />}>
        <PageHeading breadcrumb="Audit Log / List" title="Audit Log" description="Track important activities and changes in the ERP." />
        <SearchBox placeholder="Search by user, action or details" value={search} onChangeText={setSearch} />
        <Select placeholder="Module: All" value={moduleFilter} onChange={setModuleFilter} options={[{ value: '', label: 'Module: All' }, ...moduleOptions.map((item) => ({ value: item, label: item }))]} />
        <Select placeholder="Action: All" value={actionFilter} onChange={(value) => { setPage(1); setActionFilter(value); }} options={[{ value: '', label: 'Action: All' }, ...actionOptions.map((item) => ({ value: item, label: item }))]} />
        {search || actionFilter || moduleFilter ? <Button small variant="ghost" title="Reset filters" onPress={() => { setSearch(''); setActionFilter(''); setModuleFilter(''); setPage(1); }} /> : null}
        <RowsPerPage perPage={perPage} onPerPage={(size) => { setPage(1); setPerPage(size); }} />
        <Notice>{error}</Notice>
        {visibleRows.map((row) => <Card key={row.id} style={{ gap: 6 }}>
            <View style={s.top}><Badge tone={/delete|deactivate|remove|fail/i.test(row.action) ? 'danger' : /create|login|activate|assign/i.test(row.action) ? 'success' : 'brand'}>{String(row.action).toUpperCase()}</Badge><Text style={s.meta}>{row.ip_address ?? '-'}</Text></View>
            <Text style={s.name}>{row.actor?.name ?? 'System'}</Text>
            <Text style={s.sub}>{moduleOf(row)}</Text>
            <Text style={s.meta}>{new Date(row.occurred_at).toLocaleString()}</Text>
        </Card>)}
        {loading && !refreshing ? <ActivityIndicator style={{ margin: 16 }} /> : null}
        {!loading && visibleRows.length === 0 && !error ? <EmptyState title="No records found" description="Try a different search." /> : null}
        <Pager page={page} lastPage={lastPage} total={total} perPage={perPage} count={visibleRows.length} loading={loading} onPage={setPage} onPerPage={(size) => { setPage(1); setPerPage(size); }} />
    </ScrollView>;
}
