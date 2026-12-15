<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Masters: every other ERP module reads these tables. Plants map to hrms_branches and companies to hrms_companies (read-only references).
     */
    public function up(): void
    {
        $audit = function (Blueprint $table, bool $softDeletes = true): void {
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            if ($softDeletes) {
                $table->softDeletes();
            }
        };

        Schema::create('erp_number_series', function (Blueprint $table): void {
            $table->id();
            $table->string('prefix', 20);
            $table->string('financial_year', 9);
            $table->unsignedBigInteger('plant_id')->default(0);
            $table->unsignedBigInteger('last_number')->default(0);
            $table->timestamps();
            $table->unique(['prefix', 'financial_year', 'plant_id']);
        });

        Schema::create('erp_uoms', function (Blueprint $table) use ($audit): void {
            $table->id();
            $table->string('code', 20)->unique();
            $table->string('name', 80);
            $table->boolean('is_active')->default(true);
            $audit($table);
        });

        Schema::create('erp_item_groups', function (Blueprint $table) use ($audit): void {
            $table->id();
            $table->string('code', 30)->unique();
            $table->string('name', 120);
            $table->string('type', 30)->index();
            $table->boolean('is_active')->default(true);
            $audit($table);
        });

        Schema::create('erp_items', function (Blueprint $table) use ($audit): void {
            $table->id();
            $table->string('code', 40)->unique();
            $table->string('name', 190);
            $table->foreignId('item_group_id')->constrained('erp_item_groups')->restrictOnDelete();
            $table->string('hsn_code', 20)->nullable();
            $table->decimal('gst_rate', 5, 2)->default(0);
            $table->string('base_uom', 20)->default('kg');
            $table->string('alt_uom', 20)->nullable();
            $table->decimal('alt_uom_factor', 14, 6)->nullable();
            $table->decimal('reorder_level', 14, 3)->default(0);
            $table->decimal('min_qty', 14, 3)->default(0);
            $table->decimal('max_qty', 14, 3)->default(0);
            $table->unsignedInteger('shelf_life_days')->nullable();
            $table->string('grade', 60)->nullable();
            $table->decimal('mfi', 8, 3)->nullable();
            $table->boolean('is_active')->default(true);
            $audit($table);
            $table->index(['item_group_id', 'is_active']);
        });

        Schema::create('erp_parties', function (Blueprint $table) use ($audit): void {
            $table->id();
            $table->string('type', 20)->index();
            $table->string('code', 40)->unique();
            $table->string('name', 190);
            $table->string('gstin', 20)->nullable();
            $table->string('pan', 12)->nullable();
            $table->string('state_code', 4)->nullable();
            $table->decimal('credit_limit', 14, 2)->default(0);
            $table->unsignedInteger('credit_days')->default(0);
            $table->decimal('commission_percent', 5, 2)->default(0);
            $table->string('contact_person', 120)->nullable();
            $table->string('phone', 30)->nullable();
            $table->string('email', 190)->nullable();
            $table->text('address')->nullable();
            $table->string('city', 100)->nullable();
            $table->string('state', 100)->nullable();
            $table->string('bank_details', 255)->nullable();
            $table->boolean('is_active')->default(true);
            $audit($table);
        });

        Schema::create('erp_stores', function (Blueprint $table) use ($audit): void {
            $table->id();
            $table->string('code', 30)->unique();
            $table->string('name', 120);
            $table->string('type', 30)->index();
            $table->unsignedBigInteger('plant_id')->nullable()->index();
            $table->boolean('is_active')->default(true);
            $audit($table);
        });

        Schema::create('erp_work_centres', function (Blueprint $table) use ($audit): void {
            $table->id();
            $table->string('code', 30)->unique();
            $table->string('name', 120);
            $table->string('type', 30);
            $table->unsignedBigInteger('plant_id')->nullable()->index();
            $table->boolean('is_active')->default(true);
            $audit($table);
        });

        Schema::create('erp_machines', function (Blueprint $table) use ($audit): void {
            $table->id();
            $table->string('code', 30)->unique();
            $table->string('name', 150);
            $table->foreignId('work_centre_id')->nullable()->constrained('erp_work_centres')->nullOnDelete();
            $table->string('type', 30)->index();
            $table->decimal('capacity_per_hour', 14, 3)->default(0);
            $table->string('capacity_uom', 20)->default('kg');
            $table->decimal('max_width_cm', 8, 2)->nullable();
            $table->unsignedSmallInteger('shuttles')->nullable();
            $table->decimal('kw_load', 8, 2)->nullable();
            $table->string('make', 80)->nullable();
            $table->string('model', 80)->nullable();
            $table->string('serial_no', 80)->nullable();
            $table->date('installed_on')->nullable();
            $table->date('warranty_until')->nullable();
            $table->boolean('is_active')->default(true);
            $audit($table);
        });

        Schema::create('erp_bag_specs', function (Blueprint $table) use ($audit): void {
            $table->id();
            $table->string('spec_code', 50);
            $table->foreignId('customer_id')->nullable()->constrained('erp_parties')->nullOnDelete();
            $table->foreignId('fg_item_id')->nullable()->constrained('erp_items')->nullOnDelete();
            $table->unsignedInteger('version')->default(1);
            $table->decimal('width_cm', 8, 2);
            $table->decimal('length_cm', 8, 2);
            $table->string('mesh_type', 20)->default('leno');
            $table->decimal('fabric_width_cm', 8, 2)->nullable();
            $table->unsignedInteger('ppi')->nullable();
            $table->unsignedInteger('tape_denier')->nullable();
            $table->decimal('tape_width_mm', 6, 2)->nullable();
            $table->decimal('bag_weight_g', 9, 2);
            $table->string('colour', 60)->nullable();
            $table->decimal('uv_percent', 5, 2)->default(0);
            $table->unsignedInteger('uv_hours')->nullable();
            $table->decimal('swl_kg', 8, 2)->nullable();
            $table->string('drawstring_type', 60)->nullable();
            $table->string('label_type', 60)->nullable();
            $table->unsignedTinyInteger('print_colours')->default(0);
            $table->string('artwork_file', 255)->nullable();
            $table->string('stitch_type', 60)->nullable();
            $table->unsignedInteger('bags_per_bundle')->default(100);
            $table->unsignedInteger('bundles_per_bale')->default(10);
            $table->string('approval_status', 20)->default('draft');
            $table->boolean('is_active')->default(true);
            $audit($table);
            $table->unique(['spec_code', 'version']);
            $table->index(['customer_id', 'approval_status']);
        });

        Schema::create('erp_recipes', function (Blueprint $table) use ($audit): void {
            $table->id();
            $table->string('code', 40);
            $table->string('tape_type', 80);
            $table->unsignedInteger('version')->default(1);
            $table->date('effective_from');
            $table->boolean('is_active')->default(true);
            $audit($table);
            $table->unique(['code', 'version']);
        });

        Schema::create('erp_recipe_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('recipe_id')->constrained('erp_recipes')->cascadeOnDelete();
            $table->foreignId('item_id')->constrained('erp_items')->restrictOnDelete();
            $table->decimal('percent', 7, 3);
            $table->timestamps();
        });

        Schema::create('erp_boms', function (Blueprint $table) use ($audit): void {
            $table->id();
            $table->foreignId('bag_spec_id')->constrained('erp_bag_specs')->cascadeOnDelete();
            $table->string('stage', 20);
            $table->foreignId('input_item_id')->constrained('erp_items')->restrictOnDelete();
            $table->decimal('qty_per_unit', 14, 4);
            $table->string('uom', 20)->default('kg');
            $table->decimal('std_wastage_percent', 5, 2)->default(0);
            $table->boolean('is_active')->default(true);
            $audit($table);
            $table->index(['bag_spec_id', 'stage']);
        });

        Schema::create('erp_reason_codes', function (Blueprint $table) use ($audit): void {
            $table->id();
            $table->string('kind', 20);
            $table->string('code', 30);
            $table->string('name', 150);
            $table->foreignId('scrap_item_id')->nullable()->constrained('erp_items')->nullOnDelete();
            $table->boolean('is_active')->default(true);
            $audit($table);
            $table->unique(['kind', 'code']);
        });

        Schema::create('erp_cost_rates', function (Blueprint $table) use ($audit): void {
            $table->id();
            $table->string('stage', 20);
            $table->string('component', 20);
            $table->decimal('rate_per_kg', 12, 4);
            $table->date('effective_from');
            $table->boolean('is_active')->default(true);
            $audit($table);
            $table->index(['stage', 'component', 'effective_from']);
        });
    }

    public function down(): void
    {
        foreach (['erp_cost_rates', 'erp_reason_codes', 'erp_boms', 'erp_recipe_lines', 'erp_recipes', 'erp_bag_specs', 'erp_machines', 'erp_work_centres', 'erp_stores', 'erp_parties', 'erp_items', 'erp_item_groups', 'erp_uoms', 'erp_number_series'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
