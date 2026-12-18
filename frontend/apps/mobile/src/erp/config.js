/**
 * ERP sections, tabs and row workflow actions. Mirrors `apps/web/src/pages/erp/ErpPages.jsx`:
 * a new tab or workflow button added there has to be added here as well.
 */
const status = (...allowed) => (row) => allowed.includes(row.status);
const promptText = (name, label, extra = {}) => ({ name, label, type: 'text', ...extra });

export const ROW_ACTIONS = {
    grns: [
        { label: 'Submit', permission: 'submit', when: status('draft'), path: (row) => `grns/${row.id}/submit`, success: 'GRN submitted for QC.' },
        { label: 'Accept', permission: 'accept', when: status('draft', 'qc_pending', 'partly_accepted'), path: (row) => `grns/${row.id}/accept`, confirm: 'Accept this GRN in full and post the stock?', success: 'GRN accepted and stock posted.' },
    ],
    'sales-orders': [
        { label: 'Confirm', permission: 'confirm', when: status('draft'), path: (row) => `sales-orders/${row.id}/confirm`, success: 'Order confirmed (credit checked).' },
        { label: 'Override credit', permission: 'override-credit', when: status('credit_hold'), path: (row) => `sales-orders/${row.id}/override-credit`, success: 'Credit hold overridden.', confirm: 'Override the credit hold on this order?' },
    ],
    dispatches: [
        { label: 'Load bale', permission: 'load', when: status('planned', 'loading'), path: (row) => `dispatches/${row.id}/load`, prompt: [promptText('code', 'Scan or type bale code', { required: true, upper: true, scan: true })], success: 'Bale loaded.' },
        { label: 'Unload bale', permission: 'load', when: status('loading', 'loaded'), path: (row) => `dispatches/${row.id}/unload`, prompt: [{ name: 'bale_id', label: 'Bale', type: 'lookup', lookup: 'bales', required: true }], success: 'Bale unloaded.' },
        { label: 'Create invoice', permission: 'invoice', when: status('loaded'), path: (row) => `dispatches/${row.id}/invoice`, confirm: 'Create the tax invoice and post the stock out?', success: 'Invoice created.' },
        { label: 'Mark delivered', permission: 'deliver', when: status('invoiced'), path: (row) => `dispatches/${row.id}/deliver`, prompt: [promptText('pod_remarks', 'POD remarks')], success: 'Marked as delivered.' },
    ],
    invoices: [
        { label: 'Add IRN', permission: 'einvoice', when: (row) => row.status !== 'cancelled' && !row.irn, path: (row) => `invoices/${row.id}/einvoice`, prompt: [promptText('irn', 'IRN', { required: true }), promptText('ack_no', 'Ack no.'), { name: 'qr_code', label: 'QR code', type: 'textarea' }], success: 'E-invoice details recorded.' },
    ],
    'qc-inspections': [
        { label: 'Decide', permission: 'decide', when: status('pending'), path: (row) => `qc-inspections/${row.id}/decide`, prompt: [{ name: 'decision', label: 'Decision', type: 'select', choices: ['pass', 'hold', 'reject', 'downgrade'], required: true, default: 'pass' }, { name: 'remarks', label: 'Remarks', type: 'textarea' }], success: 'QC decision recorded.' },
    ],
    'reprocess-jobs': [
        { label: 'Complete', permission: 'complete', when: status('draft'), path: (row) => `reprocess-jobs/${row.id}/complete`, confirm: 'Complete this reprocess job and post stock?', success: 'Reprocess completed.' },
    ],
    'pm-schedules': [
        { label: 'Mark done', permission: 'complete', when: status('active'), path: (row) => `pm-schedules/${row.id}/complete`, confirm: 'Record this preventive maintenance as done?', success: 'PM completed; next due date set.' },
    ],
    breakdowns: [
        { label: 'Close', permission: 'close', when: status('open', 'assigned'), path: (row) => `breakdowns/${row.id}/close`, prompt: [{ name: 'root_cause', label: 'Root cause', type: 'textarea', required: true }, { name: 'downtime_minutes', label: 'Downtime (min)', type: 'integer' }], success: 'Breakdown closed.' },
    ],
    'production-entries': [
        { label: 'Submit', permission: 'update', when: status('draft'), path: (row) => `production-entries/${row.id}/submit`, success: 'Entry submitted.' },
        { label: 'Verify', permission: 'verify', when: status('draft', 'submitted'), path: (row) => `production-entries/${row.id}/verify`, confirm: 'Verify this entry and post the stock movements?', success: 'Entry verified; stock posted.' },
    ],
};

/** A tab is `{ title, resource }` for a catalog list, or `{ title, panel, permission }` for a custom screen. */
const list = (title, resource) => ({ title, resource });
const panel = (title, permission) => ({ title, panel: title, permission });

export const SECTIONS = {
    'ERP Masters': { title: 'Masters', description: 'Items, parties, machines, bag specifications, recipes and BOMs.', tabs: [list('Items', 'items'), list('Item groups', 'item-groups'), list('Parties', 'parties'), list('Stores', 'stores'), list('Work centres', 'work-centres'), list('Machines', 'machines'), list('Bag specs', 'bag-specs'), list('Recipes', 'recipes'), list('BOMs', 'boms'), list('UOMs', 'uoms'), list('Reason codes', 'reason-codes'), list('Cost rates', 'cost-rates'), list('QC plans', 'qc-plans')] },
    'ERP Sales': { title: 'Sales', description: 'Enquiry to quotation, order, invoice and receipt.', tabs: [list('Enquiries', 'enquiries'), list('Quotations', 'quotations'), list('Sales orders', 'sales-orders'), list('Invoices', 'invoices'), list('Receipts', 'receipts')] },
    'ERP Purchase': { title: 'Purchase', description: 'Indents, purchase orders, gate entry and goods receipt.', tabs: [list('Indents', 'indents'), list('Purchase orders', 'purchase-orders'), list('Gate entries', 'gate-entries'), list('GRNs', 'grns'), list('Purchase bills', 'purchase-bills'), list('Granule prices', 'granule-prices')] },
    'ERP Inventory': { title: 'Inventory', description: 'Stock balances, lots, barcodes and traceability.', tabs: [panel('Stock', 'erp.stock.view'), list('Lots', 'lots'), list('Ledger', 'stock-ledger'), panel('Traceability', 'erp.traceability.view')] },
    'ERP Planning': { title: 'Planning', description: 'Backward planning, material requirements and work orders.', tabs: [panel('Planner', 'erp.planning.view'), list('Work orders', 'work-orders')] },
    'ERP Production': { title: 'Production', description: 'Extrusion, weaving, stitching and packing entries with bobbin, roll and bale outputs.', tabs: [panel('New entry', 'erp.production-entries.create'), list('Entries', 'production-entries'), list('Bobbins', 'bobbins'), list('Fabric rolls', 'fabric-rolls'), list('Bales', 'bales'), list('Reprocessing', 'reprocess-jobs')] },
    'ERP Quality': { title: 'Quality', description: 'Inspection plans, inspections and quality holds.', tabs: [list('Inspections', 'qc-inspections'), list('Plans', 'qc-plans')] },
    'ERP Maintenance': { title: 'Maintenance', description: 'Preventive maintenance, breakdowns and downtime.', tabs: [list('PM schedules', 'pm-schedules'), list('Breakdowns', 'breakdowns'), list('Downtime', 'downtime-entries')] },
    'ERP Dispatch': { title: 'Dispatch', description: 'Bale-scan loading, invoicing and delivery.', tabs: [list('Dispatches', 'dispatches'), list('Invoices', 'invoices'), list('Receipts', 'receipts')] },
    'ERP Costing': { title: 'Costing & reports', description: 'Standard cost, quotes, price simulation and management reports.', tabs: [panel('Costing', 'erp.costing.view'), panel('Reports', 'erp.reports.view')] },
};
