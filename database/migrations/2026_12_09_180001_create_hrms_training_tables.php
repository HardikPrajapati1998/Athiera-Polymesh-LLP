<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private function actors(Blueprint $table): void
    {
        $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
        $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
    }

    public function up(): void
    {
        Schema::create('hrms_training_categories', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('hrms_companies')->restrictOnDelete();
            $table->string('name', 120);
            $table->string('code', 30);
            $table->string('description', 500)->nullable();
            $table->boolean('is_active')->default(true);
            $this->actors($table);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('hrms_trainers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('hrms_companies')->restrictOnDelete();
            $table->foreignId('employee_id')->nullable()->constrained('hrms_employees')->nullOnDelete();
            $table->string('name', 150);
            $table->string('email', 150)->nullable();
            $table->string('phone', 30)->nullable();
            $table->string('expertise', 255)->nullable();
            $table->boolean('is_external')->default(false);
            $table->boolean('is_active')->default(true);
            $this->actors($table);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('hrms_training_programs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('hrms_companies')->restrictOnDelete();
            $table->foreignId('category_id')->constrained('hrms_training_categories')->restrictOnDelete();
            $table->foreignId('trainer_id')->nullable()->constrained('hrms_trainers')->nullOnDelete();
            $table->string('title', 200);
            $table->text('description')->nullable();
            $table->string('mode', 20)->default('classroom');
            $table->string('location', 200)->nullable();
            $table->date('start_date');
            $table->date('end_date');
            $table->unsignedInteger('capacity')->nullable();
            $table->boolean('is_mandatory')->default(false);
            $table->boolean('issues_certificate')->default(true);
            $table->string('status', 20)->default('draft')->index();
            $this->actors($table);
            $table->timestamps();
            $table->softDeletes();
            $table->index(['company_id', 'start_date']);
        });

        Schema::create('hrms_training_enrollments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('program_id')->constrained('hrms_training_programs')->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained('hrms_employees')->restrictOnDelete();
            $table->string('status', 20)->default('enrolled')->index();
            $table->foreignId('nominated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->decimal('score', 5, 2)->nullable();
            $table->string('remarks', 500)->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
            $table->unique(['program_id', 'employee_id']);
        });

        Schema::create('hrms_training_attendance', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('enrollment_id')->constrained('hrms_training_enrollments')->cascadeOnDelete();
            $table->date('session_date');
            $table->boolean('present')->default(true);
            $table->foreignId('marked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['enrollment_id', 'session_date']);
        });

        Schema::create('hrms_training_feedback', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('enrollment_id')->unique()->constrained('hrms_training_enrollments')->cascadeOnDelete();
            $table->unsignedTinyInteger('rating');
            $table->string('comments', 1000)->nullable();
            $table->timestamps();
        });

        Schema::create('hrms_training_certificates', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('enrollment_id')->unique()->constrained('hrms_training_enrollments')->cascadeOnDelete();
            $table->string('number', 40)->unique();
            $table->date('issued_on');
            $table->foreignId('issued_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['certificates', 'feedback', 'attendance', 'enrollments', 'programs'] as $name) {
            Schema::dropIfExists('hrms_training_'.$name);
        }

        Schema::dropIfExists('hrms_trainers');
        Schema::dropIfExists('hrms_training_categories');
    }
};
