<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hrms_job_requisitions', function (Blueprint $table): void {
            $table->id();
            $table->string('requisition_code', 30)->unique();
            $table->foreignId('company_id')->constrained('hrms_companies')->restrictOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained('hrms_branches')->restrictOnDelete();
            $table->foreignId('department_id')->constrained('hrms_departments')->restrictOnDelete();
            $table->foreignId('designation_id')->constrained('hrms_designations')->restrictOnDelete();
            $table->string('title', 150);
            $table->unsignedSmallInteger('vacancies')->default(1);
            $table->string('employment_type', 30);
            $table->decimal('min_experience_years', 4, 1)->nullable();
            $table->text('description')->nullable();
            $table->text('requirements')->nullable();
            $table->date('closing_date')->nullable();
            $table->string('status', 20)->default('draft');
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->string('decision_note', 255)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['company_id', 'status']);
            $table->index('department_id');
        });

        Schema::create('hrms_job_postings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('requisition_id')->constrained('hrms_job_requisitions')->restrictOnDelete();
            $table->foreignId('company_id')->constrained('hrms_companies')->restrictOnDelete();
            $table->string('title', 150);
            $table->text('description')->nullable();
            $table->string('location', 150)->nullable();
            $table->string('channel', 60)->default('internal');
            $table->string('status', 20)->default('draft');
            $table->timestamp('posted_at')->nullable();
            $table->date('closes_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['company_id', 'status']);
        });

        Schema::create('hrms_candidates', function (Blueprint $table): void {
            $table->id();
            $table->string('candidate_code', 30)->unique();
            $table->foreignId('requisition_id')->constrained('hrms_job_requisitions')->restrictOnDelete();
            $table->foreignId('company_id')->constrained('hrms_companies')->restrictOnDelete();
            $table->foreignId('posting_id')->nullable()->constrained('hrms_job_postings')->nullOnDelete();
            $table->string('first_name', 100);
            $table->string('last_name', 100);
            $table->string('email', 190);
            $table->string('mobile', 30);
            $table->string('source', 60)->nullable();
            $table->string('current_company', 150)->nullable();
            $table->string('current_designation', 150)->nullable();
            $table->decimal('total_experience_years', 4, 1)->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('resume_document_id')->nullable()->constrained('documents')->nullOnDelete();
            $table->string('status', 25)->default('applied');
            $table->string('rejection_reason', 255)->nullable();
            // Set exactly once when the candidate is converted; the unique index blocks duplicate employees.
            $table->foreignId('employee_id')->nullable()->unique()->constrained('hrms_employees')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['requisition_id', 'email']);
            $table->index(['company_id', 'status']);
            $table->index(['last_name', 'first_name']);
        });

        Schema::create('hrms_candidate_status_history', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('candidate_id')->constrained('hrms_candidates')->cascadeOnDelete();
            $table->string('from_status', 25)->nullable();
            $table->string('to_status', 25);
            $table->string('note', 255)->nullable();
            $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index('candidate_id');
        });

        Schema::create('hrms_candidate_interviews', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('candidate_id')->constrained('hrms_candidates')->cascadeOnDelete();
            $table->unsignedTinyInteger('round')->default(1);
            $table->string('round_name', 80);
            $table->string('mode', 20)->default('in_person');
            $table->dateTime('scheduled_at');
            $table->unsignedSmallInteger('duration_minutes')->default(60);
            $table->string('location', 255)->nullable();
            $table->foreignId('interviewer_id')->nullable()->constrained('hrms_employees')->nullOnDelete();
            $table->string('status', 20)->default('scheduled');
            $table->unsignedTinyInteger('rating')->nullable();
            $table->string('recommendation', 20)->nullable();
            $table->text('feedback')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index('candidate_id');
            $table->index(['interviewer_id', 'scheduled_at']);
        });

        Schema::create('hrms_candidate_offers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('candidate_id')->constrained('hrms_candidates')->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained('hrms_branches')->restrictOnDelete();
            $table->foreignId('department_id')->constrained('hrms_departments')->restrictOnDelete();
            $table->foreignId('designation_id')->constrained('hrms_designations')->restrictOnDelete();
            $table->foreignId('grade_id')->nullable()->constrained('hrms_employee_grades')->nullOnDelete();
            $table->string('employment_type', 30);
            $table->date('joining_date');
            $table->decimal('offered_ctc', 14, 2);
            $table->date('expires_on')->nullable();
            $table->string('status', 20)->default('draft');
            $table->text('notes')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('responded_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['candidate_id', 'status']);
        });

        Schema::create('hrms_onboarding', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('employee_id')->unique()->constrained('hrms_employees')->cascadeOnDelete();
            $table->foreignId('candidate_id')->nullable()->constrained('hrms_candidates')->nullOnDelete();
            $table->string('status', 20)->default('pending');
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->foreignId('completed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index('status');
        });

        Schema::create('hrms_onboarding_tasks', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('onboarding_id')->constrained('hrms_onboarding')->cascadeOnDelete();
            $table->string('task_key', 60);
            $table->string('title', 150);
            $table->string('description', 255)->nullable();
            $table->boolean('is_required')->default(true);
            $table->string('status', 20)->default('pending');
            $table->string('notes', 255)->nullable();
            $table->foreignId('completed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('completed_at')->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
            $table->unique(['onboarding_id', 'task_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hrms_onboarding_tasks');
        Schema::dropIfExists('hrms_onboarding');
        Schema::dropIfExists('hrms_candidate_offers');
        Schema::dropIfExists('hrms_candidate_interviews');
        Schema::dropIfExists('hrms_candidate_status_history');
        Schema::dropIfExists('hrms_candidates');
        Schema::dropIfExists('hrms_job_postings');
        Schema::dropIfExists('hrms_job_requisitions');
    }
};
