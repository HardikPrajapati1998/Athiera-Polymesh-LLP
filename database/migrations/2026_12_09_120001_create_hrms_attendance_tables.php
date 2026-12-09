<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hrms_shifts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('hrms_companies')->restrictOnDelete();
            $table->string('name', 100);
            $table->string('code', 30);
            $table->time('start_time');
            $table->time('end_time');
            $table->unsignedSmallInteger('grace_minutes')->default(10);
            $table->unsignedSmallInteger('break_minutes')->default(60);
            $table->unsignedSmallInteger('full_day_minutes')->default(480);
            $table->unsignedSmallInteger('half_day_minutes')->default(240);
            $table->unsignedSmallInteger('overtime_after_minutes')->default(30);
            $table->json('weekly_offs')->nullable();
            $table->boolean('is_default')->default(false);
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['company_id', 'code']);
        });

        Schema::table('hrms_employees', function (Blueprint $table): void {
            $table->foreignId('shift_id')->nullable()->after('grade_id')->constrained('hrms_shifts')->nullOnDelete();
        });

        Schema::create('hrms_holidays', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('hrms_companies')->restrictOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained('hrms_branches')->restrictOnDelete();
            $table->string('name', 150);
            $table->date('holiday_date');
            $table->string('type', 20)->default('public');
            $table->string('description', 255)->nullable();
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['company_id', 'holiday_date']);
        });

        Schema::create('hrms_attendance', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('employee_id')->constrained('hrms_employees')->cascadeOnDelete();
            $table->date('attendance_date');
            $table->foreignId('shift_id')->nullable()->constrained('hrms_shifts')->nullOnDelete();
            $table->dateTime('check_in_at');
            $table->dateTime('check_out_at')->nullable();
            $table->string('status', 20)->default('incomplete');
            $table->unsignedSmallInteger('late_minutes')->default(0);
            $table->unsignedSmallInteger('early_minutes')->default(0);
            $table->unsignedSmallInteger('worked_minutes')->default(0);
            $table->unsignedSmallInteger('overtime_minutes')->default(0);
            $table->string('source', 20)->default('self');
            $table->string('approval_status', 20)->default('approved');
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->string('remarks', 255)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['employee_id', 'attendance_date']);
            $table->index(['attendance_date', 'status']);
        });

        Schema::create('hrms_attendance_corrections', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('employee_id')->constrained('hrms_employees')->cascadeOnDelete();
            $table->foreignId('attendance_id')->nullable()->constrained('hrms_attendance')->nullOnDelete();
            $table->date('attendance_date');
            $table->dateTime('requested_check_in');
            $table->dateTime('requested_check_out')->nullable();
            $table->string('reason', 500);
            $table->string('status', 20)->default('pending');
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->string('decision_note', 255)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['employee_id', 'attendance_date']);
            $table->index('status');
        });

        Schema::create('hrms_attendance_logs', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('attendance_id')->nullable()->index();
            $table->foreignId('employee_id')->constrained('hrms_employees')->cascadeOnDelete();
            $table->date('attendance_date');
            $table->string('action', 40);
            $table->json('old_values')->nullable();
            $table->json('new_values')->nullable();
            $table->string('note', 255)->nullable();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['employee_id', 'attendance_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hrms_attendance_logs');
        Schema::dropIfExists('hrms_attendance_corrections');
        Schema::dropIfExists('hrms_attendance');
        Schema::dropIfExists('hrms_holidays');
        Schema::table('hrms_employees', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('shift_id');
        });
        Schema::dropIfExists('hrms_shifts');
    }
};
