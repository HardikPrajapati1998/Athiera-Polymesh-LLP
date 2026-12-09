<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hrms_document_categories', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('hrms_companies')->restrictOnDelete();
            $table->string('name', 120);
            $table->string('code', 40);
            $table->boolean('requires_expiry')->default(false);
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::table('hrms_employee_documents', function (Blueprint $table): void {
            $table->string('status', 20)->default('pending')->after('expiry_date');
            $table->string('verification_note', 500)->nullable()->after('verified_by');
            $table->foreignId('renewal_of_id')->nullable()->after('verification_note')->constrained('hrms_employee_documents')->nullOnDelete();
            $table->boolean('is_current')->default(true)->after('renewal_of_id');
            $table->timestamp('reminder_sent_at')->nullable()->after('is_current');
            $table->index(['is_current', 'expiry_date']);
        });

        DB::table('hrms_employee_documents')->whereNotNull('verified_at')->update(['status' => 'verified']);

        Schema::create('hrms_separations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('employee_id')->constrained('hrms_employees')->restrictOnDelete();
            $table->string('type', 30);
            $table->string('reason', 1000);
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->date('submitted_on');
            $table->unsignedSmallInteger('notice_days');
            $table->date('requested_last_day');
            $table->date('approved_last_day')->nullable();
            $table->string('status', 20)->default('submitted')->index();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->string('decision_note', 500)->nullable();
            $table->string('previous_status', 20)->nullable();
            $table->date('exit_interview_on')->nullable();
            $table->json('exit_interview')->nullable();
            $table->string('settlement_status', 20)->default('draft');
            $table->decimal('settlement_net', 12, 2)->default(0);
            $table->foreignId('settlement_approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('settlement_approved_at')->nullable();
            $table->string('relieving_letter_no', 40)->nullable();
            $table->string('experience_letter_no', 40)->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->foreignId('completed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['employee_id', 'status']);
        });

        Schema::create('hrms_separation_clearances', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('separation_id')->constrained('hrms_separations')->cascadeOnDelete();
            $table->string('department', 40);
            $table->string('status', 20)->default('pending');
            $table->string('note', 500)->nullable();
            $table->foreignId('cleared_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('cleared_at')->nullable();
            $table->timestamps();
            $table->unique(['separation_id', 'department']);
        });

        Schema::create('hrms_separation_assets', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('separation_id')->constrained('hrms_separations')->cascadeOnDelete();
            $table->string('name', 150);
            $table->string('asset_tag', 60)->nullable();
            $table->string('status', 20)->default('issued');
            $table->date('returned_on')->nullable();
            $table->string('note', 500)->nullable();
            $table->timestamps();
        });

        Schema::create('hrms_separation_settlement_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('separation_id')->constrained('hrms_separations')->cascadeOnDelete();
            $table->string('kind', 12);
            $table->string('label', 150);
            $table->decimal('amount', 12, 2);
            $table->string('source', 10)->default('manual');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hrms_separation_settlement_items');
        Schema::dropIfExists('hrms_separation_assets');
        Schema::dropIfExists('hrms_separation_clearances');
        Schema::dropIfExists('hrms_separations');

        Schema::table('hrms_employee_documents', function (Blueprint $table): void {
            $table->dropForeign(['renewal_of_id']);
            $table->dropIndex(['is_current', 'expiry_date']);
            $table->dropColumn(['status', 'verification_note', 'renewal_of_id', 'is_current', 'reminder_sent_at']);
        });

        Schema::dropIfExists('hrms_document_categories');
    }
};
