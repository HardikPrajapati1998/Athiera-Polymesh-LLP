<?php

namespace App\Modules\ERP\Access;

use App\Modules\ERP\Support\ResourceCatalog;

/**
 * Single source of truth for ERP modules, permissions and default role grants, derived from the resource catalog.
 *
 * Permission codes follow `erp.{resource}.{action}` and live in the shared `permissions` table; sub-modules are rows in the shared `modules` table.
 */
final class ErpPermissionRegistry
{
    public const MODULE_CODE = 'erp';

    /**
     * @return array<string, array{name: string, icon: string}>
     */
    public static function subModules(): array
    {
        return [
            'dashboard' => ['name' => 'ERP Dashboard', 'icon' => 'overview'],
            'masters' => ['name' => 'Masters & Configuration', 'icon' => 'modules'],
            'sales' => ['name' => 'Sales & CRM', 'icon' => 'bank'],
            'purchase' => ['name' => 'Purchase & Procurement', 'icon' => 'bank'],
            'inventory' => ['name' => 'Inventory & Warehouse', 'icon' => 'modules'],
            'ppc' => ['name' => 'Production Planning', 'icon' => 'overview'],
            'production' => ['name' => 'Shop-floor Production', 'icon' => 'overview'],
            'qc' => ['name' => 'Quality Control', 'icon' => 'audit'],
            'maintenance' => ['name' => 'Maintenance', 'icon' => 'settings'],
            'dispatch' => ['name' => 'Dispatch & Logistics', 'icon' => 'bank'],
            'costing' => ['name' => 'Costing', 'icon' => 'bank'],
        ];
    }

    /**
     * Actions that exist per resource beyond the CRUD ones, keyed by resource.
     *
     * @return array<string, list<string>>
     */
    public static function resourceActions(): array
    {
        $result = [];

        foreach (ResourceCatalog::all() as $key => $definition) {
            if ($definition['mode'] === 'lookup') {
                continue;
            }

            $actions = ['view'];

            if ($definition['mode'] === 'master') {
                array_push($actions, 'create', 'update', 'delete');
            } elseif ($definition['mode'] === 'document' && $definition['writes']) {
                array_push($actions, 'create', 'update', 'cancel');
            }

            foreach ($definition['transitions'] as $targets) {
                array_push($actions, ...array_values($targets));
            }

            array_push($actions, ...$definition['actions']);
            $result[$key] = array_values(array_unique($actions));
        }

        // Workflow-only permission groups that are not catalog resources.
        $result['stock'] = ['view', 'adjust', 'transfer'];
        $result['planning'] = ['view', 'generate'];
        $result['traceability'] = ['view'];
        $result['costing'] = ['view'];
        $result['dashboard'] = ['view'];
        $result['reports'] = ['view', 'export'];

        return $result;
    }

    /**
     * @return array<string, string>
     */
    public static function resourceModules(): array
    {
        $map = ['stock' => 'inventory', 'planning' => 'ppc', 'traceability' => 'inventory', 'costing' => 'costing', 'dashboard' => 'dashboard', 'reports' => 'dashboard'];

        foreach (ResourceCatalog::all() as $key => $definition) {
            if ($definition['mode'] !== 'lookup') {
                $map[$key] = $definition['module'];
            }
        }

        return $map;
    }

    /**
     * @return array<string, array{name: string, module: string, sub_module: string, description: string}>
     */
    public static function permissions(): array
    {
        $permissions = [];
        $modules = self::resourceModules();

        foreach (self::resourceActions() as $resource => $actions) {
            foreach ($actions as $action) {
                $code = "erp.{$resource}.{$action}";
                $label = ucfirst(str_replace('-', ' ', $action)).' '.str_replace('-', ' ', $resource);
                $permissions[$code] = ['name' => $label, 'module' => self::MODULE_CODE, 'sub_module' => $modules[$resource], 'description' => "ERP: {$label}."];
            }
        }

        return $permissions;
    }

    /**
     * Default (non-system) ERP roles with the permission patterns they receive when first created. Patterns use fnmatch syntax; a leading `!` excludes matches.
     *
     * @return array<string, array{name: string, description: string, grants: list<string>}>
     */
    public static function roles(): array
    {
        $view = ['erp.dashboard.view', 'erp.items.view', 'erp.parties.view', 'erp.bag-specs.view', 'erp.stores.view', 'erp.machines.view', 'erp.recipes.view'];

        return [
            'erp-admin' => ['name' => 'ERP Administrator', 'description' => 'Full access to every manufacturing ERP module.', 'grants' => ['erp.*']],
            'erp-plant-head' => ['name' => 'Plant Head', 'description' => 'Monitors and approves across the plant; no master deletion.', 'grants' => ['erp.*.view', 'erp.*.approve', 'erp.stock.*', 'erp.planning.*', 'erp.production-entries.verify', 'erp.work-orders.*', 'erp.qc-inspections.decide', 'erp.dashboard.view', 'erp.reports.*', '!erp.*.delete']],
            'erp-sales' => ['name' => 'Sales Executive', 'description' => 'Enquiries, quotations, sales orders and receipts.', 'grants' => [...$view, 'erp.enquiries.*', 'erp.quotations.view', 'erp.quotations.create', 'erp.quotations.update', 'erp.sales-orders.view', 'erp.sales-orders.create', 'erp.sales-orders.update', 'erp.sales-orders.confirm', 'erp.invoices.view', 'erp.receipts.*', 'erp.costing.view', 'erp.dispatches.view']],
            'erp-purchase' => ['name' => 'Purchase Executive', 'description' => 'Indents, purchase orders, gate entry and GRN.', 'grants' => [...$view, 'erp.indents.*', 'erp.purchase-orders.*', 'erp.gate-entries.*', 'erp.grns.view', 'erp.grns.create', 'erp.grns.update', 'erp.grns.submit', 'erp.granule-prices.*', 'erp.purchase-bills.*', 'erp.lots.view', 'erp.stock.view', '!erp.purchase-bills.approve', '!erp.indents.approve', '!erp.purchase-orders.approve']],
            'erp-store-keeper' => ['name' => 'Store Keeper', 'description' => 'Receives goods and manages stock.', 'grants' => [...$view, 'erp.grns.*', 'erp.gate-entries.*', 'erp.lots.view', 'erp.stock.*', 'erp.stock-ledger.view', 'erp.barcodes.view', 'erp.bobbins.view', 'erp.fabric-rolls.view', 'erp.bales.view', 'erp.indents.view', 'erp.indents.create', 'erp.indents.update', 'erp.reprocess-jobs.*']],
            'erp-production-supervisor' => ['name' => 'Production Supervisor', 'description' => 'Shift-wise production entry across extrusion, weaving, stitching and packing.', 'grants' => [...$view, 'erp.work-orders.view', 'erp.production-entries.*', '!erp.production-entries.verify', 'erp.bobbins.view', 'erp.fabric-rolls.view', 'erp.bales.view', 'erp.lots.view', 'erp.downtime-entries.*', '!erp.downtime-entries.cancel', 'erp.reason-codes.view', 'erp.breakdowns.view', 'erp.breakdowns.create', 'erp.traceability.view', 'erp.stock.view']],
            'erp-qc-inspector' => ['name' => 'QC Inspector', 'description' => 'Runs inspections and releases or holds stock.', 'grants' => [...$view, 'erp.qc-plans.view', 'erp.qc-inspections.*', 'erp.lots.view', 'erp.bobbins.view', 'erp.fabric-rolls.view', 'erp.bales.view', 'erp.traceability.view']],
            'erp-planner' => ['name' => 'Production Planner', 'description' => 'Plans orders into work orders and material requirements.', 'grants' => [...$view, 'erp.sales-orders.view', 'erp.work-orders.*', 'erp.planning.*', 'erp.indents.create', 'erp.indents.view', 'erp.indents.update', 'erp.stock.view', 'erp.boms.view', 'erp.production-entries.view']],
            'erp-maintenance' => ['name' => 'Maintenance Engineer', 'description' => 'Preventive and breakdown maintenance.', 'grants' => [...$view, 'erp.pm-schedules.*', 'erp.breakdowns.*', 'erp.downtime-entries.view']],
            'erp-dispatch' => ['name' => 'Dispatch Executive', 'description' => 'Loads bales, raises invoices and tracks delivery.', 'grants' => [...$view, 'erp.dispatches.*', '!erp.dispatches.cancel', 'erp.sales-orders.view', 'erp.bales.view', 'erp.invoices.view', 'erp.invoices.einvoice', 'erp.stock.view']],
        ];
    }

    /**
     * @param  list<string>  $patterns
     * @param  list<string>  $codes
     * @return list<string>
     */
    public static function resolveGrants(array $patterns, array $codes): array
    {
        $granted = [];

        foreach ($patterns as $pattern) {
            if (str_starts_with($pattern, '!')) {
                $excluded = substr($pattern, 1);
                $granted = array_values(array_filter($granted, fn (string $code): bool => ! fnmatch($excluded, $code)));

                continue;
            }

            foreach ($codes as $code) {
                if (fnmatch($pattern, $code)) {
                    $granted[] = $code;
                }
            }
        }

        return array_values(array_unique($granted));
    }
}
