<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hrms_expense_categories', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('hrms_companies')->restrictOnDelete();
            $table->string('name', 100);
            $table->string('code', 30);
            $table->decimal('max_amount', 14, 2)->nullable();
            $table->boolean('requires_receipt')->default(true);
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['company_id', 'code']);
        });

        Schema::create('hrms_expenses', function (Blueprint $table): void {
            $table->id();
            $table->string('claim_number', 30)->unique();
            $table->foreignId('employee_id')->constrained('hrms_employees')->restrictOnDelete();
            $table->foreignId('category_id')->constrained('hrms_expense_categories')->restrictOnDelete();
            $table->date('expense_date');
            $table->decimal('amount', 14, 2);
            $table->string('description', 500);
            $table->string('status', 12)->default('draft');
            $table->json('levels')->nullable();
            $table->unsignedTinyInteger('current_level')->default(0);
            $table->timestamp('submitted_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['employee_id', 'status']);
            $table->index(['status', 'expense_date']);
        });

        Schema::create('hrms_expense_receipts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('expense_id')->constrained('hrms_expenses')->cascadeOnDelete();
            $table->foreignId('document_id')->constrained('documents')->restrictOnDelete();
            $table->timestamps();
        });

        Schema::create('hrms_expense_approvals', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('expense_id')->constrained('hrms_expenses')->cascadeOnDelete();
            $table->unsignedTinyInteger('level');
            $table->string('level_role', 12);
            $table->foreignId('approver_id')->constrained('users')->restrictOnDelete();
            $table->string('action', 10);
            $table->string('note', 500)->nullable();
            $table->timestamps();
        });

        Schema::create('hrms_expense_payments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('expense_id')->unique()->constrained('hrms_expenses')->restrictOnDelete();
            $table->decimal('amount', 14, 2);
            $table->date('paid_on');
            $table->string('method', 20);
            $table->string('reference', 100)->nullable();
            $table->string('note', 255)->nullable();
            $table->foreignId('paid_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['payments', 'approvals', 'receipts'] as $table) {
            Schema::dropIfExists("hrms_expense_{$table}");
        }

        Schema::dropIfExists('hrms_expenses');
        Schema::dropIfExists('hrms_expense_categories');
    }
};
