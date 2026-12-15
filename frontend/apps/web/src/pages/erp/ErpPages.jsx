import React, { useEffect, useMemo, useState } from 'react';
import { PageHeader, Tabs } from '../../components/ui/index.jsx';
import ErpResourceManager from './ErpResourceManager.jsx';
import { CostingPanel, DashboardPanel, PlanningPanel, ProductionEntryPanel, ReportsPanel, StockPanel, TraceabilityPanel } from './ErpPanels.jsx';

const status = (...allowed) => (row) => allowed.includes(row.status);
const promptText = (name, label, extra = {}) => ({ name, label, type: 'text', ...extra });

/** Extra per-row workflow buttons, keyed by resource. */
const ROW_ACTIONS = {
    grns: [
        { label: 'Submit', permission: 'submit', when: status('draft'), path: (row) => `grns/${row.id}/submit`, success: 'GRN submitted for QC.' },
        { label: 'Accept', permission: 'accept', when: status('draft', 'qc_pending', 'partly_accepted'), path: (row) => `grns/${row.id}/accept`, confirm: 'Accept this GRN in full and post the stock?', success: 'GRN accepted and stock posted.' },
    ],
    'sales-orders': [
        { label: 'Confirm', permission: 'confirm', when: status('draft'), path: (row) => `sales-orders/${row.id}/confirm`, success: 'Order confirmed (credit checked).' },
        { label: 'Override credit', permission: 'override-credit', when: status('credit_hold'), path: (row) => `sales-orders/${row.id}/override-credit`, success: 'Credit hold overridden.', confirm: 'Override the credit hold on this order?' },
    ],
    dispatches: [
        { label: 'Load bale', permission: 'load', when: status('planned', 'loading'), path: (row) => `dispatches/${row.id}/load`, prompt: [promptText('code', 'Scan or type bale code', { required: true })], submitLabel: 'Load bale', success: 'Bale loaded.' },
        { label: 'Unload bale', permission: 'load', when: status('loading', 'loaded'), path: (row) => `dispatches/${row.id}/unload`, prompt: [{ name: 'bale_id', label: 'Bale', type: 'lookup', lookup: 'bales', required: true }], submitLabel: 'Unload bale', success: 'Bale unloaded.' },
        { label: 'Create invoice', permission: 'invoice', when: status('loaded'), path: (row) => `dispatches/${row.id}/invoice`, confirm: 'Create the tax invoice and post the stock out?', success: 'Invoice created.' },
        { label: 'Mark delivered', permission: 'deliver', when: status('invoiced'), path: (row) => `dispatches/${row.id}/deliver`, prompt: [promptText('pod_remarks', 'POD remarks')], submitLabel: 'Mark delivered', success: 'Marked as delivered.' },
    ],
    invoices: [
        { label: 'Add IRN', permission: 'einvoice', when: (row) => row.status !== 'cancelled' && !row.irn, path: (row) => `invoices/${row.id}/einvoice`, prompt: [promptText('irn', 'IRN', { required: true }), promptText('ack_no', 'Ack no.'), { name: 'qr_code', label: 'QR code', type: 'textarea' }], submitLabel: 'Save IRN', success: 'E-invoice details recorded.' },
    ],
    'qc-inspections': [
        { label: 'Decide', permission: 'decide', when: status('pending'), path: (row) => `qc-inspections/${row.id}/decide`, prompt: [{ name: 'decision', label: 'Decision', type: 'select', choices: ['pass', 'hold', 'reject', 'downgrade'], required: true, default: 'pass' }, { name: 'remarks', label: 'Remarks', type: 'textarea' }], submitLabel: 'Record decision', success: 'QC decision recorded.' },
    ],
    'reprocess-jobs': [
        { label: 'Complete', permission: 'complete', when: status('draft'), path: (row) => `reprocess-jobs/${row.id}/complete`, confirm: 'Complete this reprocess job and post stock?', success: 'Reprocess completed.' },
    ],
    'pm-schedules': [
        { label: 'Mark done', permission: 'complete', when: status('active'), path: (row) => `pm-schedules/${row.id}/complete`, confirm: 'Record this preventive maintenance as done?', success: 'PM completed; next due date set.' },
    ],
    breakdowns: [
        { label: 'Close', permission: 'close', when: status('open', 'assigned'), path: (row) => `breakdowns/${row.id}/close`, prompt: [{ name: 'root_cause', label: 'Root cause', type: 'textarea' }, { name: 'downtime_minutes', label: 'Downtime (min)', type: 'integer' }], submitLabel: 'Close breakdown', success: 'Breakdown closed.' },
    ],
    'production-entries': [
        { label: 'Submit', permission: 'update', when: status('draft'), path: (row) => `production-entries/${row.id}/submit`, success: 'Entry submitted.' },
        { label: 'Verify', permission: 'verify', when: status('draft', 'submitted'), path: (row) => `production-entries/${row.id}/verify`, confirm: 'Verify this entry and post the stock movements?', success: 'Entry verified; stock posted.' },
    ],
};

const SECTIONS = {
    'ERP Masters': { title: 'Masters', description: 'Items, parties, machines, bag specifications, recipes and BOMs.', tabs: [['Items', 'items'], ['Item groups', 'item-groups'], ['Parties', 'parties'], ['Stores', 'stores'], ['Work centres', 'work-centres'], ['Machines', 'machines'], ['Bag specs', 'bag-specs'], ['Recipes', 'recipes'], ['BOMs', 'boms'], ['UOMs', 'uoms'], ['Reason codes', 'reason-codes'], ['Cost rates', 'cost-rates'], ['QC plans', 'qc-plans']] },
    'ERP Sales': { title: 'Sales', description: 'Enquiry to quotation, order, invoice and receipt.', tabs: [['Enquiries', 'enquiries'], ['Quotations', 'quotations'], ['Sales orders', 'sales-orders'], ['Invoices', 'invoices'], ['Receipts', 'receipts']] },
    'ERP Purchase': { title: 'Purchase', description: 'Indents, purchase orders, gate entry and goods receipt.', tabs: [['Indents', 'indents'], ['Purchase orders', 'purchase-orders'], ['Gate entries', 'gate-entries'], ['GRNs', 'grns'], ['Purchase bills', 'purchase-bills'], ['Granule prices', 'granule-prices']] },
    'ERP Inventory': { title: 'Inventory', description: 'Stock balances, lots, barcodes and traceability.', tabs: [['Stock', null], ['Lots', 'lots'], ['Ledger', 'stock-ledger'], ['Traceability', null]] },
    'ERP Planning': { title: 'Planning', description: 'Backward planning, material requirements and work orders.', tabs: [['Planner', null], ['Work orders', 'work-orders']] },
    'ERP Production': { title: 'Production', description: 'Extrusion, weaving, stitching and packing entries with bobbin, roll and bale outputs.', tabs: [['New entry', null], ['Entries', 'production-entries'], ['Bobbins', 'bobbins'], ['Fabric rolls', 'fabric-rolls'], ['Bales', 'bales'], ['Wastage', 'wastage-entries'], ['Reprocessing', 'reprocess-jobs']] },
    'ERP Quality': { title: 'Quality', description: 'Inspection plans, inspections and quality holds.', tabs: [['Inspections', 'qc-inspections'], ['Plans', 'qc-plans']] },
    'ERP Maintenance': { title: 'Maintenance', description: 'Preventive maintenance, breakdowns and downtime.', tabs: [['PM schedules', 'pm-schedules'], ['Breakdowns', 'breakdowns'], ['Downtime', 'downtime-entries']] },
    'ERP Dispatch': { title: 'Dispatch', description: 'Bale-scan loading, invoicing and delivery.', tabs: [['Dispatches', 'dispatches'], ['Invoices', 'invoices'], ['Receipts', 'receipts']] },
    'ERP Costing': { title: 'Costing & reports', description: 'Standard cost, quotes, price simulation and management reports.', tabs: [['Costing', null], ['Reports', null]] },
};

const PANELS = { Stock: StockPanel, Traceability: TraceabilityPanel, Planner: PlanningPanel, Costing: CostingPanel, Reports: ReportsPanel };

export default function ErpPages({ api, permissions, active, onNavigate }) {
    const [reloadKey, setReloadKey] = useState(0);
    const section = SECTIONS[active];
    const visible = useMemo(() => (section?.tabs ?? []).filter(([label, resource]) => (resource ? permissions.includes(`erp.${resource}.view`) : label === 'New entry' ? permissions.includes('erp.production-entries.create') : label === 'Stock' || label === 'Costing' ? permissions.includes(`erp.${label.toLowerCase()}.view`) : label === 'Traceability' ? permissions.includes('erp.traceability.view') : label === 'Planner' ? permissions.includes('erp.planning.view') : permissions.includes('erp.reports.view'))), [section, permissions]);
    const [tab, setTab] = useState('');
    useEffect(() => { setTab(visible[0]?.[0] ?? ''); }, [active, visible.length]);

    if (active === 'ERP Dashboard') return <section className="space-y-5"><PageHeader eyebrow="Manufacturing ERP" title="Plant dashboard" description="Orders, production, stock and receivables at a glance." /><DashboardPanel api={api} permissions={permissions} onNavigate={onNavigate} /></section>;
    if (!section) return null;

    const current = visible.find(([label]) => label === tab) ?? visible[0];
    const resource = current?.[1];
    const Panel = current && !resource ? (current[0] === 'New entry' ? null : PANELS[current[0]]) : null;

    return <section className="space-y-5">
        <PageHeader eyebrow="Manufacturing ERP" title={section.title} description={section.description} />
        {visible.length > 1 && <Tabs tabs={visible.map(([label]) => label)} active={current?.[0]} onChange={setTab} label={`${section.title} sections`} />}
        {!current ? <p className="text-sm text-slate-500">You do not have access to any section here.</p>
            : resource ? <ErpResourceManager key={`${active}-${resource}`} api={api} permissions={permissions} resource={resource} rowActions={ROW_ACTIONS[resource] ?? []} reloadKey={reloadKey} />
                : current[0] === 'New entry' ? <ProductionEntryPanel api={api} permissions={permissions} onSaved={() => setReloadKey((value) => value + 1)} />
                    : Panel ? <Panel api={api} permissions={permissions} /> : null}
    </section>;
}
