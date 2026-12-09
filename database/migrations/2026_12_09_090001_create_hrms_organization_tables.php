<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hrms_companies', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 150);
            $table->string('code', 30)->unique();
            $table->string('logo_path', 255)->nullable();
            $table->string('registration_number', 100)->nullable();
            $table->string('tax_number', 100)->nullable();
            $table->date('incorporation_date')->nullable();
            $table->text('address')->nullable();
            $table->string('city', 100)->nullable();
            $table->string('state', 100)->nullable();
            $table->string('country', 100)->nullable();
            $table->string('postal_code', 20)->nullable();
            $table->string('phone', 30)->nullable();
            $table->string('email', 190)->nullable();
            $table->string('website', 190)->nullable();
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['is_active', 'name']);
        });

        Schema::create('hrms_branches', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('hrms_companies')->restrictOnDelete();
            $table->string('name', 150);
            $table->string('code', 30);
            $table->text('address')->nullable();
            $table->string('city', 100)->nullable();
            $table->string('state', 100)->nullable();
            $table->string('country', 100)->nullable();
            $table->string('postal_code', 20)->nullable();
            $table->string('contact_person', 150)->nullable();
            $table->string('contact_number', 30)->nullable();
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['company_id', 'code']);
            $table->index(['company_id', 'is_active']);
        });

        Schema::create('hrms_departments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('hrms_companies')->restrictOnDelete();
            $table->string('name', 150);
            $table->string('code', 30);
            // Foreign key to hrms_employees is added by the employee migration.
            $table->unsignedBigInteger('head_employee_id')->nullable()->index();
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['company_id', 'code']);
            $table->index(['company_id', 'is_active']);
        });

        Schema::create('hrms_designations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('hrms_companies')->restrictOnDelete();
            $table->foreignId('department_id')->nullable()->constrained('hrms_departments')->nullOnDelete();
            $table->string('name', 150);
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['company_id', 'department_id', 'is_active']);
        });

        Schema::create('hrms_employee_grades', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 100);
            $table->string('code', 30)->unique();
            $table->unsignedSmallInteger('level')->default(0);
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('hrms_user_scopes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            // A null company means "all companies"; a null branch means "all branches of the company".
            $table->foreignId('company_id')->nullable()->constrained('hrms_companies')->cascadeOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained('hrms_branches')->cascadeOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['user_id', 'company_id', 'branch_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hrms_user_scopes');
        Schema::dropIfExists('hrms_employee_grades');
        Schema::dropIfExists('hrms_designations');
        Schema::dropIfExists('hrms_departments');
        Schema::dropIfExists('hrms_branches');
        Schema::dropIfExists('hrms_companies');
    }
};
