<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('erp_invoices', function (Blueprint $table): void {
            $table->timestamp('einvoiced_at')->nullable()->after('irn');
        });

        Schema::create('erp_purchase_bills', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->nullable()->constrained('hrms_companies')->nullOnDelete();
            $table->foreignId('plant_id')->nullable()->constrained('hrms_branches')->nullOnDelete();
            $table->string('status', 30)->default('draft')->index();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->string('bill_no', 40)->unique();
            $table->foreignId('supplier_id')->constrained('erp_parties')->restrictOnDelete();
            $table->foreignId('purchase_order_id')->nullable()->constrained('erp_purchase_orders')->nullOnDelete();
            $table->foreignId('grn_id')->constrained('erp_grns')->restrictOnDelete();
            $table->string('supplier_bill_no', 60);
            $table->date('bill_date');
            $table->string('match_status', 20)->default('pending');
            $table->text('match_notes')->nullable();
            $table->decimal('total_amount', 14, 2)->default(0);
            $table->text('notes')->nullable();
            $table->unique(['supplier_id', 'supplier_bill_no']);
        });

        Schema::create('erp_purchase_bill_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('purchase_bill_id')->constrained('erp_purchase_bills')->cascadeOnDelete();
            $table->foreignId('item_id')->constrained('erp_items')->restrictOnDelete();
            $table->decimal('qty_kg', 14, 3);
            $table->decimal('rate', 14, 4);
            $table->decimal('tax_rate', 5, 2)->default(0);
            $table->decimal('amount', 14, 2)->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('erp_purchase_bill_lines');
        Schema::dropIfExists('erp_purchase_bills');
        Schema::table('erp_invoices', function (Blueprint $table): void {
            $table->dropColumn('einvoiced_at');
        });
    }
};
