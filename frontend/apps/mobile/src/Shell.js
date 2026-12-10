import React, { useEffect, useMemo, useRef, useState } from 'react';
import { Animated, BackHandler, Dimensions, Image, LayoutAnimation, Pressable, SafeAreaView, ScrollView, StatusBar, StyleSheet, Text, TextInput, TouchableOpacity, View } from 'react-native';
import { filterNavigationByPermission, navigationGroups } from '../../../packages/navigation/index.js';
import { Button, ConfirmDialog, Sheet, useKeyboardAvoid } from './components.js';
import { navIcons, overlayBottomInset, overlayTopInset, topInset, useStyles, useTheme } from './theme.js';
import AuditScreen from './screens/AuditScreen.js';
import ModulesScreen from './screens/ModulesScreen.js';
import NotificationsSheet from './screens/NotificationsSheet.js';
import OverviewScreen from './screens/OverviewScreen.js';
import PermissionsScreen from './screens/PermissionsScreen.js';
import RolesScreen from './screens/RolesScreen.js';
import SettingsScreen from './screens/SettingsScreen.js';
import UsersScreen from './screens/UsersScreen.js';
import { hrmsScreens } from './hrms/index.js';

const DRAWER_WIDTH = Math.min(300, Dimensions.get('window').width * 0.82);

function greeting(name) {
    const hour = new Date().getHours();
    return `Good ${hour < 12 ? 'morning' : hour < 17 ? 'afternoon' : 'evening'}, ${name} 👋`;
}

function Drawer({ groups, active, account, open, brand, onClose, onNavigate, onSignOut, search, onSearch }) {
    const { colors } = useTheme();
    const styles = useStyles(makeStyles);
    const translate = useRef(new Animated.Value(-DRAWER_WIDTH)).current;
    const [openGroups, setOpenGroups] = useState(() => Object.fromEntries(groups.map((group) => [group.key, true])));

    useEffect(() => {
        Animated.timing(translate, { toValue: open ? 0 : -DRAWER_WIDTH, duration: 220, useNativeDriver: true }).start();
    }, [open, translate]);

    useEffect(() => {
        const containing = groups.find((group) => group.items.some((item) => item.label === active));
        if (containing) setOpenGroups((current) => ({ ...current, [containing.key]: true }));
    }, [active, groups]);

    useEffect(() => {
        if (!open) return undefined;
        const subscription = BackHandler.addEventListener('hardwareBackPress', () => { onClose(); return true; });
        return () => subscription.remove();
    }, [open, onClose]);

    function toggleGroup(key) {
        LayoutAnimation.configureNext(LayoutAnimation.Presets.easeInEaseOut);
        setOpenGroups((current) => ({ ...current, [key]: !current[key] }));
    }

    const filtered = groups
        .map((group) => ({ ...group, items: group.items.filter((item) => `${item.title} ${item.label}`.toLowerCase().includes(search.toLowerCase())) }))
        .filter((group) => group.items.length > 0);

    return <View pointerEvents={open ? 'auto' : 'none'} style={StyleSheet.absoluteFill}>
        <Pressable accessibilityLabel="Close navigation" onPress={onClose} style={[StyleSheet.absoluteFill, { backgroundColor: open ? 'rgba(2, 8, 23, 0.5)' : 'transparent' }]} />
        <Animated.View style={[styles.drawer, { width: DRAWER_WIDTH, transform: [{ translateX: translate }] }]}>
            <View style={{ flex: 1, paddingTop: overlayTopInset }}>
                <View style={styles.drawerBrand}>
                    {brand.logo ? <Image source={{ uri: brand.logo }} style={{ height: 38, width: 150 }} resizeMode="contain" /> : <>
                        <Image source={require('../assets/logo-icon.png')} style={styles.drawerLogo} />
                        <View style={{ flex: 1 }}><Text style={styles.brandName}>Athiera</Text><Text style={styles.brandSub}>POLYMESH LLP</Text></View>
                    </>}
                    <View style={styles.erpPill}><Text style={styles.erpPillText}>ERP</Text></View>
                </View>
                <ScrollView contentContainerStyle={{ padding: 12 }} keyboardShouldPersistTaps="handled">
                    <TextInput value={search} onChangeText={onSearch} placeholder="Search anything…" placeholderTextColor="#8195B5" autoCapitalize="none" style={styles.search} />
                    <Text style={styles.workspaceLabel}>ERP WORKSPACE</Text>
                    {filtered.map((group) => {
                        const expanded = openGroups[group.key] || Boolean(search);
                        const containsActive = group.items.some((item) => item.label === active);
                        return <View key={group.key}>
                            <TouchableOpacity accessibilityRole="button" accessibilityState={{ expanded }} onPress={() => toggleGroup(group.key)} style={styles.groupRow}>
                                <Text style={styles.groupIcon}>{navIcons[group.icon]}</Text>
                                <Text style={[styles.groupTitle, containsActive && { color: '#fff' }]}>{group.title}</Text>
                                <Text style={styles.chevron}>{expanded ? '▴' : '▾'}</Text>
                            </TouchableOpacity>
                            {expanded ? <View style={styles.children}>{group.items.map((item) => {
                                const isActive = active === item.label;
                                return <TouchableOpacity key={item.label} accessibilityRole="button" accessibilityState={{ selected: isActive }} onPress={() => onNavigate(item.label)} style={[styles.item, isActive && { backgroundColor: colors.primary }]}>
                                    <Text style={styles.itemIcon}>{navIcons[item.icon]}</Text>
                                    <Text style={[styles.itemText, isActive && { color: '#fff' }]}>{item.title}</Text>
                                    {isActive ? <View style={styles.dot} /> : null}
                                </TouchableOpacity>;
                            })}</View> : null}
                        </View>;
                    })}
                    {filtered.length === 0 ? <Text style={styles.noMatch}>No matching sections</Text> : null}
                </ScrollView>
                <View style={styles.drawerFooter}>
                    <View style={styles.userCard}>
                        <View style={styles.avatar}><Text style={styles.avatarText}>{account.data.name[0]?.toUpperCase()}</Text></View>
                        <View style={{ flex: 1 }}><Text style={styles.userName} numberOfLines={1}>{account.data.name}</Text><Text style={styles.userMeta} numberOfLines={1}>{account.data.email}</Text></View>
                    </View>
                    <TouchableOpacity accessibilityRole="button" onPress={onSignOut} style={styles.signOut}><Text style={styles.signOutText}>Sign out</Text></TouchableOpacity>
                </View>
            </View>
        </Animated.View>
    </View>;
}

export default function Shell({ account, api, onSignOut }) {
    const { colors, mode, toggleMode, brand } = useTheme();
    const styles = useStyles(makeStyles);
    const [active, setActive] = useState('Overview');
    const [drawerOpen, setDrawerOpen] = useState(false);
    const [notificationsOpen, setNotificationsOpen] = useState(false);
    const [profileOpen, setProfileOpen] = useState(false);
    const [unread, setUnread] = useState(0);
    const [search, setSearch] = useState('');
    const [exitOpen, setExitOpen] = useState(false);
    const keyboard = useKeyboardAvoid();
    const permissions = account.permissions ?? [];
    const groups = useMemo(() => filterNavigationByPermission(navigationGroups, permissions), [permissions.join('|')]);
    const activeTitle = groups.flatMap((group) => group.items).find((item) => item.label === active)?.title ?? active;
    const firstName = account.data.name.split(' ')[0];

    useEffect(() => {
        api.request('/api/v1/notifications?per_page=1').then((response) => setUnread(response.unread_count ?? 0)).catch(() => {});
    }, [api]);

    const historyRef = useRef([]);
    const activeRef = useRef(active);
    activeRef.current = active;

    function navigate(label) {
        if (label !== activeRef.current) {
            historyRef.current.push(activeRef.current);
            setActive(label);
        }
        setDrawerOpen(false);
        setSearch('');
    }

    useEffect(() => {
        const subscription = BackHandler.addEventListener('hardwareBackPress', () => {
            const previous = historyRef.current.pop();
            if (previous) {
                setActive(previous);
                return true;
            }
            if (activeRef.current !== 'Overview') {
                setActive('Overview');
                return true;
            }
            setExitOpen(true);
            return true;
        });
        return () => subscription.remove();
    }, []);

    let screen = null;
    if (active === 'Overview') screen = <ScrollView contentContainerStyle={styles.screenContent}><OverviewScreen api={api} permissions={permissions} onNavigate={navigate} greeting={greeting(firstName)} /></ScrollView>;
    else if (active === 'Users') screen = <UsersScreen api={api} permissions={permissions} account={account} />;
    else if (active === 'Roles') screen = <RolesScreen api={api} permissions={permissions} />;
    else if (active === 'Modules') screen = <ModulesScreen api={api} permissions={permissions} />;
    else if (active === 'Permissions') screen = <PermissionsScreen api={api} permissions={permissions} />;
    else if (active === 'Audit log') screen = <AuditScreen api={api} />;
    else if (active === 'Settings') screen = <SettingsScreen api={api} permissions={permissions} />;
    else if (hrmsScreens[active]) { const HrmsScreen = hrmsScreens[active]; screen = <HrmsScreen api={api} permissions={permissions} onNavigate={navigate} />; }

    return <SafeAreaView style={styles.safe}>
        <StatusBar barStyle={mode === 'dark' ? 'light-content' : 'dark-content'} backgroundColor={colors.header} />
        <View style={styles.header}>
            <TouchableOpacity accessibilityLabel="Open navigation" onPress={() => setDrawerOpen(true)} style={styles.iconButton}><Text style={{ fontSize: 18, color: colors.text }}>☰</Text></TouchableOpacity>
            <View style={{ flex: 1 }}>
                <Text style={styles.crumb} numberOfLines={1}>Workspace / {activeTitle}</Text>
                <Text style={styles.headerTitle} numberOfLines={1}>{activeTitle}</Text>
            </View>
            <TouchableOpacity accessibilityLabel={`Notifications${unread ? `, ${unread} unread` : ''}`} onPress={() => setNotificationsOpen(true)} style={styles.iconButton}>
                <Text style={{ fontSize: 17 }}>🔔</Text>
                {unread > 0 ? <View style={styles.badge}><Text style={styles.badgeText}>{unread > 9 ? '9+' : unread}</Text></View> : null}
            </TouchableOpacity>
            <TouchableOpacity accessibilityLabel={`Switch to ${mode === 'dark' ? 'light' : 'dark'} theme`} onPress={toggleMode} style={styles.iconButton}><Text style={{ fontSize: 17 }}>{mode === 'dark' ? '☀️' : '🌙'}</Text></TouchableOpacity>
            <TouchableOpacity accessibilityLabel="Open profile menu" onPress={() => setProfileOpen(true)} style={styles.avatar}><Text style={styles.avatarText}>{firstName[0]?.toUpperCase()}</Text></TouchableOpacity>
        </View>
        <View style={{ flex: 1, paddingBottom: keyboard.padding }} {...keyboard.containerProps}>{screen}</View>
        <Drawer groups={groups} active={active} account={account} brand={brand} open={drawerOpen} search={search} onSearch={setSearch} onClose={() => setDrawerOpen(false)} onNavigate={navigate} onSignOut={onSignOut} />
        <ConfirmDialog visible={exitOpen} title="Exit app?" message="Are you sure you want to close Athiera ERP?" cancelLabel="Stay" confirmLabel="Exit" destructive onCancel={() => setExitOpen(false)} onConfirm={() => BackHandler.exitApp()} />
        <NotificationsSheet api={api} visible={notificationsOpen} onClose={() => setNotificationsOpen(false)} onUnreadChange={setUnread} />
        <Sheet visible={profileOpen} title="Profile" onClose={() => setProfileOpen(false)}>
            <View style={{ alignItems: 'center', gap: 6, paddingVertical: 12 }}>
                <View style={[styles.avatar, { width: 64, height: 64, borderRadius: 32 }]}><Text style={[styles.avatarText, { fontSize: 24 }]}>{firstName[0]?.toUpperCase()}</Text></View>
                <Text style={{ color: colors.text, fontSize: 18, fontWeight: '800' }}>{account.data.name}</Text>
                <Text style={{ color: colors.muted }}>{account.data.email}</Text>
            </View>
            <Button variant="danger" title="Sign out" onPress={() => { setProfileOpen(false); onSignOut(); }} />
        </Sheet>
    </SafeAreaView>;
}

const makeStyles = (colors) => StyleSheet.create({
    safe: { flex: 1, backgroundColor: colors.page },
    header: { flexDirection: 'row', alignItems: 'center', gap: 6, paddingHorizontal: 12, paddingBottom: 10, paddingTop: 10 + topInset, backgroundColor: colors.header, borderBottomWidth: 1, borderBottomColor: colors.border },
    iconButton: { width: 38, height: 38, borderRadius: 12, borderWidth: 1, borderColor: colors.border, alignItems: 'center', justifyContent: 'center', backgroundColor: colors.surface },
    crumb: { fontSize: 11, color: colors.muted },
    headerTitle: { fontSize: 16, fontWeight: '800', color: colors.text },
    avatar: { width: 38, height: 38, borderRadius: 19, backgroundColor: colors.primarySoft, alignItems: 'center', justifyContent: 'center' },
    avatarText: { color: colors.primary, fontWeight: '800' },
    badge: { position: 'absolute', right: -4, top: -4, minWidth: 18, height: 18, borderRadius: 9, backgroundColor: '#E11D48', alignItems: 'center', justifyContent: 'center', paddingHorizontal: 3 },
    badgeText: { color: '#fff', fontSize: 10, fontWeight: '800' },
    screenContent: { padding: 16, paddingBottom: 40 + overlayBottomInset },
    drawer: { position: 'absolute', top: 0, bottom: 0, left: 0, backgroundColor: colors.sidebar },
    drawerBrand: { flexDirection: 'row', alignItems: 'center', gap: 10, padding: 18, borderBottomWidth: 1, borderBottomColor: 'rgba(255,255,255,0.1)' },
    drawerLogo: { width: 38, height: 38, resizeMode: 'contain' },
    brandName: { color: '#fff', fontSize: 18, fontWeight: '800' },
    brandSub: { color: '#9FB6DD', fontSize: 9, fontWeight: '700', letterSpacing: 1.8 },
    erpPill: { backgroundColor: colors.primary, borderRadius: 6, paddingHorizontal: 8, paddingVertical: 3, marginLeft: 'auto' },
    erpPillText: { color: '#fff', fontWeight: '800', fontSize: 11 },
    search: { height: 42, borderRadius: 12, backgroundColor: 'rgba(255,255,255,0.08)', color: '#fff', paddingHorizontal: 14, fontSize: 14 },
    workspaceLabel: { color: '#8195B5', fontSize: 10, fontWeight: '800', letterSpacing: 1.8, paddingHorizontal: 8, paddingVertical: 12 },
    groupRow: { flexDirection: 'row', alignItems: 'center', gap: 12, minHeight: 46, paddingHorizontal: 10, borderRadius: 12 },
    groupIcon: { fontSize: 17 },
    groupTitle: { flex: 1, color: '#B6C4DD', fontSize: 14, fontWeight: '700' },
    chevron: { color: '#B6C4DD', fontSize: 14 },
    children: { marginLeft: 20, paddingLeft: 10, borderLeftWidth: 1, borderLeftColor: 'rgba(255,255,255,0.12)', marginTop: 2, gap: 2 },
    item: { flexDirection: 'row', alignItems: 'center', gap: 12, minHeight: 44, paddingHorizontal: 10, borderRadius: 12 },
    itemIcon: { fontSize: 16 },
    itemText: { flex: 1, color: '#B6C4DD', fontSize: 14, fontWeight: '600' },
    dot: { width: 6, height: 6, borderRadius: 3, backgroundColor: '#67E8F9' },
    noMatch: { color: '#8195B5', padding: 12, fontSize: 13 },
    drawerFooter: { padding: 12, paddingBottom: 12 + overlayBottomInset, gap: 10, borderTopWidth: 1, borderTopColor: 'rgba(255,255,255,0.1)' },
    userCard: { flexDirection: 'row', alignItems: 'center', gap: 10, backgroundColor: 'rgba(255,255,255,0.05)', borderRadius: 14, padding: 12 },
    userName: { color: '#fff', fontWeight: '700', fontSize: 14 },
    userMeta: { color: '#8195B5', fontSize: 11 },
    signOut: { height: 44, borderRadius: 12, borderWidth: 1, borderColor: 'rgba(255,255,255,0.18)', alignItems: 'center', justifyContent: 'center' },
    signOutText: { color: '#fff', fontWeight: '700' },
});
