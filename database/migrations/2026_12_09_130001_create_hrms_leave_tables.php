<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hrms_leave_policies', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('hrms_companies')->restrictOnDelete();
            $table->string('name', 100);
            $table->json('levels');
            $table->boolean('is_default')->default(false);
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['company_id', 'name']);
        });

        Schema::create('hrms_leave_types', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('hrms_companies')->restrictOnDelete();
            $table->foreignId('policy_id')->nullable()->constrained('hrms_leave_policies')->nullOnDelete();
            $table->string('name', 100);
            $table->string('code', 30);
            $table->boolean('is_paid')->default(true);
            $table->decimal('days_per_year', 5, 1)->default(0);
            $table->string('accrual_type', 10)->default('yearly');
            $table->decimal('max_carry_forward', 5, 1)->default(0);
            $table->unsignedSmallInteger('max_consecutive_days')->nullable();
            $table->unsignedSmallInteger('min_notice_days')->default(0);
            $table->boolean('allow_half_day')->default(true);
            $table->boolean('count_off_days')->default(false);
            $table->string('gender_restriction', 10)->nullable();
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['company_id', 'code']);
        });

        Schema::create('hrms_leave_allocations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('employee_id')->constrained('hrms_employees')->cascadeOnDelete();
            $table->foreignId('leave_type_id')->constrained('hrms_leave_types')->restrictOnDelete();
            $table->unsignedSmallInteger('year');
            $table->decimal('days', 6, 1);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['employee_id', 'leave_type_id', 'year']);
        });

        Schema::create('hrms_leave_applications', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('employee_id')->constrained('hrms_employees')->cascadeOnDelete();
            $table->foreignId('leave_type_id')->constrained('hrms_leave_types')->restrictOnDelete();
            $table->date('from_date');
            $table->date('to_date');
            $table->string('half_day_session', 10)->nullable();
            $table->decimal('days', 5, 1);
            $table->string('reason', 500);
            $table->string('status', 20)->default('pending');
            $table->json('levels');
            $table->unsignedTinyInteger('current_level')->default(0);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['employee_id', 'from_date', 'to_date']);
            $table->index('status');
        });

        Schema::create('hrms_leave_approvals', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('application_id')->constrained('hrms_leave_applications')->cascadeOnDelete();
            $table->unsignedTinyInteger('level');
            $table->string('level_role', 20);
            $table->foreignId('approver_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action', 20);
            $table->string('note', 255)->nullable();
            $table->timestamp('acted_at')->useCurrent();
            $table->index('application_id');
        });

        Schema::create('hrms_leave_transactions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('employee_id')->constrained('hrms_employees')->cascadeOnDelete();
            $table->foreignId('leave_type_id')->constrained('hrms_leave_types')->restrictOnDelete();
            $table->unsignedSmallInteger('year');
            $table->string('type', 20);
            $table->decimal('days', 6, 1);
            $table->string('period', 30)->nullable();
            $table->foreignId('application_id')->nullable()->constrained('hrms_leave_applications')->nullOnDelete();
            $table->string('note', 255)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();
            $table->unique(['employee_id', 'leave_type_id', 'type', 'period'], 'leave_tx_period_unique');
            $table->unique(['application_id', 'type'], 'leave_tx_application_unique');
            $table->index(['employee_id', 'leave_type_id', 'year']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hrms_leave_transactions');
        Schema::dropIfExists('hrms_leave_approvals');
        Schema::dropIfExists('hrms_leave_applications');
        Schema::dropIfExists('hrms_leave_allocations');
        Schema::dropIfExists('hrms_leave_types');
        Schema::dropIfExists('hrms_leave_policies');
    }
};
