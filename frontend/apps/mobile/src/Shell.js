import React, { useEffect, useMemo, useRef, useState } from 'react';
import { Animated, BackHandler, Dimensions, Image, LayoutAnimation, Pressable, SafeAreaView, ScrollView, StatusBar, StyleSheet, Text, TouchableOpacity, View } from 'react-native';
import { filterNavigationByPermission, navigationGroups } from '../../../packages/navigation/index.js';
import { Button, ConfirmDialog, Sheet, useKeyboardAvoid } from './components.js';
import { cardShadow, mix, overlayBottomInset, overlayTopInset, topInset, useStyles, useTheme } from './theme.js';
import NavIcon from './NavIcon.js';
import appConfig from '../app.json';
import AuditScreen from './screens/AuditScreen.js';
import ModulesScreen from './screens/ModulesScreen.js';
import NotificationsSheet from './screens/NotificationsSheet.js';
import OverviewScreen from './screens/OverviewScreen.js';
import PermissionsScreen from './screens/PermissionsScreen.js';
import RolesScreen from './screens/RolesScreen.js';
import SettingsScreen from './screens/SettingsScreen.js';
import UsersScreen from './screens/UsersScreen.js';
import { hrmsScreens } from './hrms/index.js';
import { erpScreens } from './erp/index.js';

/** `--erp-sidebar-muted` on the web. */
const MUTED = '#94A3B8';
/** Same width as the web sidebar (17rem), narrower on very small phones. */
const DRAWER_WIDTH = Math.min(272, Dimensions.get('window').width * 0.86);

function greeting(name) {
    const hour = new Date().getHours();
    return `Good ${hour < 12 ? 'morning' : hour < 17 ? 'afternoon' : 'evening'}, ${name} 👋`;
}

function Drawer({ groups, active, open, brand, onClose, onNavigate }) {
    const { colors } = useTheme();
    const styles = useStyles(makeStyles);
    const translate = useRef(new Animated.Value(-DRAWER_WIDTH)).current;
    const activeGroupKey = groups.find((group) => group.items.some((item) => item.label === active))?.key ?? null;
    const [openKey, setOpenKey] = useState(activeGroupKey);

    useEffect(() => {
        Animated.timing(translate, { toValue: open ? 0 : -DRAWER_WIDTH, duration: 220, useNativeDriver: true }).start();
    }, [open, translate]);

    useEffect(() => { if (activeGroupKey) setOpenKey(activeGroupKey); }, [activeGroupKey]);

    useEffect(() => {
        if (!open) return undefined;
        const subscription = BackHandler.addEventListener('hardwareBackPress', () => { onClose(); return true; });
        return () => subscription.remove();
    }, [open, onClose]);

    /** Like the web sidebar, only one group is open at a time. */
    function toggleGroup(key) {
        LayoutAnimation.configureNext(LayoutAnimation.Presets.easeInEaseOut);
        setOpenKey((current) => (current === key ? null : key));
    }

    return <View pointerEvents={open ? 'auto' : 'none'} style={StyleSheet.absoluteFill}>
        <Pressable accessibilityLabel="Close navigation" onPress={onClose} style={[StyleSheet.absoluteFill, { backgroundColor: open ? 'rgba(2, 8, 23, 0.5)' : 'transparent' }]} />
        <Animated.View style={[styles.drawer, { width: DRAWER_WIDTH, transform: [{ translateX: translate }] }]}>
            <View style={{ flex: 1, paddingTop: overlayTopInset }}>
                <View style={styles.drawerBrand}>
                    {brand.logo ? <Image source={{ uri: brand.logo }} style={{ height: 40, width: 140 }} resizeMode="contain" /> : <>
                        <Image source={require('../assets/logo-icon.png')} style={styles.drawerLogo} />
                        <View><Text style={styles.brandName}>Athiera</Text><Text style={styles.brandSub}>POLYMESH LLP</Text></View>
                    </>}
                    <View style={styles.erpPill}><Text style={styles.erpPillText}>ERP</Text></View>
                    <TouchableOpacity accessibilityLabel="Close navigation" onPress={onClose} style={styles.closeButton}><NavIcon name="close" color="#CBD5E1" size={20} /></TouchableOpacity>
                </View>
                <Text style={styles.workspaceLabel}>ERP WORKSPACE</Text>
                <ScrollView style={{ flex: 1 }} contentContainerStyle={{ paddingHorizontal: 12, paddingVertical: 8, gap: 8 }}>
                    {groups.map((group) => {
                        const expanded = openKey === group.key;
                        const containsActive = group.items.some((item) => item.label === active);
                        const groupColor = containsActive ? '#fff' : MUTED;
                        return <View key={group.key}>
                            <TouchableOpacity accessibilityRole="button" accessibilityState={{ expanded }} onPress={() => toggleGroup(group.key)} style={styles.groupRow}>
                                <NavIcon name={group.icon} color={groupColor} />
                                <Text style={[styles.groupTitle, { color: groupColor }]} numberOfLines={1}>{group.title}</Text>
                                <View style={expanded ? { transform: [{ rotate: '180deg' }] } : null}><NavIcon name="chevronDown" color={groupColor} size={16} /></View>
                            </TouchableOpacity>
                            {expanded ? <View style={styles.children}>{group.items.map((item) => {
                                const isActive = active === item.label;
                                const color = isActive ? '#fff' : MUTED;
                                return <TouchableOpacity key={item.label} accessibilityRole="button" accessibilityState={{ selected: isActive }} onPress={() => onNavigate(item.label)} style={[styles.item, isActive && styles.itemActive]}>
                                    <NavIcon name={item.icon} color={color} />
                                    <Text style={[styles.itemText, { color }]} numberOfLines={1}>{item.title}</Text>
                                    {isActive ? <View style={styles.dot} /> : null}
                                </TouchableOpacity>;
                            })}</View> : null}
                        </View>;
                    })}
                </ScrollView>
                <TouchableOpacity accessibilityRole="button" onPress={onClose} style={styles.collapseRow}>
                    <NavIcon name="collapse" color={MUTED} size={20} />
                    <Text style={styles.collapseText}>Collapse sidebar</Text>
                    <Text style={styles.versionText}>v{appConfig.expo.version}</Text>
                </TouchableOpacity>
            </View>
        </Animated.View>
    </View>;
}

export default function Shell({ account, api, onSignOut }) {
    const { colors, mode, toggleMode, brand } = useTheme();
    const styles = useStyles(makeStyles);
    /** The app opens on the plant dashboard; users without access to it start on Overview. */
    const home = account.permissions?.includes('erp.dashboard.view') ? 'ERP Dashboard' : 'Overview';
    const [active, setActive] = useState(home);
    const [drawerOpen, setDrawerOpen] = useState(false);
    const [notificationsOpen, setNotificationsOpen] = useState(false);
    const [profileOpen, setProfileOpen] = useState(false);
    const [unread, setUnread] = useState(0);
    const [exitOpen, setExitOpen] = useState(false);
    const keyboard = useKeyboardAvoid();
    const permissions = account.permissions ?? [];
    const groups = useMemo(() => filterNavigationByPermission(navigationGroups, permissions), [permissions.join('|')]);
    const firstName = account.data.name.split(' ')[0];
    const erpModules = (navigationGroups.find((group) => group.key === 'erp')?.items ?? []).map((item) => item.label).filter((label) => !['ERP Dashboard', 'ERP Costing'].includes(label));
    const tabs = [
        { title: 'Dashboard', icon: 'overview', target: home, match: (label) => label === home },
        { title: 'Modules', icon: 'modules', target: 'ERP Modules', match: (label) => label === 'ERP Modules' || erpModules.includes(label) },
        { title: 'Reports', icon: 'reports', target: 'ERP Costing', match: (label) => label === 'ERP Costing' },
        { title: 'Settings', icon: 'settings', target: 'Settings', match: (label) => label === 'Settings' },
    ];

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
    }

    useEffect(() => {
        const subscription = BackHandler.addEventListener('hardwareBackPress', () => {
            const previous = historyRef.current.pop();
            if (previous) {
                setActive(previous);
                return true;
            }
            if (activeRef.current !== home) {
                setActive(home);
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
    else if (erpScreens[active]) { const ErpScreen = erpScreens[active]; screen = <ErpScreen key={active} api={api} permissions={permissions} onNavigate={navigate} />; }
    else if (hrmsScreens[active]) { const HrmsScreen = hrmsScreens[active]; screen = <HrmsScreen api={api} permissions={permissions} onNavigate={navigate} />; }

    return <SafeAreaView style={styles.safe}>
        <StatusBar barStyle="light-content" backgroundColor={colors.sidebar} />
        <View style={styles.header}>
            <TouchableOpacity accessibilityLabel="Open navigation" onPress={() => setDrawerOpen(true)} style={styles.headerIcon}><NavIcon name="menu" color="#fff" size={24} strokeWidth={2} /></TouchableOpacity>
            <TouchableOpacity accessibilityRole="button" accessibilityLabel="Go to dashboard" onPress={() => navigate(home)} style={styles.brandRow}>
                {brand.logo ? <Image source={{ uri: brand.logo }} style={{ height: 32, width: 110 }} resizeMode="contain" /> : <>
                    <Image source={require('../assets/logo-icon.png')} style={styles.headerLogo} />
                    <View><Text style={styles.headerBrand} numberOfLines={1}>Athiera</Text><Text style={styles.headerBrandSub} numberOfLines={1}>Polymesh LLP</Text></View>
                </>}
                <View style={styles.erpPill}><Text style={styles.erpPillText}>ERP</Text></View>
            </TouchableOpacity>
            <View style={{ flex: 1 }} />
            <TouchableOpacity accessibilityLabel={`Notifications${unread ? `, ${unread} unread` : ''}`} onPress={() => setNotificationsOpen(true)} style={styles.headerIcon}>
                <NavIcon name="bell" color="#fff" size={24} strokeWidth={1.8} />
                {unread > 0 ? <View style={styles.badge}><Text style={styles.badgeText}>{unread > 9 ? '9+' : unread}</Text></View> : null}
            </TouchableOpacity>
            <TouchableOpacity accessibilityLabel="Open profile menu" onPress={() => setProfileOpen(true)} style={styles.avatar}><Text style={styles.avatarText}>{firstName[0]?.toUpperCase()}</Text></TouchableOpacity>
        </View>
        <View style={{ flex: 1, paddingBottom: keyboard.padding }} {...keyboard.containerProps}>{screen}</View>
        {keyboard.padding ? null : <View style={styles.tabBar}>
            {tabs.map((tab) => {
                const on = tab.match(active);
                const color = on ? colors.primary : colors.muted;
                return <TouchableOpacity key={tab.title} accessibilityRole="tab" accessibilityState={{ selected: on }} onPress={() => navigate(tab.target)} style={[styles.tab, on && { borderBottomColor: colors.primary }]}>
                    <NavIcon name={tab.icon} color={color} size={24} strokeWidth={on ? 2 : 1.6} />
                    <Text style={[styles.tabText, { color }]}>{tab.title}</Text>
                </TouchableOpacity>;
            })}
        </View>}
        <Drawer groups={groups} active={active} brand={brand} open={drawerOpen} onClose={() => setDrawerOpen(false)} onNavigate={navigate} />
        <ConfirmDialog visible={exitOpen} title="Exit app?" message="Are you sure you want to close Athiera ERP?" cancelLabel="Stay" confirmLabel="Exit" destructive onCancel={() => setExitOpen(false)} onConfirm={() => BackHandler.exitApp()} />
        <NotificationsSheet api={api} visible={notificationsOpen} onClose={() => setNotificationsOpen(false)} onUnreadChange={setUnread} />
        <Sheet visible={profileOpen} title="Profile" onClose={() => setProfileOpen(false)}>
            <View style={{ alignItems: 'center', gap: 6, paddingVertical: 12 }}>
                <View style={[styles.avatar, { width: 64, height: 64, borderRadius: 32 }]}><Text style={[styles.avatarText, { fontSize: 24 }]}>{firstName[0]?.toUpperCase()}</Text></View>
                <Text style={{ color: colors.text, fontSize: 18, fontWeight: '800' }}>{account.data.name}</Text>
                <Text style={{ color: colors.muted }}>{account.data.email}</Text>
            </View>
            <Button variant="secondary" title={mode === 'dark' ? 'Switch to light theme' : 'Switch to dark theme'} onPress={toggleMode} />
            <Button variant="danger" title="Sign out" onPress={() => { setProfileOpen(false); onSignOut(); }} />
        </Sheet>
    </SafeAreaView>;
}

const makeStyles = (colors) => StyleSheet.create({
    safe: { flex: 1, backgroundColor: colors.page },
    header: { flexDirection: 'row', alignItems: 'center', gap: 8, paddingHorizontal: 12, paddingBottom: 12, paddingTop: 12 + topInset, backgroundColor: colors.sidebar },
    headerIcon: { width: 40, height: 40, alignItems: 'center', justifyContent: 'center' },
    brandRow: { flexDirection: 'row', alignItems: 'center', gap: 8 },
    headerLogo: { width: 34, height: 34, resizeMode: 'contain' },
    headerBrand: { color: '#fff', fontSize: 15, fontWeight: '800', lineHeight: 17 },
    headerBrandSub: { color: '#CBD5E1', fontSize: 11, fontWeight: '600' },
    tabBar: { flexDirection: 'row', backgroundColor: colors.surface, borderTopWidth: 1, borderTopColor: colors.border, paddingBottom: overlayBottomInset > 0 ? Math.min(overlayBottomInset, 20) : 0 },
    tab: { flex: 1, alignItems: 'center', gap: 3, paddingTop: 10, paddingBottom: 8, borderBottomWidth: 3, borderBottomColor: 'transparent' },
    tabText: { fontSize: 12, fontWeight: '600' },
    collapseRow: { flexDirection: 'row', alignItems: 'center', gap: 12, paddingHorizontal: 20, paddingVertical: 16, marginBottom: overlayBottomInset, borderTopWidth: 1, borderTopColor: 'rgba(255,255,255,0.1)' },
    collapseText: { flex: 1, color: '#CBD5E1', fontSize: 14, fontWeight: '600' },
    avatar: { width: 38, height: 38, borderRadius: 19, backgroundColor: colors.primary, alignItems: 'center', justifyContent: 'center' },
    avatarText: { color: '#fff', fontWeight: '800' },
    badge: { position: 'absolute', right: -4, top: -4, minWidth: 18, height: 18, borderRadius: 9, backgroundColor: '#E11D48', alignItems: 'center', justifyContent: 'center', paddingHorizontal: 3 },
    badgeText: { color: '#fff', fontSize: 10, fontWeight: '800' },
    screenContent: { padding: 16, paddingBottom: 40 + overlayBottomInset },
    drawer: { position: 'absolute', top: 0, bottom: 0, left: 0, backgroundColor: colors.sidebar, experimental_backgroundImage: `linear-gradient(165deg, ${mix(colors.sidebar, '#1d4ed8', 0.8)} 0%, ${colors.sidebar} 52%, ${mix(colors.sidebar, '#000000', 0.85)} 100%)` },
    drawerBrand: { flexDirection: 'row', alignItems: 'center', gap: 8, height: 84, paddingHorizontal: 16, borderBottomWidth: 1, borderBottomColor: 'rgba(255,255,255,0.1)' },
    drawerLogo: { width: 38, height: 38, resizeMode: 'contain' },
    brandName: { color: '#fff', fontSize: 17, fontWeight: '800' },
    brandSub: { color: '#9FB6DD', fontSize: 8, fontWeight: '700', letterSpacing: 1.6 },
    erpPill: { backgroundColor: colors.primary, borderRadius: 6, paddingHorizontal: 6, paddingVertical: 2, marginLeft: 'auto' },
    erpPillText: { color: '#fff', fontWeight: '800', fontSize: 10 },
    closeButton: { width: 36, height: 36, alignItems: 'center', justifyContent: 'center' },
    workspaceLabel: { color: MUTED, fontSize: 10, fontWeight: '800', letterSpacing: 1.8, paddingHorizontal: 20, paddingTop: 24, paddingBottom: 8 },
    groupRow: { flexDirection: 'row', alignItems: 'center', gap: 12, minHeight: 44, paddingHorizontal: 12, borderRadius: 12 },
    groupTitle: { flex: 1, fontSize: 14, fontWeight: '700' },
    children: { marginLeft: 20, marginTop: 4, paddingLeft: 12, borderLeftWidth: 1, borderLeftColor: 'rgba(255,255,255,0.1)', gap: 2 },
    item: { flexDirection: 'row', alignItems: 'center', gap: 12, minHeight: 40, paddingHorizontal: 12, borderRadius: 12 },
    itemActive: { backgroundColor: colors.primary, experimental_backgroundImage: `linear-gradient(100deg, ${colors.primary}, ${mix(colors.primary, '#ffffff', 0.82)})`, ...cardShadow, shadowColor: colors.primary, shadowOpacity: 0.3, elevation: 4 },
    itemText: { flex: 1, fontSize: 14, fontWeight: '600' },
    dot: { width: 6, height: 6, borderRadius: 3, backgroundColor: '#67E8F9' },
    versionCard: { flexDirection: 'row', alignItems: 'center', gap: 12, margin: 12, marginBottom: 12 + overlayBottomInset, padding: 16, borderRadius: 16, borderWidth: 1, borderColor: 'rgba(255,255,255,0.1)', backgroundColor: 'rgba(255,255,255,0.04)' },
    versionIcon: { width: 40, height: 40, borderRadius: 12, alignItems: 'center', justifyContent: 'center', backgroundColor: 'rgba(255,255,255,0.1)' },
    versionTitle: { color: '#fff', fontSize: 14, fontWeight: '700' },
    versionText: { color: MUTED, fontSize: 12 },
});
