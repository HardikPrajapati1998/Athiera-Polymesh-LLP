<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Planning, shop-floor execution, quality and maintenance. erp_consumption_links is the traceability graph: bale -> roll -> bobbin -> lot.
     */
    public function up(): void
    {
        $document = function (Blueprint $table, string $defaultStatus = 'draft'): void {
            $table->id();
            $table->foreignId('company_id')->nullable()->constrained('hrms_companies')->nullOnDelete();
            $table->foreignId('plant_id')->nullable()->constrained('hrms_branches')->nullOnDelete();
            $table->string('status', 30)->default($defaultStatus)->index();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        };

        Schema::create('erp_work_orders', function (Blueprint $table) use ($document): void {
            $document($table, 'planned');
            $table->string('wo_no', 40)->unique();
            $table->foreignId('sales_order_line_id')->nullable()->constrained('erp_sales_order_lines')->nullOnDelete();
            $table->foreignId('bag_spec_id')->constrained('erp_bag_specs')->restrictOnDelete();
            $table->string('stage', 20);
            $table->foreignId('machine_id')->nullable()->constrained('erp_machines')->nullOnDelete();
            $table->foreignId('recipe_id')->nullable()->constrained('erp_recipes')->nullOnDelete();
            $table->foreignId('output_item_id')->nullable()->constrained('erp_items')->nullOnDelete();
            $table->decimal('planned_qty', 14, 3);
            $table->string('planned_uom', 10)->default('kg');
            $table->decimal('produced_qty', 14, 3)->default(0);
            $table->dateTime('planned_start')->nullable();
            $table->dateTime('planned_end')->nullable();
            $table->text('notes')->nullable();
            $table->index(['stage', 'status']);
        });

        Schema::create('erp_production_entries', function (Blueprint $table) use ($document): void {
            $document($table);
            $table->string('entry_no', 40)->unique();
            $table->foreignId('work_order_id')->constrained('erp_work_orders')->restrictOnDelete();
            $table->foreignId('machine_id')->nullable()->constrained('erp_machines')->nullOnDelete();
            $table->foreignId('shift_id')->nullable()->constrained('hrms_shifts')->nullOnDelete();
            $table->foreignId('operator_id')->nullable()->constrained('hrms_employees')->nullOnDelete();
            $table->date('entry_date');
            $table->decimal('input_kg', 14, 3)->default(0);
            $table->decimal('output_kg', 14, 3)->default(0);
            $table->decimal('output_pcs', 14, 3)->default(0);
            $table->decimal('output_meters', 14, 3)->default(0);
            $table->decimal('wastage_kg', 14, 3)->default(0);
            $table->unsignedInteger('run_minutes')->default(0);
            $table->unsignedInteger('downtime_minutes')->default(0);
            $table->decimal('balance_variance_kg', 14, 3)->default(0);
            $table->boolean('balance_flag')->default(false);
            $table->string('idempotency_key', 80)->nullable()->unique();
            $table->text('remarks')->nullable();
            $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('verified_at')->nullable();
            $table->index(['work_order_id', 'status']);
        });

        Schema::create('erp_production_inputs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('production_entry_id')->constrained('erp_production_entries')->cascadeOnDelete();
            $table->string('input_type', 20);
            $table->unsignedBigInteger('input_id');
            $table->foreignId('item_id')->nullable()->constrained('erp_items')->nullOnDelete();
            $table->decimal('qty_kg', 14, 3)->default(0);
            $table->decimal('qty_pcs', 14, 3)->default(0);
            $table->timestamps();
        });

        Schema::create('erp_extrusion_batches', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('production_entry_id')->constrained('erp_production_entries')->cascadeOnDelete();
            $table->foreignId('recipe_id')->nullable()->constrained('erp_recipes')->nullOnDelete();
            $table->json('actual_mix')->nullable();
            $table->json('temp_zones')->nullable();
            $table->decimal('stretch_ratio', 6, 2)->nullable();
            $table->decimal('line_speed', 8, 2)->nullable();
            $table->timestamps();
        });

        Schema::create('erp_bobbins', function (Blueprint $table): void {
            $table->id();
            $table->string('bobbin_no', 50)->unique();
            $table->foreignId('production_entry_id')->constrained('erp_production_entries')->cascadeOnDelete();
            $table->foreignId('item_id')->nullable()->constrained('erp_items')->nullOnDelete();
            $table->decimal('net_kg', 12, 3);
            $table->unsignedInteger('denier')->nullable();
            $table->decimal('tape_width_mm', 6, 2)->nullable();
            $table->string('colour', 60)->nullable();
            $table->string('status', 15)->default('pending');
            $table->string('qc_status', 15)->default('pass');
            $table->unsignedBigInteger('consumed_in_entry_id')->nullable()->index();
            $table->timestamps();
            $table->index('status');
        });

        Schema::create('erp_fabric_rolls', function (Blueprint $table): void {
            $table->id();
            $table->string('roll_no', 50)->unique();
            $table->foreignId('production_entry_id')->constrained('erp_production_entries')->cascadeOnDelete();
            $table->foreignId('loom_id')->nullable()->constrained('erp_machines')->nullOnDelete();
            $table->foreignId('item_id')->nullable()->constrained('erp_items')->nullOnDelete();
            $table->decimal('meters', 12, 3);
            $table->decimal('gross_kg', 12, 3)->nullable();
            $table->decimal('net_kg', 12, 3);
            $table->decimal('width_cm', 8, 2)->nullable();
            $table->unsignedInteger('ppi')->nullable();
            $table->decimal('gsm_actual', 10, 2)->nullable();
            $table->boolean('gsm_alert')->default(false);
            $table->string('status', 15)->default('pending');
            $table->string('qc_status', 15)->default('pass');
            $table->unsignedBigInteger('consumed_in_entry_id')->nullable()->index();
            $table->timestamps();
            $table->index('status');
        });

        Schema::create('erp_bales', function (Blueprint $table): void {
            $table->id();
            $table->string('bale_no', 50)->unique();
            $table->foreignId('production_entry_id')->nullable()->constrained('erp_production_entries')->nullOnDelete();
            $table->foreignId('sales_order_line_id')->nullable()->constrained('erp_sales_order_lines')->nullOnDelete();
            $table->foreignId('bag_spec_id')->constrained('erp_bag_specs')->restrictOnDelete();
            $table->foreignId('item_id')->nullable()->constrained('erp_items')->nullOnDelete();
            $table->unsignedInteger('bag_count');
            $table->decimal('gross_kg', 12, 3)->nullable();
            $table->decimal('net_kg', 12, 3);
            $table->string('status', 15)->default('pending');
            $table->string('qc_status', 15)->default('pass');
            $table->foreignId('dispatch_id')->nullable()->constrained('erp_dispatches')->nullOnDelete();
            $table->timestamps();
            $table->index(['status', 'sales_order_line_id']);
        });

        Schema::create('erp_consumption_links', function (Blueprint $table): void {
            $table->id();
            $table->string('output_type', 20);
            $table->unsignedBigInteger('output_id');
            $table->string('input_type', 20);
            $table->unsignedBigInteger('input_id');
            $table->decimal('qty_kg', 14, 3)->default(0);
            $table->timestamps();
            $table->index(['output_type', 'output_id']);
            $table->index(['input_type', 'input_id']);
        });

        Schema::create('erp_wastage_entries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('production_entry_id')->constrained('erp_production_entries')->cascadeOnDelete();
            $table->foreignId('reason_code_id')->constrained('erp_reason_codes')->restrictOnDelete();
            $table->decimal('qty_kg', 12, 3);
            $table->boolean('sent_to_scrap_store')->default(false);
            $table->timestamps();
        });

        Schema::create('erp_downtime_entries', function (Blueprint $table) use ($document): void {
            $document($table, 'logged');
            $table->foreignId('machine_id')->constrained('erp_machines')->restrictOnDelete();
            $table->foreignId('shift_id')->nullable()->constrained('hrms_shifts')->nullOnDelete();
            $table->foreignId('reason_code_id')->nullable()->constrained('erp_reason_codes')->nullOnDelete();
            $table->date('entry_date');
            $table->unsignedInteger('minutes');
            $table->string('remarks', 255)->nullable();
        });

        Schema::create('erp_reprocess_jobs', function (Blueprint $table) use ($document): void {
            $document($table);
            $table->string('job_no', 40)->unique();
            $table->date('job_date');
            $table->foreignId('output_item_id')->constrained('erp_items')->restrictOnDelete();
            $table->decimal('input_kg', 14, 3)->default(0);
            $table->decimal('output_kg', 14, 3)->default(0);
            $table->decimal('loss_kg', 14, 3)->default(0);
            $table->unsignedBigInteger('output_lot_id')->nullable();
            $table->text('notes')->nullable();
        });

        Schema::create('erp_reprocess_inputs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('reprocess_job_id')->constrained('erp_reprocess_jobs')->cascadeOnDelete();
            $table->foreignId('item_id')->constrained('erp_items')->restrictOnDelete();
            $table->decimal('qty_kg', 14, 3);
            $table->timestamps();
        });

        Schema::create('erp_qc_plans', function (Blueprint $table) use ($document): void {
            $document($table, 'active');
            $table->string('name', 150);
            $table->string('checkpoint', 20);
            $table->foreignId('item_id')->nullable()->constrained('erp_items')->nullOnDelete();
            $table->foreignId('bag_spec_id')->nullable()->constrained('erp_bag_specs')->nullOnDelete();
        });

        Schema::create('erp_qc_plan_params', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('qc_plan_id')->constrained('erp_qc_plans')->cascadeOnDelete();
            $table->string('name', 100);
            $table->string('uom', 20)->nullable();
            $table->decimal('min_value', 14, 4)->nullable();
            $table->decimal('max_value', 14, 4)->nullable();
            $table->string('method', 120)->nullable();
            $table->timestamps();
        });

        Schema::create('erp_qc_inspections', function (Blueprint $table) use ($document): void {
            $document($table, 'pending');
            $table->string('inspection_no', 40)->unique();
            $table->foreignId('qc_plan_id')->nullable()->constrained('erp_qc_plans')->nullOnDelete();
            $table->string('entity_type', 20);
            $table->unsignedBigInteger('entity_id');
            $table->foreignId('inspector_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('decision', 15)->nullable();
            $table->dateTime('inspected_at')->nullable();
            $table->text('remarks')->nullable();
            $table->index(['entity_type', 'entity_id']);
        });

        Schema::create('erp_qc_results', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('qc_inspection_id')->constrained('erp_qc_inspections')->cascadeOnDelete();
            $table->foreignId('param_id')->nullable()->constrained('erp_qc_plan_params')->nullOnDelete();
            $table->string('param_name', 100)->nullable();
            $table->decimal('value', 14, 4)->nullable();
            $table->boolean('in_tolerance')->default(true);
            $table->timestamps();
        });

        Schema::create('erp_pm_schedules', function (Blueprint $table) use ($document): void {
            $document($table, 'active');
            $table->foreignId('machine_id')->constrained('erp_machines')->restrictOnDelete();
            $table->string('title', 150);
            $table->unsignedInteger('frequency_days');
            $table->date('last_done_on')->nullable();
            $table->date('next_due_on')->nullable();
            $table->text('checklist')->nullable();
        });

        Schema::create('erp_breakdowns', function (Blueprint $table) use ($document): void {
            $document($table, 'open');
            $table->string('breakdown_no', 40)->unique();
            $table->foreignId('machine_id')->constrained('erp_machines')->restrictOnDelete();
            $table->dateTime('reported_at');
            $table->text('description');
            $table->foreignId('assigned_to')->nullable()->constrained('hrms_employees')->nullOnDelete();
            $table->dateTime('closed_at')->nullable();
            $table->text('root_cause')->nullable();
            $table->unsignedInteger('downtime_minutes')->default(0);
            $table->decimal('spare_cost', 14, 2)->default(0);
        });
    }

    public function down(): void
    {
        foreach (['erp_breakdowns', 'erp_pm_schedules', 'erp_qc_results', 'erp_qc_inspections', 'erp_qc_plan_params', 'erp_qc_plans', 'erp_reprocess_inputs', 'erp_reprocess_jobs', 'erp_downtime_entries', 'erp_wastage_entries', 'erp_consumption_links', 'erp_bales', 'erp_fabric_rolls', 'erp_bobbins', 'erp_extrusion_batches', 'erp_production_inputs', 'erp_production_entries', 'erp_work_orders'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
