<?php

namespace App\Modules\ERP\Support;

use App\Modules\ERP\Support\Field as F;

/**
 * Single source of truth for every ERP resource: table, fields, validation, filters, status flow and permission module.
 *
 * Resource modes:
 *  - master:   CRUD with is_active and soft deletes (delete permission applies)
 *  - document: CRUD without delete; numbered; moves through statuses and is cancelled, never deleted
 *  - readonly: listed/shown only; rows are created by workflow services (stock ledger, bobbins, rolls, bales, lots)
 *  - lookup:   read-only reference to HRMS data (plants, employees, shifts) used for pickers only
 *
 * @phpstan-type FieldDef array<string, mixed>
 * @phpstan-type ResourceDef array{key: string, module: string, mode: string, title: string, singular: string, table: string, label: list<string>, fields: list<array<string, mixed>>, search: list<string>, filters: list<string>, columns: list<string>, number: array{column: string, prefix: string}|null, statuses: list<string>, transitions: array<string, array<string, string>>, lines: array<string, mixed>|null, actions: list<string>, order: array{0: string, 1: string}, owned: bool}
 */
final class ResourceCatalog
{
    public const STAGES = ['extrusion', 'weaving', 'stitching', 'packing'];

    public const QC_STATUSES = ['pending', 'pass', 'hold', 'reject', 'downgrade'];

    /** @var array<string, array<string, mixed>>|null */
    private static ?array $cache = null;

    /**
     * @return array<string, array<string, mixed>>
     */
    public static function all(): array
    {
        return self::$cache ??= self::build();
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function find(string $key): ?array
    {
        return self::all()[$key] ?? null;
    }

    /**
     * @param  list<array<string, mixed>>  $fields
     * @param  array<string, mixed>  $o
     * @return array<string, mixed>
     */
    private static function def(string $key, string $module, string $mode, string $title, string $singular, string $table, array $fields, array $o = []): array
    {
        $document = $mode === 'document';
        $isPlantLinked = $document && ! ($o['no_plant'] ?? false);

        if ($isPlantLinked) {
            $fields[] = F::lookup('plant_id', 'Plant', 'plants');
        }

        return [
            'key' => $key, 'module' => $module, 'mode' => $mode, 'title' => $title, 'singular' => $singular, 'table' => $table,
            'label' => $o['label'] ?? ['name'], 'fields' => $fields,
            'search' => $o['search'] ?? [], 'filters' => $o['filters'] ?? [], 'columns' => $o['columns'] ?? [],
            'number' => $o['number'] ?? null, 'statuses' => $o['statuses'] ?? [], 'transitions' => $o['transitions'] ?? [],
            'lines' => $o['lines'] ?? null, 'actions' => $o['actions'] ?? [], 'order' => $o['order'] ?? ['id', 'desc'],
            'plant' => $isPlantLinked, 'no_update' => $o['no_update'] ?? false,
            'editable' => $o['editable'] ?? array_values(array_unique(array_filter(['draft', ($o['statuses'] ?? [])[0] ?? null]))), 'writes' => $o['writes'] ?? ($mode === 'master' || $document),
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $fields
     * @return array<string, mixed>
     */
    private static function lines(string $table, string $foreignKey, array $fields): array
    {
        return ['table' => $table, 'fk' => $foreignKey, 'fields' => $fields];
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private static function build(): array
    {
        $partyTypes = ['customer', 'supplier', 'transporter', 'job_worker', 'agent'];
        $itemTypes = ['raw_material', 'additive', 'consumable', 'packing', 'spare', 'semi_finished', 'finished_goods', 'scrap', 'reprocessed'];
        $uoms = ['kg', 'meter', 'piece', 'roll', 'bobbin', 'bale', 'litre', 'set'];
        $stages = self::STAGES;
        $machineTypes = ['extruder', 'loom', 'cutting', 'stitching', 'printing', 'reprocessing', 'other'];

        $defs = [
            // ---------------------------------------------------------------- Lookup-only HRMS references
            self::def('plants', 'masters', 'lookup', 'Plants', 'Plant', 'hrms_branches', [], ['label' => ['code', 'name']]),
            self::def('companies', 'masters', 'lookup', 'Companies', 'Company', 'hrms_companies', [], ['label' => ['code', 'name']]),
            self::def('employees', 'masters', 'lookup', 'Employees', 'Employee', 'hrms_employees', [], ['label' => ['employee_code', 'first_name', 'last_name']]),
            self::def('shifts', 'masters', 'lookup', 'Shifts', 'Shift', 'hrms_shifts', [], ['label' => ['code', 'name']]),

            // ---------------------------------------------------------------- Masters
            self::def('uoms', 'masters', 'master', 'Units of measure', 'Unit', 'erp_uoms', [
                F::text('code', 'Code', true, 20, true, true), F::text('name', 'Name', true, 80), F::checkbox('is_active', 'Active', true),
            ], ['search' => ['code', 'name'], 'columns' => ['code', 'name'], 'label' => ['code'], 'order' => ['code', 'asc']]),
            self::def('item-groups', 'masters', 'master', 'Item groups', 'Item group', 'erp_item_groups', [
                F::text('code', 'Code', true, 30, true, true), F::text('name', 'Name', true, 120), F::select('type', 'Type', $itemTypes, true), F::checkbox('is_active', 'Active', true),
            ], ['search' => ['code', 'name'], 'filters' => ['type'], 'columns' => ['code', 'name', 'type'], 'label' => ['code', 'name'], 'order' => ['code', 'asc']]),
            self::def('items', 'masters', 'master', 'Items', 'Item', 'erp_items', [
                F::text('code', 'Item code', true, 40, true, true), F::text('name', 'Name', true), F::lookup('item_group_id', 'Item group', 'item-groups', true),
                F::text('hsn_code', 'HSN code', false, 20), F::number('gst_rate', 'GST %', false, 0, 100), F::select('base_uom', 'Primary unit', $uoms, true, 'kg'),
                F::select('alt_uom', 'Alternate unit', $uoms), F::number('alt_uom_factor', 'Alt. unit factor (base per alt)'),
                F::number('reorder_level', 'Reorder level'), F::number('min_qty', 'Min stock'), F::number('max_qty', 'Max stock'),
                F::integer('shelf_life_days', 'Shelf life (days)'), F::text('grade', 'Grade', false, 60), F::number('mfi', 'MFI (melt flow index)'), F::checkbox('is_active', 'Active', true),
            ], ['search' => ['code', 'name', 'hsn_code'], 'filters' => ['item_group_id'], 'columns' => ['code', 'name', 'item_group_id', 'base_uom', 'gst_rate'], 'label' => ['code', 'name'], 'order' => ['code', 'asc']]),
            self::def('parties', 'masters', 'master', 'Parties', 'Party', 'erp_parties', [
                F::select('type', 'Type', $partyTypes, true), F::text('code', 'Code', true, 40, true, true), F::text('name', 'Name', true),
                F::text('gstin', 'GSTIN', false, 20, false, true), F::text('pan', 'PAN', false, 12, false, true), F::text('state_code', 'State code', false, 4),
                F::number('credit_limit', 'Credit limit'), F::integer('credit_days', 'Credit days'), F::number('commission_percent', 'Commission %', false, 0, 100),
                F::text('contact_person', 'Contact person', false, 120), F::text('phone', 'Phone', false, 30), F::text('email', 'Email'), F::text('city', 'City', false, 100), F::text('state', 'State', false, 100),
                F::textarea('address', 'Address'), F::text('bank_details', 'Bank details', false, 255), F::checkbox('is_active', 'Active', true),
            ], ['search' => ['code', 'name', 'gstin'], 'filters' => ['type'], 'columns' => ['code', 'name', 'type', 'gstin', 'credit_limit'], 'label' => ['code', 'name'], 'order' => ['name', 'asc']]),
            self::def('stores', 'masters', 'master', 'Stores', 'Store', 'erp_stores', [
                F::text('code', 'Code', true, 30, true, true), F::text('name', 'Name', true, 120),
                F::select('type', 'Type', ['raw_material', 'consumables', 'tape_wip', 'fabric_wip', 'stitched_wip', 'finished_goods', 'scrap', 'spares'], true),
                F::lookup('plant_id', 'Plant', 'plants'), F::checkbox('is_active', 'Active', true),
            ], ['search' => ['code', 'name'], 'filters' => ['type'], 'columns' => ['code', 'name', 'type'], 'label' => ['code', 'name'], 'order' => ['code', 'asc']]),
            self::def('work-centres', 'masters', 'master', 'Work centres', 'Work centre', 'erp_work_centres', [
                F::text('code', 'Code', true, 30, true, true), F::text('name', 'Name', true, 120),
                F::select('type', 'Type', ['extrusion', 'weaving', 'cutting', 'stitching', 'printing', 'packing', 'recycling'], true), F::lookup('plant_id', 'Plant', 'plants'), F::checkbox('is_active', 'Active', true),
            ], ['search' => ['code', 'name'], 'filters' => ['type'], 'columns' => ['code', 'name', 'type'], 'label' => ['code', 'name'], 'order' => ['code', 'asc']]),
            self::def('machines', 'masters', 'master', 'Machines', 'Machine', 'erp_machines', [
                F::text('code', 'Code', true, 30, true, true), F::text('name', 'Name', true, 150), F::lookup('work_centre_id', 'Work centre', 'work-centres'),
                F::select('type', 'Type', $machineTypes, true), F::number('capacity_per_hour', 'Capacity / hour'), F::select('capacity_uom', 'Capacity unit', ['kg', 'meter', 'piece'], false, 'kg'),
                F::number('max_width_cm', 'Max width (cm)'), F::integer('shuttles', 'Shuttles'), F::number('kw_load', 'Power load (kW)'),
                F::text('make', 'Make', false, 80), F::text('model', 'Model', false, 80), F::text('serial_no', 'Serial no.', false, 80),
                F::date('installed_on', 'Installed on'), F::date('warranty_until', 'Warranty until'), F::checkbox('is_active', 'Active', true),
            ], ['search' => ['code', 'name'], 'filters' => ['type'], 'columns' => ['code', 'name', 'type', 'capacity_per_hour'], 'label' => ['code', 'name'], 'order' => ['code', 'asc']]),
            self::def('bag-specs', 'masters', 'master', 'Bag specifications', 'Bag spec', 'erp_bag_specs', [
                F::text('spec_code', 'Spec code', true, 50, false, true), F::integer('version', 'Version', false, 1), F::lookup('customer_id', 'Customer (blank = standard)', 'parties'),
                F::lookup('fg_item_id', 'Finished goods item', 'items'),
                F::number('width_cm', 'Width (cm)', true, 0.01), F::number('length_cm', 'Length (cm)', true, 0.01), F::select('mesh_type', 'Mesh type', ['leno', 'raschel', 'tubular', 'flat'], true, 'leno'),
                F::number('fabric_width_cm', 'Fabric width (cm)'), F::integer('ppi', 'Mesh count (PPI)'), F::integer('tape_denier', 'Tape denier'), F::number('tape_width_mm', 'Tape width (mm)'),
                F::number('bag_weight_g', 'Bag weight (g)', true, 0.01), F::text('colour', 'Colour', false, 60), F::number('uv_percent', 'UV %', false, 0, 100), F::integer('uv_hours', 'UV hours'),
                F::number('swl_kg', 'Safe working load (kg)'), F::text('drawstring_type', 'Drawstring', false, 60), F::text('label_type', 'Label', false, 60),
                F::integer('print_colours', 'Print colours', false, 0, 12), F::text('artwork_file', 'Artwork file', false, 255), F::text('stitch_type', 'Bottom stitch / hem', false, 60),
                F::integer('bags_per_bundle', 'Bags per bundle', false, 1), F::integer('bundles_per_bale', 'Bundles per bale', false, 1),
                F::select('approval_status', 'Approval', ['draft', 'approved', 'rejected'], false, 'draft'), F::checkbox('is_active', 'Active', true),
            ], ['search' => ['spec_code', 'colour'], 'filters' => ['customer_id', 'approval_status', 'mesh_type'], 'columns' => ['spec_code', 'version', 'customer_id', 'width_cm', 'length_cm', 'bag_weight_g', 'approval_status'], 'label' => ['spec_code'], 'order' => ['spec_code', 'asc']]),
            self::def('recipes', 'masters', 'master', 'Recipes (granule mix)', 'Recipe', 'erp_recipes', [
                F::text('code', 'Code', true, 40, false, true), F::text('tape_type', 'Tape type', true, 80), F::integer('version', 'Version', false, 1), F::date('effective_from', 'Effective from', true), F::checkbox('is_active', 'Active', true),
            ], ['search' => ['code', 'tape_type'], 'columns' => ['code', 'tape_type', 'version', 'effective_from'], 'label' => ['code', 'tape_type'], 'order' => ['code', 'asc'],
                'lines' => self::lines('erp_recipe_lines', 'recipe_id', [F::lookup('item_id', 'Granule / additive', 'items', true), F::number('percent', 'Percent', true, 0.001, 100)])]),
            self::def('boms', 'masters', 'master', 'Bill of materials', 'BOM line', 'erp_boms', [
                F::lookup('bag_spec_id', 'Bag spec', 'bag-specs', true), F::select('stage', 'Stage', $stages, true), F::lookup('input_item_id', 'Input item', 'items', true),
                F::number('qty_per_unit', 'Qty per output unit', true, 0), F::select('uom', 'Unit', $uoms, true, 'kg'), F::number('std_wastage_percent', 'Std wastage %', false, 0, 99.99), F::checkbox('is_active', 'Active', true),
            ], ['filters' => ['bag_spec_id', 'stage'], 'columns' => ['bag_spec_id', 'stage', 'input_item_id', 'qty_per_unit', 'std_wastage_percent'], 'order' => ['bag_spec_id', 'asc']]),
            self::def('reason-codes', 'masters', 'master', 'Defect / wastage / downtime codes', 'Reason code', 'erp_reason_codes', [
                F::select('kind', 'Kind', ['wastage', 'defect', 'downtime', 'rejection'], true), F::text('code', 'Code', true, 30, false, true), F::text('name', 'Name', true, 150),
                F::lookup('scrap_item_id', 'Scrap item (wastage kind)', 'items'), F::checkbox('is_active', 'Active', true),
            ], ['search' => ['code', 'name'], 'filters' => ['kind'], 'columns' => ['kind', 'code', 'name'], 'label' => ['code', 'name'], 'order' => ['code', 'asc']]),
            self::def('cost-rates', 'costing', 'master', 'Conversion cost rates', 'Cost rate', 'erp_cost_rates', [
                F::select('stage', 'Stage', $stages, true), F::select('component', 'Component', ['power', 'labour', 'overhead', 'consumables', 'packing', 'freight'], true),
                F::number('rate_per_kg', 'Rate per kg', true), F::date('effective_from', 'Effective from', true), F::checkbox('is_active', 'Active', true),
            ], ['filters' => ['stage', 'component'], 'columns' => ['stage', 'component', 'rate_per_kg', 'effective_from'], 'order' => ['effective_from', 'desc']]),

            // ---------------------------------------------------------------- Sales & CRM
            self::def('enquiries', 'sales', 'document', 'Enquiries', 'Enquiry', 'erp_enquiries', [
                F::lookup('party_id', 'Customer', 'parties'), F::text('contact_name', 'Contact name', false, 150), F::text('contact_phone', 'Contact phone', false, 30),
                F::select('source', 'Source', ['direct', 'exhibition', 'indiamart', 'dealer', 'export_agent', 'website'], true, 'direct'), F::lookup('bag_spec_id', 'Bag spec', 'bag-specs'),
                F::integer('qty_bags', 'Qty (bags)'), F::date('followup_date', 'Follow-up date'), F::text('lost_reason', 'Lost reason'), F::textarea('notes', 'Notes'),
            ], ['number' => ['column' => 'enquiry_no', 'prefix' => 'ENQ'], 'statuses' => ['new', 'sample', 'quoted', 'won', 'lost', 'cancelled'], 'search' => ['enquiry_no', 'contact_name'], 'filters' => ['status', 'source', 'party_id'],
                'columns' => ['enquiry_no', 'party_id', 'source', 'qty_bags', 'followup_date', 'status'], 'label' => ['enquiry_no'],
                'transitions' => ['new' => ['sample' => 'update', 'quoted' => 'update', 'lost' => 'update'], 'sample' => ['quoted' => 'update', 'lost' => 'update'], 'quoted' => ['won' => 'update', 'lost' => 'update']]]),
            self::def('quotations', 'sales', 'document', 'Quotations', 'Quotation', 'erp_quotations', [
                F::lookup('party_id', 'Customer', 'parties', true), F::lookup('enquiry_id', 'Enquiry', 'enquiries'), F::date('quote_date', 'Quote date', true), F::date('valid_till', 'Valid till'),
                F::text('payment_terms', 'Payment terms'), F::text('freight_terms', 'Freight terms'), F::textarea('notes', 'Notes'),
                F::readonly(F::number('total_amount', 'Total')), F::readonly(F::integer('revision', 'Revision')),
            ], ['number' => ['column' => 'quotation_no', 'prefix' => 'QT'], 'statuses' => ['draft', 'pending_approval', 'sent', 'won', 'lost', 'expired', 'cancelled'],
                'search' => ['quotation_no'], 'filters' => ['status', 'party_id'], 'columns' => ['quotation_no', 'party_id', 'quote_date', 'valid_till', 'total_amount', 'status'], 'label' => ['quotation_no'],
                'transitions' => ['draft' => ['pending_approval' => 'update', 'sent' => 'update'], 'pending_approval' => ['sent' => 'approve', 'draft' => 'approve'], 'sent' => ['won' => 'update', 'lost' => 'update', 'expired' => 'update']],
                'lines' => self::lines('erp_quotation_lines', 'quotation_id', [
                    F::lookup('bag_spec_id', 'Bag spec', 'bag-specs', true), F::integer('qty_bags', 'Qty (bags)', true, 1), F::number('qty_kg', 'Qty (kg)'),
                    F::number('rate_per_bag', 'Rate / bag'), F::number('rate_per_kg', 'Rate / kg'), F::readonly(F::number('amount', 'Amount')), F::json('cost_snapshot', 'Cost snapshot'),
                ])]),
            self::def('sales-orders', 'sales', 'document', 'Sales orders', 'Sales order', 'erp_sales_orders', [
                F::lookup('party_id', 'Customer', 'parties', true), F::lookup('quotation_id', 'Quotation', 'quotations'), F::date('so_date', 'Order date', true), F::text('customer_po_no', 'Customer PO no.', false, 60),
                F::text('payment_terms', 'Payment terms'), F::text('freight_terms', 'Freight terms'), F::textarea('notes', 'Notes'), F::readonly(F::number('total_amount', 'Total')),
            ], ['number' => ['column' => 'so_no', 'prefix' => 'SO'], 'statuses' => ['draft', 'credit_hold', 'confirmed', 'in_production', 'partly_dispatched', 'completed', 'closed_short', 'cancelled'],
                'search' => ['so_no', 'customer_po_no'], 'filters' => ['status', 'party_id'], 'columns' => ['so_no', 'party_id', 'so_date', 'total_amount', 'status'], 'label' => ['so_no'],
                'actions' => ['confirm', 'override-credit'], 'transitions' => ['confirmed' => ['in_production' => 'update', 'closed_short' => 'update'], 'in_production' => ['closed_short' => 'update'], 'partly_dispatched' => ['closed_short' => 'update']],
                'lines' => self::lines('erp_sales_order_lines', 'sales_order_id', [
                    F::lookup('bag_spec_id', 'Bag spec', 'bag-specs', true), F::integer('qty_bags', 'Qty (bags)', true, 1), F::number('qty_kg', 'Qty (kg)'), F::number('rate', 'Rate', true),
                    F::select('rate_basis', 'Rate basis', ['bag', 'kg'], true, 'bag'), F::date('delivery_date', 'Delivery date'), F::readonly(F::number('amount', 'Amount')), F::readonly(F::integer('dispatched_bags', 'Dispatched')),
                ])]),
            self::def('invoices', 'sales', 'document', 'Tax invoices', 'Invoice', 'erp_invoices', [
                F::readonly(F::lookup('party_id', 'Customer', 'parties')), F::readonly(F::lookup('sales_order_id', 'Sales order', 'sales-orders')), F::readonly(F::date('invoice_date', 'Invoice date')), F::date('due_date', 'Due date'),
                F::text('irn', 'IRN', false, 80), F::text('ack_no', 'Ack no.', false, 40), F::textarea('qr_code', 'QR code data'), F::number('tcs', 'TCS'),
                F::readonly(F::number('taxable_value', 'Taxable value')), F::readonly(F::number('cgst', 'CGST')), F::readonly(F::number('sgst', 'SGST')), F::readonly(F::number('igst', 'IGST')),
                F::readonly(F::number('total_amount', 'Total')), F::readonly(F::number('paid_amount', 'Paid')),
            ], ['number' => ['column' => 'invoice_no', 'prefix' => 'INV'], 'statuses' => ['draft', 'einvoiced', 'partly_paid', 'paid', 'cancelled'],
                'search' => ['invoice_no', 'irn'], 'filters' => ['status', 'party_id'], 'columns' => ['invoice_no', 'party_id', 'invoice_date', 'total_amount', 'paid_amount', 'status'], 'label' => ['invoice_no'],
                'actions' => ['einvoice', 'cancel'], 'writes' => false, 'transitions' => [],
                'lines' => self::lines('erp_invoice_lines', 'invoice_id', [F::text('description', 'Description'), F::text('hsn_code', 'HSN'), F::integer('qty_bags', 'Bags'), F::number('qty_kg', 'Kg'), F::number('rate', 'Rate'), F::number('taxable_value', 'Taxable'), F::number('gst_rate', 'GST %')])]),
            self::def('receipts', 'sales', 'document', 'Receipts', 'Receipt', 'erp_receipts', [
                F::lookup('party_id', 'Customer', 'parties', true), F::lookup('invoice_id', 'Invoice', 'invoices'), F::date('receipt_date', 'Receipt date', true), F::number('amount', 'Amount', true, 0.01),
                F::select('mode', 'Mode', ['bank', 'cash', 'cheque', 'upi'], true, 'bank'), F::text('reference', 'Reference', false, 100),
            ], ['number' => ['column' => 'receipt_no', 'prefix' => 'RCP'], 'statuses' => ['posted', 'cancelled'], 'search' => ['receipt_no', 'reference'], 'filters' => ['party_id', 'status'],
                'columns' => ['receipt_no', 'party_id', 'invoice_id', 'receipt_date', 'amount', 'status'], 'label' => ['receipt_no'], 'no_update' => true]),

            // ---------------------------------------------------------------- Purchase
            self::def('indents', 'purchase', 'document', 'Purchase indents', 'Indent', 'erp_indents', [
                F::date('indent_date', 'Indent date', true), F::text('department', 'Department', false, 80), F::select('priority', 'Priority', ['low', 'normal', 'high', 'urgent'], true, 'normal'), F::textarea('notes', 'Notes'),
            ], ['number' => ['column' => 'indent_no', 'prefix' => 'IND'], 'statuses' => ['draft', 'pending_approval', 'approved', 'ordered', 'rejected', 'cancelled'], 'search' => ['indent_no', 'department'],
                'filters' => ['status', 'priority'], 'columns' => ['indent_no', 'indent_date', 'department', 'priority', 'status'], 'label' => ['indent_no'],
                'transitions' => ['draft' => ['pending_approval' => 'update'], 'pending_approval' => ['approved' => 'approve', 'rejected' => 'approve'], 'approved' => ['ordered' => 'update']],
                'lines' => self::lines('erp_indent_lines', 'indent_id', [F::lookup('item_id', 'Item', 'items', true), F::number('qty', 'Qty', true, 0.001), F::date('required_by', 'Required by'), F::text('notes', 'Notes', false, 255)])]),
            self::def('purchase-orders', 'purchase', 'document', 'Purchase orders', 'Purchase order', 'erp_purchase_orders', [
                F::lookup('supplier_id', 'Supplier', 'parties', true), F::lookup('indent_id', 'Indent', 'indents'), F::date('po_date', 'PO date', true), F::date('delivery_date', 'Delivery date'),
                F::text('payment_terms', 'Payment terms'), F::number('freight_amount', 'Freight'), F::textarea('terms', 'Terms'), F::readonly(F::number('total_amount', 'Total')), F::readonly(F::integer('version', 'Version')),
            ], ['number' => ['column' => 'po_no', 'prefix' => 'PO'], 'statuses' => ['draft', 'pending_approval', 'approved', 'partly_received', 'received', 'closed_short', 'cancelled'], 'search' => ['po_no'],
                'filters' => ['status', 'supplier_id'], 'columns' => ['po_no', 'supplier_id', 'po_date', 'total_amount', 'status'], 'label' => ['po_no'],
                'transitions' => ['draft' => ['pending_approval' => 'update'], 'pending_approval' => ['approved' => 'approve', 'draft' => 'approve'], 'partly_received' => ['closed_short' => 'update'], 'approved' => ['closed_short' => 'update']],
                'lines' => self::lines('erp_po_lines', 'purchase_order_id', [F::lookup('item_id', 'Item', 'items', true), F::number('qty', 'Qty', true, 0.001), F::number('rate', 'Rate', true), F::number('tax_rate', 'Tax %', false, 0, 100), F::readonly(F::number('received_qty', 'Received'))])]),
            self::def('gate-entries', 'purchase', 'document', 'Gate entry & weighbridge', 'Gate entry', 'erp_gate_entries', [
                F::date('entry_date', 'Date', true), F::lookup('supplier_id', 'Supplier', 'parties'), F::text('vehicle_no', 'Vehicle no.', true, 30, false, true), F::text('challan_no', 'Challan no.', false, 60),
                F::number('invoice_weight_kg', 'Invoice weight (kg)'), F::number('gross_kg', 'Gross (kg)'), F::number('tare_kg', 'Tare (kg)'), F::readonly(F::number('net_kg', 'Net (kg)')), F::readonly(F::checkbox('shortage_flag', 'Shortage')),
            ], ['number' => ['column' => 'gate_no', 'prefix' => 'GATE'], 'statuses' => ['open', 'received', 'cancelled'], 'search' => ['gate_no', 'vehicle_no', 'challan_no'], 'filters' => ['status', 'supplier_id'],
                'columns' => ['gate_no', 'entry_date', 'supplier_id', 'vehicle_no', 'net_kg', 'shortage_flag', 'status'], 'label' => ['gate_no', 'vehicle_no']]),
            self::def('grns', 'purchase', 'document', 'Goods receipt notes', 'GRN', 'erp_grns', [
                F::date('grn_date', 'GRN date', true), F::lookup('supplier_id', 'Supplier', 'parties', true), F::lookup('purchase_order_id', 'Purchase order', 'purchase-orders'), F::lookup('gate_entry_id', 'Gate entry', 'gate-entries'),
                F::lookup('store_id', 'Store (default: raw material)', 'stores'), F::text('invoice_no', 'Supplier invoice no.', false, 60), F::date('invoice_date', 'Invoice date'),
                F::number('weighbridge_net_kg', 'Weighbridge net (kg)'), F::textarea('notes', 'Notes'),
            ], ['number' => ['column' => 'grn_no', 'prefix' => 'GRN'], 'statuses' => ['draft', 'qc_pending', 'accepted', 'partly_accepted', 'rejected', 'cancelled'], 'search' => ['grn_no', 'invoice_no'],
                'filters' => ['status', 'supplier_id'], 'columns' => ['grn_no', 'grn_date', 'supplier_id', 'invoice_no', 'status'], 'label' => ['grn_no'], 'actions' => ['accept', 'submit'],
                'lines' => self::lines('erp_grn_lines', 'grn_id', [F::lookup('po_line_id', 'PO line id', 'po-lines'), F::lookup('item_id', 'Item', 'items', true), F::text('lot_no', 'Lot / batch no.', true, 60), F::integer('bag_count', 'Bags (25 kg)'),
                    F::number('qty_kg', 'Received (kg)', true, 0.001), F::number('rate', 'Rate / kg'), F::readonly(F::number('accepted_kg', 'Accepted (kg)')), F::readonly(F::text('qc_status', 'QC'))])]),
            self::def('purchase-bills', 'purchase', 'document', 'Purchase bills', 'Purchase bill', 'erp_purchase_bills', [
                F::lookup('supplier_id', 'Supplier', 'parties', true), F::lookup('grn_id', 'Goods receipt (GRN)', 'grns', true), F::lookup('purchase_order_id', 'Purchase order', 'purchase-orders'),
                F::text('supplier_bill_no', 'Supplier bill no.', true, 60), F::date('bill_date', 'Bill date', true), F::readonly(F::text('match_status', '3-way match')), F::readonly(F::textarea('match_notes', 'Match notes')),
                F::readonly(F::number('total_amount', 'Total')), F::textarea('notes', 'Notes'),
            ], ['number' => ['column' => 'bill_no', 'prefix' => 'PB'], 'statuses' => ['draft', 'pending_approval', 'approved', 'cancelled'], 'search' => ['bill_no', 'supplier_bill_no'], 'filters' => ['status', 'supplier_id'],
                'columns' => ['bill_no', 'supplier_id', 'supplier_bill_no', 'bill_date', 'total_amount', 'match_status', 'status'], 'label' => ['bill_no'],
                'transitions' => ['draft' => ['pending_approval' => 'update'], 'pending_approval' => ['approved' => 'approve', 'draft' => 'approve']],
                'lines' => self::lines('erp_purchase_bill_lines', 'purchase_bill_id', [F::lookup('item_id', 'Item', 'items', true), F::number('qty_kg', 'Billed (kg)', true, 0.001), F::number('rate', 'Rate / kg', true), F::number('tax_rate', 'Tax %', false, 0, 100), F::readonly(F::number('amount', 'Amount'))])]),
            self::def('granule-prices', 'purchase', 'document', 'Granule price tracking', 'Price', 'erp_granule_prices', [
                F::lookup('item_id', 'Granule grade', 'items', true), F::lookup('supplier_id', 'Supplier', 'parties'), F::date('price_date', 'Price date', true), F::number('rate_per_kg', 'Rate per kg', true, 0.0001),
            ], ['statuses' => ['active', 'cancelled'], 'filters' => ['item_id', 'supplier_id'], 'columns' => ['item_id', 'supplier_id', 'price_date', 'rate_per_kg'], 'order' => ['price_date', 'desc'], 'no_plant' => true]),

            // ---------------------------------------------------------------- Inventory (read-only views over workflow output)
            self::def('lots', 'inventory', 'readonly', 'Lots', 'Lot', 'erp_lots', [
                F::lookup('item_id', 'Item', 'items'), F::text('lot_no', 'Lot no.'), F::text('source_type', 'Source'), F::number('qty_kg', 'Qty kg'), F::number('qty_pcs', 'Qty pcs'), F::number('rate', 'Rate'), F::select('qc_status', 'QC', self::QC_STATUSES),
            ], ['search' => ['lot_no'], 'filters' => ['item_id', 'qc_status', 'source_type'], 'columns' => ['lot_no', 'item_id', 'source_type', 'qty_kg', 'rate', 'qc_status'], 'label' => ['lot_no']]),
            self::def('stock-ledger', 'inventory', 'readonly', 'Stock ledger', 'Ledger entry', 'erp_stock_ledger', [
                F::lookup('item_id', 'Item', 'items'), F::lookup('lot_id', 'Lot', 'lots'), F::lookup('store_id', 'Store', 'stores'), F::text('txn_type', 'Txn type'), F::number('qty_kg_in', 'Kg in'), F::number('qty_kg_out', 'Kg out'),
                F::number('qty_pcs_in', 'Pcs in'), F::number('qty_pcs_out', 'Pcs out'), F::number('rate', 'Rate'), F::number('value', 'Value'),
            ], ['filters' => ['item_id', 'store_id', 'txn_type', 'lot_id'], 'columns' => ['posted_at', 'txn_type', 'item_id', 'store_id', 'qty_kg_in', 'qty_kg_out', 'qty_pcs_in', 'qty_pcs_out', 'value'], 'label' => ['txn_type']]),
            self::def('barcodes', 'inventory', 'readonly', 'Barcodes', 'Barcode', 'erp_barcodes', [
                F::text('code', 'Code'), F::text('entity_type', 'Entity'), F::number('entity_id', 'Entity id'),
            ], ['search' => ['code'], 'filters' => ['entity_type'], 'columns' => ['code', 'entity_type', 'entity_id', 'printed_at'], 'label' => ['code']]),

            // ---------------------------------------------------------------- Planning & production
            self::def('work-orders', 'ppc', 'document', 'Work orders / job cards', 'Work order', 'erp_work_orders', [
                F::lookup('sales_order_line_id', 'Sales order line', 'sales-order-lines'), F::lookup('bag_spec_id', 'Bag spec', 'bag-specs', true), F::select('stage', 'Stage', $stages, true),
                F::lookup('machine_id', 'Machine', 'machines'), F::lookup('recipe_id', 'Recipe (extrusion)', 'recipes'), F::lookup('output_item_id', 'Output item', 'items'),
                F::number('planned_qty', 'Planned qty', true, 0.001), F::select('planned_uom', 'Unit', ['kg', 'meter', 'piece'], true, 'kg'), F::datetime('planned_start', 'Planned start'), F::datetime('planned_end', 'Planned end'),
                F::readonly(F::number('produced_qty', 'Produced')), F::textarea('notes', 'Notes'),
            ], ['number' => ['column' => 'wo_no', 'prefix' => 'WO'], 'statuses' => ['planned', 'released', 'in_progress', 'completed', 'closed_short', 'cancelled'], 'search' => ['wo_no'],
                'filters' => ['status', 'stage', 'machine_id'], 'columns' => ['wo_no', 'stage', 'bag_spec_id', 'machine_id', 'planned_qty', 'produced_qty', 'status'], 'label' => ['wo_no'], 'editable' => ['planned', 'released'], 'actions' => ['generate'],
                'transitions' => ['planned' => ['released' => 'update'], 'released' => ['in_progress' => 'update', 'closed_short' => 'update', 'planned' => 'update'], 'in_progress' => ['completed' => 'update', 'closed_short' => 'update']]]),
            self::def('production-entries', 'production', 'readonly', 'Production entries', 'Production entry', 'erp_production_entries', [
                F::lookup('work_order_id', 'Work order', 'work-orders'), F::lookup('machine_id', 'Machine', 'machines'), F::lookup('shift_id', 'Shift', 'shifts'), F::lookup('operator_id', 'Operator', 'employees'),
                F::date('entry_date', 'Date'), F::number('input_kg', 'Input kg'), F::number('output_kg', 'Output kg'), F::number('output_pcs', 'Output pcs'), F::number('output_meters', 'Output m'), F::number('wastage_kg', 'Wastage kg'),
            ], ['number' => ['column' => 'entry_no', 'prefix' => 'PE'], 'statuses' => ['draft', 'submitted', 'verified', 'cancelled'], 'search' => ['entry_no'], 'filters' => ['status', 'work_order_id', 'machine_id', 'entry_date'],
                'columns' => ['entry_no', 'entry_date', 'work_order_id', 'machine_id', 'input_kg', 'output_kg', 'wastage_kg', 'balance_flag', 'status'], 'label' => ['entry_no'], 'actions' => ['create', 'update', 'verify', 'cancel']]),
            self::def('bobbins', 'production', 'readonly', 'Tape bobbins', 'Bobbin', 'erp_bobbins', [
                F::text('bobbin_no', 'Bobbin no.'), F::number('net_kg', 'Net kg'), F::integer('denier', 'Denier'), F::text('colour', 'Colour'), F::select('status', 'Stock status', ['pending', 'in_stock', 'consumed', 'cancelled']), F::select('qc_status', 'QC', self::QC_STATUSES),
            ], ['search' => ['bobbin_no'], 'filters' => ['status', 'qc_status', 'production_entry_id'], 'columns' => ['bobbin_no', 'net_kg', 'denier', 'colour', 'status', 'qc_status'], 'label' => ['bobbin_no']]),
            self::def('fabric-rolls', 'production', 'readonly', 'Fabric rolls', 'Fabric roll', 'erp_fabric_rolls', [
                F::text('roll_no', 'Roll no.'), F::number('meters', 'Meters'), F::number('net_kg', 'Net kg'), F::number('width_cm', 'Width'), F::number('gsm_actual', 'Actual GSM'), F::select('status', 'Stock status', ['pending', 'in_stock', 'consumed', 'cancelled']), F::select('qc_status', 'QC', self::QC_STATUSES),
            ], ['search' => ['roll_no'], 'filters' => ['status', 'qc_status', 'loom_id', 'production_entry_id'], 'columns' => ['roll_no', 'meters', 'net_kg', 'gsm_actual', 'gsm_alert', 'status', 'qc_status'], 'label' => ['roll_no']]),
            self::def('bales', 'production', 'readonly', 'Bales', 'Bale', 'erp_bales', [
                F::text('bale_no', 'Bale no.'), F::lookup('bag_spec_id', 'Bag spec', 'bag-specs'), F::integer('bag_count', 'Bags'), F::number('gross_kg', 'Gross kg'), F::number('net_kg', 'Net kg'), F::select('status', 'Stock status', ['pending', 'in_stock', 'dispatched', 'cancelled']), F::select('qc_status', 'QC', self::QC_STATUSES),
            ], ['search' => ['bale_no'], 'filters' => ['status', 'qc_status', 'sales_order_line_id', 'dispatch_id', 'bag_spec_id'], 'columns' => ['bale_no', 'bag_spec_id', 'bag_count', 'net_kg', 'status', 'qc_status'], 'label' => ['bale_no']]),
            self::def('downtime-entries', 'production', 'document', 'Downtime log', 'Downtime entry', 'erp_downtime_entries', [
                F::lookup('machine_id', 'Machine', 'machines', true), F::lookup('shift_id', 'Shift', 'shifts'), F::lookup('reason_code_id', 'Reason', 'reason-codes'), F::date('entry_date', 'Date', true), F::integer('minutes', 'Minutes', true, 1), F::text('remarks', 'Remarks', false, 255),
            ], ['statuses' => ['logged', 'cancelled'], 'filters' => ['machine_id', 'reason_code_id'], 'columns' => ['entry_date', 'machine_id', 'reason_code_id', 'minutes'], 'no_plant' => true]),
            self::def('reprocess-jobs', 'production', 'document', 'Scrap reprocessing', 'Reprocess job', 'erp_reprocess_jobs', [
                F::date('job_date', 'Date', true), F::lookup('output_item_id', 'Reprocessed granule item', 'items', true), F::number('output_kg', 'Output (kg)', true, 0), F::readonly(F::number('input_kg', 'Input (kg)')), F::readonly(F::number('loss_kg', 'Loss (kg)')), F::textarea('notes', 'Notes'),
            ], ['number' => ['column' => 'job_no', 'prefix' => 'RPJ'], 'statuses' => ['draft', 'completed', 'cancelled'], 'search' => ['job_no'], 'filters' => ['status'], 'columns' => ['job_no', 'job_date', 'input_kg', 'output_kg', 'loss_kg', 'status'], 'label' => ['job_no'], 'actions' => ['complete'],
                'lines' => self::lines('erp_reprocess_inputs', 'reprocess_job_id', [F::lookup('item_id', 'Scrap item', 'items', true), F::number('qty_kg', 'Qty (kg)', true, 0.001)])]),

            // ---------------------------------------------------------------- Quality
            self::def('qc-plans', 'qc', 'document', 'QC test plans', 'QC plan', 'erp_qc_plans', [
                F::text('name', 'Name', true, 150), F::select('checkpoint', 'Checkpoint', ['incoming', 'consumable', 'tape', 'fabric', 'bag', 'pre_dispatch'], true), F::lookup('item_id', 'Item', 'items'), F::lookup('bag_spec_id', 'Bag spec', 'bag-specs'),
            ], ['statuses' => ['active', 'inactive'], 'search' => ['name'], 'filters' => ['checkpoint', 'status'], 'columns' => ['name', 'checkpoint', 'item_id', 'bag_spec_id', 'status'], 'label' => ['name'], 'no_plant' => true,
                'lines' => self::lines('erp_qc_plan_params', 'qc_plan_id', [F::text('name', 'Parameter', true, 100), F::text('uom', 'Unit', false, 20), F::number('min_value', 'Min', false, null), F::number('max_value', 'Max', false, null), F::text('method', 'Method', false, 120)])]),
            self::def('qc-inspections', 'qc', 'document', 'QC inspections', 'Inspection', 'erp_qc_inspections', [
                F::lookup('qc_plan_id', 'QC plan', 'qc-plans'), F::select('entity_type', 'Inspecting', ['lot', 'bobbin', 'roll', 'bale', 'grn'], true), F::integer('entity_id', 'Entity id', true, 1),
                F::readonly(F::text('decision', 'Decision')), F::textarea('remarks', 'Remarks'),
            ], ['number' => ['column' => 'inspection_no', 'prefix' => 'QCI'], 'statuses' => ['pending', 'decided', 'cancelled'], 'search' => ['inspection_no'], 'filters' => ['status', 'entity_type', 'decision'],
                'columns' => ['inspection_no', 'entity_type', 'entity_id', 'decision', 'status'], 'label' => ['inspection_no'], 'actions' => ['decide'],
                'lines' => self::lines('erp_qc_results', 'qc_inspection_id', [F::lookup('param_id', 'Parameter', 'qc-plan-params'), F::text('param_name', 'Parameter name', false, 100), F::number('value', 'Value', false, null), F::readonly(F::checkbox('in_tolerance', 'In tolerance', true))])]),

            // ---------------------------------------------------------------- Maintenance
            self::def('pm-schedules', 'maintenance', 'document', 'Preventive maintenance', 'PM schedule', 'erp_pm_schedules', [
                F::lookup('machine_id', 'Machine', 'machines', true), F::text('title', 'Task', true, 150), F::integer('frequency_days', 'Every (days)', true, 1), F::date('last_done_on', 'Last done'), F::date('next_due_on', 'Next due'), F::textarea('checklist', 'Checklist'),
            ], ['statuses' => ['active', 'inactive'], 'filters' => ['machine_id', 'status'], 'columns' => ['machine_id', 'title', 'frequency_days', 'last_done_on', 'next_due_on', 'status'], 'label' => ['title'], 'order' => ['next_due_on', 'asc'], 'actions' => ['complete'], 'no_plant' => true]),
            self::def('breakdowns', 'maintenance', 'document', 'Breakdown maintenance', 'Breakdown', 'erp_breakdowns', [
                F::lookup('machine_id', 'Machine', 'machines', true), F::datetime('reported_at', 'Reported at', true), F::textarea('description', 'Problem', true), F::lookup('assigned_to', 'Assigned technician', 'employees'),
                F::datetime('closed_at', 'Closed at'), F::textarea('root_cause', 'Root cause'), F::integer('downtime_minutes', 'Downtime (min)'), F::number('spare_cost', 'Spare cost'),
            ], ['number' => ['column' => 'breakdown_no', 'prefix' => 'BD'], 'statuses' => ['open', 'assigned', 'closed', 'cancelled'], 'search' => ['breakdown_no'], 'filters' => ['status', 'machine_id'],
                'columns' => ['breakdown_no', 'machine_id', 'reported_at', 'downtime_minutes', 'status'], 'label' => ['breakdown_no'], 'actions' => ['close'], 'transitions' => ['open' => ['assigned' => 'update']]]),

            // ---------------------------------------------------------------- Dispatch
            self::def('dispatches', 'dispatch', 'document', 'Dispatches', 'Dispatch', 'erp_dispatches', [
                F::lookup('sales_order_id', 'Sales order', 'sales-orders', true), F::lookup('party_id', 'Customer', 'parties', true), F::lookup('transporter_id', 'Transporter', 'parties'), F::date('dispatch_date', 'Dispatch date', true),
                F::text('vehicle_no', 'Vehicle no.', false, 30, false, true), F::text('driver_name', 'Driver', false, 120), F::text('lr_no', 'LR / bilty no.', false, 60), F::number('freight_amount', 'Freight'),
                F::number('gross_kg', 'Gross weight (kg)'), F::number('tare_kg', 'Tare weight (kg)'), F::text('eway_bill_no', 'E-way bill no.', false, 30), F::datetime('eway_valid_till', 'E-way valid till'), F::text('pod_remarks', 'POD remarks', false, 255),
            ], ['number' => ['column' => 'dispatch_no', 'prefix' => 'DSP'], 'statuses' => ['planned', 'loading', 'loaded', 'invoiced', 'delivered', 'cancelled'], 'search' => ['dispatch_no', 'vehicle_no', 'lr_no'], 'filters' => ['status', 'party_id', 'sales_order_id'],
                'columns' => ['dispatch_no', 'sales_order_id', 'party_id', 'dispatch_date', 'vehicle_no', 'status'], 'label' => ['dispatch_no'], 'actions' => ['load', 'invoice', 'deliver'],
                'transitions' => ['planned' => ['loading' => 'update'], 'loading' => ['loaded' => 'update'], 'invoiced' => ['delivered' => 'update']]]),
        ];

        $keyed = [];
        foreach ($defs as $def) {
            $keyed[$def['key']] = $def;
        }

        // Lookup targets that are not user facing resources, only pickers.
        $keyed['po-lines'] = self::def('po-lines', 'purchase', 'lookup', 'PO lines', 'PO line', 'erp_po_lines', [], ['label' => ['id']]);
        $keyed['sales-order-lines'] = self::def('sales-order-lines', 'sales', 'lookup', 'Sales order lines', 'Sales order line', 'erp_sales_order_lines', [], ['label' => ['id']]);
        $keyed['qc-plan-params'] = self::def('qc-plan-params', 'qc', 'lookup', 'QC parameters', 'QC parameter', 'erp_qc_plan_params', [], ['label' => ['name']]);

        return $keyed;
    }
}
