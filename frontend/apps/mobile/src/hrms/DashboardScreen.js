import React, { useCallback, useEffect, useState } from 'react';
import { ActivityIndicator, Text, TouchableOpacity, View } from 'react-native';
import { Notice, errorMessage } from '../components.js';
import { useTheme } from '../theme.js';
import { HRMS, KeyValues, Page, Section, Stat, dash, formatTime, label } from './kit.js';

const APPROVAL_SCREENS = { leave: 'HRMS Leave', expenses: 'HRMS Expenses', attendance: 'HRMS Attendance', shifts: 'HRMS Shifts', requisitions: 'HRMS Recruitment', separations: 'HRMS Separation', documents: 'HRMS Documents' };

function Bars({ rows }) {
    const { colors } = useTheme();
    const max = Math.max(1, ...rows.map((row) => row.value));
    if (!rows.length) return <Text style={{ color: colors.muted }}>No data yet.</Text>;
    return <View style={{ gap: 8 }}>{rows.map((row) => <View key={row.name}>
        <View style={{ flexDirection: 'row', justifyContent: 'space-between' }}><Text style={{ color: colors.text, fontSize: 13 }}>{row.name}</Text><Text style={{ color: colors.textSecondary, fontSize: 13, fontWeight: '700' }}>{row.value}</Text></View>
        <View style={{ height: 6, borderRadius: 3, backgroundColor: colors.surfaceMuted, marginTop: 4 }}><View style={{ height: 6, borderRadius: 3, width: `${(row.value / max) * 100}%`, backgroundColor: colors.primary }} /></View>
    </View>)}</View>;
}

function People({ rows, suffix }) {
    const { colors } = useTheme();
    if (!rows.length) return <Text style={{ color: colors.muted }}>Nothing in the next 30 days.</Text>;
    return <KeyValues rows={rows.map((row) => [row.full_name, `${row.date}${row.in_days === 0 ? ' · today' : ` · in ${row.in_days}d`}${suffix ? suffix(row) : ''}`])} />;
}

export default function DashboardScreen({ api, onNavigate }) {
    const { colors } = useTheme();
    const [data, setData] = useState(null);
    const [error, setError] = useState('');
    const [refreshing, setRefreshing] = useState(false);
    const load = useCallback(() => api.request(`${HRMS}/dashboard`).then((response) => { setData(response.data); setError(''); }).catch((exception) => setError(errorMessage(exception))).finally(() => setRefreshing(false)), [api]);
    useEffect(() => { load(); }, [load]);

    const view = (screen) => (onNavigate ? () => onNavigate(screen) : undefined);
    const me = data?.me;
    const org = data?.organization;
    const cards = org?.cards;

    return <Page title="HRMS Dashboard" breadcrumb="HRMS / Dashboard" description="Live workforce figures within your access." onRefresh={() => { setRefreshing(true); load(); }} refreshing={refreshing}>
        <Notice>{error}</Notice>
        {!data && !error ? <ActivityIndicator style={{ margin: 24 }} /> : null}
        {me?.employee ? <Section title={`Welcome, ${me.employee.full_name}`}>
            <KeyValues rows={[
                ['Today', me.today ? `${label(me.today.status)}${me.today.check_in_at ? ` · in ${formatTime(me.today.check_in_at)}` : ''}` : 'No attendance yet'],
                ['Pending leave requests', me.pending_leave], ['Claims awaiting approval', me.pending_expenses],
                ['Next holidays', me.upcoming_holidays.length ? me.upcoming_holidays.map((holiday) => `${holiday.name} (${holiday.date})`).join(', ') : '—'],
            ]} />
        </Section> : null}
        {org ? <>
            <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: 10 }}>
                <Stat title="Total employees" value={cards.total_employees} icon="👥" tint="blue" onView={view('HRMS Employees')} />
                <Stat title="Active" value={cards.active_employees} hint="Incl. serving notice" icon="✅" tint="green" onView={view('HRMS Employees')} />
                <Stat title="New joinings" value={cards.new_joinings} hint="Last 30 days" icon="🆕" tint="violet" onView={view('HRMS Employees')} />
                <Stat title="On leave today" value={cards.on_leave} icon="🌴" tint="amber" onView={view('HRMS Leave')} />
                <Stat title="Present today" value={cards.present_today} tone="success" icon="📍" tint="green" onView={view('HRMS Attendance')} />
                <Stat title="Absent / not in" value={cards.absent_today} tone={cards.absent_today ? 'danger' : undefined} icon="🚫" tint="amber" onView={view('HRMS Attendance')} />
            </View>
            <Section title={`Pending approvals · ${cards.pending_approvals}`}>
                {org.approvals.length ? org.approvals.map((item) => <TouchableOpacity key={item.key} accessibilityRole="button" onPress={() => APPROVAL_SCREENS[item.key] && onNavigate?.(APPROVAL_SCREENS[item.key])} style={{ flexDirection: 'row', justifyContent: 'space-between', paddingVertical: 8 }}>
                    <Text style={{ color: colors.text }}>{item.label}</Text><Text style={{ color: colors.primary, fontWeight: '800' }}>{item.count}</Text></TouchableOpacity>)
                    : <Text style={{ color: colors.muted }}>You have no approval queues.</Text>}
            </Section>
            <Section title="Departments"><Bars rows={org.departments.map((row) => ({ name: row.name, value: row.count }))} /></Section>
            <Section title="Employee status"><Bars rows={org.status_distribution.map((row) => ({ name: label(row.status), value: row.count }))} /></Section>
            <Section title="Attendance this month"><Bars rows={[['Present', 'present'], ['Half day', 'half_day'], ['Absent', 'absent'], ['Incomplete', 'incomplete']].map(([name, key]) => ({ name, value: org.attendance_summary[key] ?? 0 }))} /></Section>
            <Section title="Headcount (month end)"><Bars rows={org.headcount_trend.map((row) => ({ name: row.month ?? row.label ?? dash(row.name), value: row.value ?? row.count ?? 0 }))} /></Section>
            <Section title="Upcoming birthdays"><People rows={org.birthdays} /></Section>
            <Section title="Work anniversaries"><People rows={org.anniversaries} suffix={(row) => ` · ${row.years} yr`} /></Section>
        </> : null}
    </Page>;
}
