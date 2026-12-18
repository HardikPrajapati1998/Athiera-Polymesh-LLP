import React, { useState } from 'react';
import { View } from 'react-native';
import { EmptyState, PageHeading } from '../components.js';
import { Page, Tabs } from '../hrms/kit.js';
import { ROW_ACTIONS, SECTIONS } from './config.js';
import { CostingPanel, DashboardPanel, PlanningPanel, ReportsPanel, StockPanel, TraceabilityPanel } from './panels.js';
import ProductionEntry from './ProductionEntry.js';
import ResourceManager from './ResourceManager.js';

const PANELS = { Stock: StockPanel, Traceability: TraceabilityPanel, Planner: PlanningPanel, 'New entry': ProductionEntry, Costing: CostingPanel, Reports: ReportsPanel };

function ErpDashboard({ api, permissions, onNavigate }) {
    const [refreshKey, setRefreshKey] = useState(0);
    return <Page title="Plant dashboard" breadcrumb="Manufacturing ERP" description="Orders, production, stock and receivables at a glance." onRefresh={() => setRefreshKey((key) => key + 1)}>
        <DashboardPanel api={api} permissions={permissions} onNavigate={onNavigate} refreshKey={refreshKey} />
    </Page>;
}

function ErpSection({ api, permissions, section }) {
    const visible = section.tabs.filter((tab) => permissions.includes(tab.resource ? `erp.${tab.resource}.view` : tab.permission));
    const [title, setTitle] = useState(visible[0]?.title);
    const [refreshKey, setRefreshKey] = useState(0);
    const current = visible.find((tab) => tab.title === title) ?? visible[0];
    const Panel = current?.panel ? PANELS[current.panel] : null;
    const header = <View style={{ gap: 8 }}>
        <PageHeading breadcrumb="Manufacturing ERP" title={section.title} description={section.description} />
        {visible.length > 1 ? <Tabs tabs={visible.map((tab) => tab.title)} value={current.title} onChange={setTitle} /> : null}
    </View>;

    if (current?.resource) {
        return <ResourceManager key={current.resource} api={api} permissions={permissions} resource={current.resource} rowActions={ROW_ACTIONS[current.resource]} header={header} />;
    }

    return <Page onRefresh={current?.panel === 'Stock' ? () => setRefreshKey((key) => key + 1) : undefined}>
        {header}
        {Panel ? <Panel api={api} permissions={permissions} refreshKey={refreshKey} /> : <EmptyState title="No access" description="You do not have access to any section here." />}
    </Page>;
}

/** Navigation label (see packages/navigation) -> ERP screen component. */
export const erpScreens = {
    'ERP Dashboard': ErpDashboard,
    ...Object.fromEntries(Object.entries(SECTIONS).map(([label, section]) => [label, (props) => <ErpSection {...props} section={section} />])),
};
