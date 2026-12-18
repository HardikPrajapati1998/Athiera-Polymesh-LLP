import React, { useState } from 'react';
import { Text, TouchableOpacity, View } from 'react-native';
import { filterNavigationByPermission, navigationGroups } from '../../../../packages/navigation/index.js';
import { Card, EmptyState } from '../components.js';
import NavIcon from '../NavIcon.js';
import { useTheme } from '../theme.js';
import { Page, Tabs } from '../hrms/kit.js';
import { ROW_ACTIONS, SECTIONS } from './config.js';
import { CostingPanel, DashboardPanel, PlanningPanel, ReportsPanel, StockPanel, TraceabilityPanel } from './panels.js';
import ProductionEntry from './ProductionEntry.js';
import ResourceManager from './ResourceManager.js';
import { TopBar } from './ui.js';

const PANELS = { Stock: StockPanel, Traceability: TraceabilityPanel, Planner: PlanningPanel, 'New entry': ProductionEntry, Costing: CostingPanel, Reports: ReportsPanel };

function ErpDashboard({ api, permissions, onNavigate }) {
    const [refreshKey, setRefreshKey] = useState(0);
    return <Page title="Plant dashboard" breadcrumb="Manufacturing ERP" description="Orders, production, stock and receivables at a glance." onRefresh={() => setRefreshKey((key) => key + 1)}>
        <DashboardPanel api={api} permissions={permissions} onNavigate={onNavigate} refreshKey={refreshKey} />
    </Page>;
}

function ErpSection({ api, permissions, section, onNavigate }) {
    const visible = section.tabs.filter((tab) => permissions.includes(tab.resource ? `erp.${tab.resource}.view` : tab.permission));
    const [title, setTitle] = useState(visible[0]?.title);
    const [refreshKey, setRefreshKey] = useState(0);
    const current = visible.find((tab) => tab.title === title) ?? visible[0];
    const Panel = current?.panel ? PANELS[current.panel] : null;
    const goBack = () => onNavigate('ERP Modules');
    const tabs = visible.length > 1 ? <Tabs tabs={visible.map((tab) => tab.title)} value={current.title} onChange={setTitle} /> : null;

    if (current?.resource) {
        return <ResourceManager key={current.resource} api={api} permissions={permissions} resource={current.resource} rowActions={ROW_ACTIONS[current.resource]} header={tabs} title={section.title} onBack={goBack} />;
    }

    return <Page onRefresh={current?.panel === 'Stock' ? () => setRefreshKey((key) => key + 1) : undefined}>
        <TopBar title={section.title} onBack={goBack} />
        {tabs}
        {Panel ? <Panel api={api} permissions={permissions} refreshKey={refreshKey} /> : <EmptyState title="No access" description="You do not have access to any section here." />}
    </Page>;
}

/** Launcher for every ERP section the user may open (the bottom bar's Modules tab). */
function ErpModules({ permissions, onNavigate }) {
    const { colors } = useTheme();
    const items = filterNavigationByPermission(navigationGroups, permissions).find((group) => group.key === 'erp')?.items.filter((item) => SECTIONS[item.label]) ?? [];
    return <Page title="Modules" breadcrumb="Manufacturing ERP" description="Pick a module to open its records.">
        {items.length ? <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: 12 }}>
            {items.map((item) => <TouchableOpacity key={item.label} accessibilityRole="button" activeOpacity={0.8} onPress={() => onNavigate(item.label)} style={{ width: '48%', flexGrow: 1 }}>
                <Card style={{ gap: 10, minHeight: 130 }}>
                    <View style={{ width: 40, height: 40, borderRadius: 12, backgroundColor: colors.primarySoft, alignItems: 'center', justifyContent: 'center' }}><NavIcon name={item.icon} color={colors.primary} size={20} /></View>
                    <Text style={{ color: colors.text, fontSize: 16, fontWeight: '800' }}>{item.title}</Text>
                    <Text style={{ color: colors.muted, fontSize: 12 }} numberOfLines={3}>{SECTIONS[item.label].description}</Text>
                </Card>
            </TouchableOpacity>)}
        </View> : <EmptyState title="No access" description="You do not have access to any ERP module." />}
    </Page>;
}

/** Navigation label (see packages/navigation) -> ERP screen component. */
export const erpScreens = {
    'ERP Dashboard': ErpDashboard,
    'ERP Modules': ErpModules,
    ...Object.fromEntries(Object.entries(SECTIONS).map(([label, section]) => [label, (props) => <ErpSection {...props} section={section} />])),
};
