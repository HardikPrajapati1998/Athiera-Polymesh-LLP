<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hrms_salary_components', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('hrms_companies')->restrictOnDelete();
            $table->string('name', 100);
            $table->string('code', 30);
            $table->string('type', 12);
            $table->boolean('is_basic')->default(false);
            $table->boolean('is_pf_wage')->default(false);
            $table->boolean('is_esi_wage')->default(true);
            $table->boolean('is_taxable')->default(true);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['company_id', 'code']);
        });

        Schema::create('hrms_employee_salaries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('employee_id')->constrained('hrms_employees')->cascadeOnDelete();
            $table->date('effective_from');
            $table->string('reason', 255)->nullable();
            $table->decimal('monthly_gross', 14, 2)->default(0);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['employee_id', 'effective_from']);
        });

        Schema::create('hrms_employee_salary_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('salary_id')->constrained('hrms_employee_salaries')->cascadeOnDelete();
            $table->foreignId('component_id')->constrained('hrms_salary_components')->restrictOnDelete();
            $table->decimal('amount', 14, 2);
            $table->unique(['salary_id', 'component_id']);
        });

        Schema::create('hrms_statutory_policies', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('hrms_companies')->restrictOnDelete();
            $table->string('type', 20);
            $table->date('effective_from');
            $table->json('config');
            $table->string('note', 255)->nullable();
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['company_id', 'type', 'effective_from']);
        });

        Schema::create('hrms_payroll_adjustments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('employee_id')->constrained('hrms_employees')->cascadeOnDelete();
            $table->date('period');
            $table->string('type', 20);
            $table->decimal('amount', 14, 2);
            $table->string('description', 255);
            $table->foreignId('payroll_item_id')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['employee_id', 'period']);
        });

        Schema::create('hrms_salary_advances', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('employee_id')->constrained('hrms_employees')->cascadeOnDelete();
            $table->decimal('amount', 14, 2);
            $table->decimal('monthly_installment', 14, 2);
            $table->decimal('recovered', 14, 2)->default(0);
            $table->date('recovery_from');
            $table->string('reason', 255)->nullable();
            $table->string('status', 12)->default('active');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('hrms_payroll_runs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('hrms_companies')->restrictOnDelete();
            $table->date('period');
            $table->string('status', 16)->default('draft');
            $table->unsignedInteger('employee_count')->default(0);
            $table->decimal('total_gross', 16, 2)->default(0);
            $table->decimal('total_deductions', 16, 2)->default(0);
            $table->decimal('total_net', 16, 2)->default(0);
            $table->decimal('total_employer_cost', 16, 2)->default(0);
            $table->json('validation')->nullable();
            $table->foreignId('calculated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('calculated_at')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->foreignId('processed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('processed_at')->nullable();
            $table->foreignId('locked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('locked_at')->nullable();
            $table->string('note', 255)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['company_id', 'period']);
        });

        Schema::create('hrms_payroll_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('run_id')->constrained('hrms_payroll_runs')->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained('hrms_employees')->restrictOnDelete();
            $table->date('period');
            $table->unsignedTinyInteger('calendar_days');
            $table->decimal('payable_days', 6, 2);
            $table->decimal('lop_days', 6, 2)->default(0);
            $table->unsignedInteger('overtime_minutes')->default(0);
            $table->decimal('gross', 14, 2)->default(0);
            $table->decimal('total_deductions', 14, 2)->default(0);
            $table->decimal('net', 14, 2)->default(0);
            $table->decimal('employer_contribution', 14, 2)->default(0);
            $table->decimal('manual_adjustment', 14, 2)->default(0);
            $table->string('adjustment_reason', 255)->nullable();
            $table->json('earnings');
            $table->json('deductions');
            $table->json('employer')->nullable();
            $table->json('warnings')->nullable();
            $table->json('snapshot')->nullable();
            $table->timestamps();
            $table->unique(['run_id', 'employee_id']);
            $table->unique(['employee_id', 'period']);
        });

        Schema::create('hrms_payslips', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('payroll_item_id')->unique()->constrained('hrms_payroll_items')->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained('hrms_employees')->restrictOnDelete();
            $table->date('period');
            $table->string('number', 40)->unique();
            $table->timestamp('generated_at');
            $table->timestamps();
            $table->unique(['employee_id', 'period']);
        });
    }

    public function down(): void
    {
        foreach (['payslips', 'payroll_items', 'payroll_runs', 'salary_advances', 'payroll_adjustments', 'statutory_policies', 'employee_salary_items', 'employee_salaries', 'salary_components'] as $table) {
            Schema::dropIfExists("hrms_{$table}");
        }
    }
};
