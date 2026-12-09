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
        Schema::create('hrms_rating_scales', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('hrms_companies')->restrictOnDelete();
            $table->string('name', 100);
            $table->unsignedTinyInteger('min_value')->default(1);
            $table->unsignedTinyInteger('max_value')->default(5);
            $table->json('labels')->nullable();
            $table->boolean('is_default')->default(false);
            $table->boolean('is_active')->default(true);
            $this->actors($table);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('hrms_kpis', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('hrms_companies')->restrictOnDelete();
            $table->string('name', 150);
            $table->string('code', 30);
            $table->string('description', 500)->nullable();
            $table->boolean('is_active')->default(true);
            $this->actors($table);
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['company_id', 'code']);
        });

        Schema::create('hrms_review_cycles', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('hrms_companies')->restrictOnDelete();
            $table->foreignId('rating_scale_id')->constrained('hrms_rating_scales')->restrictOnDelete();
            $table->string('name', 150);
            $table->date('period_start');
            $table->date('period_end');
            $table->date('self_due');
            $table->date('manager_due');
            $table->string('approval_flow', 12)->default('manager_hr');
            $table->string('status', 10)->default('draft');
            $this->actors($table);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('hrms_goals', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('employee_id')->constrained('hrms_employees')->cascadeOnDelete();
            $table->foreignId('cycle_id')->nullable()->constrained('hrms_review_cycles')->nullOnDelete();
            $table->foreignId('kpi_id')->nullable()->constrained('hrms_kpis')->nullOnDelete();
            $table->string('title', 200);
            $table->string('description', 1000)->nullable();
            $table->string('target', 200)->nullable();
            $table->decimal('weight', 6, 2)->default(1);
            $table->date('due_date');
            $table->unsignedTinyInteger('progress')->default(0);
            $table->string('status', 12)->default('proposed');
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $this->actors($table);
            $table->timestamps();
            $table->index(['employee_id', 'status']);
        });

        Schema::create('hrms_reviews', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('cycle_id')->constrained('hrms_review_cycles')->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained('hrms_employees')->restrictOnDelete();
            $table->foreignId('manager_id')->nullable()->constrained('hrms_employees')->nullOnDelete();
            $table->string('status', 16)->default('pending_self');
            $table->decimal('self_rating', 4, 2)->nullable();
            $table->decimal('manager_rating', 4, 2)->nullable();
            $table->decimal('final_rating', 4, 2)->nullable();
            $table->string('self_comment', 2000)->nullable();
            $table->string('manager_comment', 2000)->nullable();
            $table->string('decision_note', 500)->nullable();
            $table->timestamp('self_submitted_at')->nullable();
            $table->timestamp('manager_submitted_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->foreignId('completed_by')->nullable()->constrained('users')->nullOnDelete();
            $this->actors($table);
            $table->timestamps();
            $table->unique(['cycle_id', 'employee_id']);
        });

        Schema::create('hrms_review_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('review_id')->constrained('hrms_reviews')->cascadeOnDelete();
            $table->foreignId('goal_id')->nullable()->constrained('hrms_goals')->nullOnDelete();
            $table->foreignId('kpi_id')->nullable()->constrained('hrms_kpis')->nullOnDelete();
            $table->string('title', 200);
            $table->decimal('weight', 6, 2)->default(1);
            $table->unsignedTinyInteger('self_rating')->nullable();
            $table->string('self_comment', 1000)->nullable();
            $table->unsignedTinyInteger('manager_rating')->nullable();
            $table->string('manager_comment', 1000)->nullable();
            $table->timestamps();
        });

        Schema::create('hrms_feedback', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('employee_id')->constrained('hrms_employees')->cascadeOnDelete();
            $table->foreignId('given_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('cycle_id')->nullable()->constrained('hrms_review_cycles')->nullOnDelete();
            $table->string('type', 14);
            $table->string('message', 1500);
            $table->timestamps();
        });

        Schema::create('hrms_improvement_plans', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('employee_id')->constrained('hrms_employees')->cascadeOnDelete();
            $table->foreignId('review_id')->nullable()->constrained('hrms_reviews')->nullOnDelete();
            $table->string('title', 200);
            $table->string('reason', 1000);
            $table->string('actions', 2000);
            $table->date('start_date');
            $table->date('end_date');
            $table->string('status', 12)->default('active');
            $table->string('outcome', 1000)->nullable();
            $this->actors($table);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['improvement_plans', 'feedback', 'review_items', 'reviews', 'goals', 'review_cycles', 'kpis', 'rating_scales'] as $table) {
            Schema::dropIfExists("hrms_{$table}");
        }
    }
};
