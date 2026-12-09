import React, { useEffect, useState } from 'react';
import { StyleSheet, Text, TouchableOpacity, View } from 'react-native';
import { flatNavigation } from '../../../../packages/navigation/index.js';
import { Button, Card } from '../components.js';
import { navIcons, radius, useStyles, useTheme } from '../theme.js';

const statCards = [
    { title: 'Active users', permission: 'core.users.view', endpoint: '/api/v1/users?per_page=1', page: 'Users', icon: 'users', tone: 'blue' },
    { title: 'Roles', permission: 'core.roles.view', endpoint: '/api/v1/roles?per_page=1', page: 'Roles', icon: 'roles', tone: 'amber' },
    { title: 'Permission keys', permission: 'core.permissions.view', endpoint: '/api/v1/permissions?per_page=1', page: 'Permissions', icon: 'permissions', tone: 'violet' },
    { title: 'Audit events', permission: 'core.audit-logs.view', endpoint: '/api/v1/audit-logs?per_page=1', page: 'Audit log', icon: 'audit', tone: 'green' },
];

export default function OverviewScreen({ api, permissions, onNavigate, greeting }) {
    const [showAllPermissions, setShowAllPermissions] = useState(false);
    const { colors } = useTheme();
    const styles = useStyles(makeStyles);
    const [counts, setCounts] = useState({});
    const cards = statCards.filter((card) => permissions.includes(card.permission));

    useEffect(() => {
        let current = true;
        cards.forEach(async (card) => {
            try {
                const result = await api.request(card.endpoint);
                if (current) setCounts((existing) => ({ ...existing, [card.title]: result.meta?.total ?? result.data?.length ?? 0 }));
            } catch {
                if (current) setCounts((existing) => ({ ...existing, [card.title]: '—' }));
            }
        });
        return () => { current = false; };
    }, [api, permissions.join('|')]);

    const shortcuts = flatNavigation.filter((item) => item.permission && permissions.includes(item.permission));

    return <View style={{ gap: 16 }}>
        <View>
            {greeting ? <Text style={[styles.muted, { fontWeight: '700', color: colors.primary }]}>{greeting}</Text> : null}
            <Text style={styles.heading}>Your workspace at a glance</Text>
            <Text style={styles.muted}>A clear view of people and access across your ERP.</Text>
        </View>
        {permissions.includes('core.users.view') ? <Button title="+ Manage users" onPress={() => onNavigate('Users')} /> : null}
        <View style={styles.grid}>
            {cards.map((card) => <TouchableOpacity key={card.title} onPress={() => onNavigate(card.page)} style={[styles.stat, { backgroundColor: colors.tints[card.tone], borderColor: colors.border }]}>
                <View style={styles.statTop}><Text style={styles.statTitle}>{card.title}</Text><Text style={{ fontSize: 18 }}>{navIcons[card.icon]}</Text></View>
                <Text style={styles.statValue}>{counts[card.title] ?? '…'}</Text>
                <Text style={styles.statLink}>View all →</Text>
            </TouchableOpacity>)}
        </View>
        <Card>
            <Text style={styles.panelTitle}>Your access</Text>
            <Text style={styles.muted}>Effective permissions from your ERP account</Text>
            <View style={styles.chips}>{permissions.length ? (showAllPermissions ? permissions : permissions.slice(0, 8)).map((permission) => <Text key={permission} style={styles.chip}>{permission}</Text>) : <Text style={styles.muted}>No permissions are assigned to this account.</Text>}</View>
            <View style={{ flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', marginTop: 12 }}>
                <Text style={styles.muted}>{permissions.length} effective permissions</Text>
                {permissions.length > 8 ? <TouchableOpacity onPress={() => setShowAllPermissions((value) => !value)}><Text style={styles.open}>{showAllPermissions ? 'Show less' : `Show all ${permissions.length}`}</Text></TouchableOpacity> : null}
            </View>
        </Card>
        <Card>
            <Text style={styles.panelTitle}>Core administration</Text>
            <Text style={styles.muted}>Open a workspace you can access</Text>
            <View style={{ marginTop: 12, gap: 8 }}>{shortcuts.map((item) => <TouchableOpacity key={item.label} onPress={() => onNavigate(item.label)} style={styles.shortcut}>
                <Text style={styles.shortcutTitle}>{navIcons[item.icon]}  {item.title}</Text><Text style={styles.open}>Open →</Text>
            </TouchableOpacity>)}</View>
        </Card>
    </View>;
}

const makeStyles = (colors) => StyleSheet.create({
    heading: { fontSize: 24, fontWeight: '800', color: colors.text, letterSpacing: -0.5, marginBottom: 4 },
    muted: { color: colors.muted, fontSize: 13, lineHeight: 19 },
    grid: { flexDirection: 'row', flexWrap: 'wrap', gap: 12 },
    stat: { width: '48%', flexGrow: 1, borderWidth: 1, borderRadius: radius.lg, padding: 14 },
    statTop: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center' },
    statTitle: { fontSize: 13, fontWeight: '600', color: colors.textSecondary, flexShrink: 1 },
    statValue: { fontSize: 30, fontWeight: '800', color: colors.text, marginTop: 14 },
    statLink: { fontSize: 12, fontWeight: '600', color: colors.muted, marginTop: 6 },
    panelTitle: { fontSize: 17, fontWeight: '700', color: colors.text, marginBottom: 4 },
    chips: { flexDirection: 'row', flexWrap: 'wrap', gap: 8, marginTop: 14 },
    chip: { fontSize: 11, color: colors.primary, backgroundColor: colors.primarySubtle, borderColor: colors.primarySoft, borderWidth: 1, borderRadius: 8, overflow: 'hidden', paddingHorizontal: 9, paddingVertical: 6 },
    shortcut: { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', borderWidth: 1, borderColor: colors.border, borderRadius: radius.md, paddingHorizontal: 14, paddingVertical: 13 },
    shortcutTitle: { fontSize: 14, fontWeight: '600', color: colors.text },
    open: { fontSize: 12, fontWeight: '700', color: colors.primary },
});
