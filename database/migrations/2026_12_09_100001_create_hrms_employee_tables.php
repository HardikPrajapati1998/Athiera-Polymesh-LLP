<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hrms_number_sequences', function (Blueprint $table): void {
            $table->id();
            $table->string('key', 60)->unique();
            $table->string('prefix', 20)->default('');
            $table->unsignedBigInteger('next_number')->default(1);
            $table->unsignedTinyInteger('padding')->default(5);
            $table->timestamps();
        });

        Schema::create('hrms_employees', function (Blueprint $table): void {
            $table->id();
            $table->string('employee_code', 40)->unique();
            $table->foreignId('user_id')->nullable()->unique()->constrained('users')->nullOnDelete();
            $table->foreignId('company_id')->constrained('hrms_companies')->restrictOnDelete();
            $table->foreignId('branch_id')->constrained('hrms_branches')->restrictOnDelete();
            $table->foreignId('department_id')->constrained('hrms_departments')->restrictOnDelete();
            $table->foreignId('designation_id')->constrained('hrms_designations')->restrictOnDelete();
            $table->foreignId('grade_id')->nullable()->constrained('hrms_employee_grades')->nullOnDelete();
            $table->unsignedBigInteger('reporting_manager_id')->nullable()->index();
            $table->unsignedBigInteger('secondary_manager_id')->nullable()->index();

            $table->string('first_name', 100);
            $table->string('middle_name', 100)->nullable();
            $table->string('last_name', 100);
            $table->string('gender', 20);
            $table->date('date_of_birth');
            $table->string('marital_status', 20)->nullable();
            $table->string('blood_group', 5)->nullable();
            $table->string('photo_path', 255)->nullable();
            $table->string('email', 190)->nullable()->unique();
            $table->string('personal_email', 190)->nullable();
            $table->string('mobile', 30);

            $table->string('employment_type', 30);
            $table->date('joining_date');
            $table->unsignedSmallInteger('probation_months')->default(0);
            $table->date('confirmation_date')->nullable();
            $table->string('work_location', 150)->nullable();
            $table->string('status', 20)->default('active');

            // Sensitive identifiers are encrypted at rest; the keyed hashes enforce uniqueness without storing plaintext.
            $table->text('pan_number')->nullable();
            $table->char('pan_hash', 64)->nullable()->unique();
            $table->text('aadhaar_number')->nullable();
            $table->char('aadhaar_hash', 64)->nullable()->unique();
            $table->text('passport_number')->nullable();
            $table->string('other_id_type', 60)->nullable();
            $table->text('other_id_number')->nullable();

            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['company_id', 'branch_id', 'status']);
            $table->index(['department_id', 'status']);
            $table->index(['last_name', 'first_name']);
        });

        Schema::table('hrms_employees', function (Blueprint $table): void {
            $table->foreign('reporting_manager_id')->references('id')->on('hrms_employees')->nullOnDelete();
            $table->foreign('secondary_manager_id')->references('id')->on('hrms_employees')->nullOnDelete();
        });

        Schema::table('hrms_departments', function (Blueprint $table): void {
            $table->foreign('head_employee_id')->references('id')->on('hrms_employees')->nullOnDelete();
        });

        Schema::create('hrms_employee_addresses', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('employee_id')->constrained('hrms_employees')->cascadeOnDelete();
            $table->string('type', 20);
            $table->text('line')->nullable();
            $table->string('city', 100)->nullable();
            $table->string('state', 100)->nullable();
            $table->string('country', 100)->nullable();
            $table->string('postal_code', 20)->nullable();
            $table->timestamps();
            $table->unique(['employee_id', 'type']);
        });

        Schema::create('hrms_employee_bank_details', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('employee_id')->unique()->constrained('hrms_employees')->cascadeOnDelete();
            $table->string('bank_name', 150);
            $table->string('account_holder_name', 150);
            $table->text('account_number');
            $table->string('ifsc_code', 20);
            $table->string('branch_name', 150)->nullable();
            $table->timestamps();
        });

        Schema::create('hrms_employee_emergency_contacts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('employee_id')->constrained('hrms_employees')->cascadeOnDelete();
            $table->string('name', 150);
            $table->string('relationship', 60);
            $table->string('mobile', 30);
            $table->text('address')->nullable();
            $table->timestamps();
            $table->index('employee_id');
        });

        Schema::create('hrms_employee_education', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('employee_id')->constrained('hrms_employees')->cascadeOnDelete();
            $table->string('qualification', 150);
            $table->string('institution', 200);
            $table->unsignedSmallInteger('passing_year')->nullable();
            $table->string('grade', 60)->nullable();
            $table->timestamps();
            $table->index('employee_id');
        });

        Schema::create('hrms_employee_experiences', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('employee_id')->constrained('hrms_employees')->cascadeOnDelete();
            $table->string('previous_company', 200);
            $table->string('previous_designation', 150)->nullable();
            $table->date('from_date')->nullable();
            $table->date('to_date')->nullable();
            $table->decimal('previous_salary', 14, 2)->nullable();
            $table->timestamps();
            $table->index('employee_id');
        });

        Schema::create('hrms_employee_documents', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('employee_id')->constrained('hrms_employees')->cascadeOnDelete();
            $table->foreignId('document_id')->constrained('documents')->restrictOnDelete();
            $table->string('category', 40);
            $table->string('title', 150)->nullable();
            $table->date('expiry_date')->nullable();
            $table->timestamp('verified_at')->nullable();
            $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['employee_id', 'category']);
            $table->index('expiry_date');
        });

        Schema::create('hrms_employment_history', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('employee_id')->constrained('hrms_employees')->cascadeOnDelete();
            $table->string('change_type', 30);
            $table->date('effective_date');
            $table->json('old_values')->nullable();
            $table->json('new_values')->nullable();
            $table->string('reason', 255)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['employee_id', 'effective_date']);
        });
    }

    public function down(): void
    {
        Schema::table('hrms_departments', function (Blueprint $table): void {
            $table->dropForeign(['head_employee_id']);
        });
        Schema::dropIfExists('hrms_employment_history');
        Schema::dropIfExists('hrms_employee_documents');
        Schema::dropIfExists('hrms_employee_experiences');
        Schema::dropIfExists('hrms_employee_education');
        Schema::dropIfExists('hrms_employee_emergency_contacts');
        Schema::dropIfExists('hrms_employee_bank_details');
        Schema::dropIfExists('hrms_employee_addresses');
        Schema::dropIfExists('hrms_employees');
        Schema::dropIfExists('hrms_number_sequences');
    }
};
