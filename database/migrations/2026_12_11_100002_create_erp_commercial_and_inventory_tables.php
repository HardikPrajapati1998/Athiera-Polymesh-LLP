<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Sales, purchase and inventory. Transactions are never deleted: they move to a cancelled status and post reversal entries.
     */
    public function up(): void
    {
        $document = function (Blueprint $table, string $defaultStatus = 'draft'): void {
            $table->id();
            $table->foreignId('company_id')->nullable()->constrained('hrms_companies')->nullOnDelete();
            $table->foreignId('plant_id')->nullable()->constrained('hrms_branches')->nullOnDelete();
            $table->string('status', 30)->default($defaultStatus)->index();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        };

        Schema::create('erp_enquiries', function (Blueprint $table) use ($document): void {
            $document($table, 'new');
            $table->string('enquiry_no', 40)->unique();
            $table->foreignId('party_id')->nullable()->constrained('erp_parties')->nullOnDelete();
            $table->string('contact_name', 150)->nullable();
            $table->string('contact_phone', 30)->nullable();
            $table->string('source', 30)->default('direct');
            $table->foreignId('bag_spec_id')->nullable()->constrained('erp_bag_specs')->nullOnDelete();
            $table->unsignedInteger('qty_bags')->nullable();
            $table->date('followup_date')->nullable();
            $table->string('lost_reason', 190)->nullable();
            $table->text('notes')->nullable();
        });

        Schema::create('erp_quotations', function (Blueprint $table) use ($document): void {
            $document($table);
            $table->string('quotation_no', 40)->unique();
            $table->foreignId('party_id')->constrained('erp_parties')->restrictOnDelete();
            $table->foreignId('enquiry_id')->nullable()->constrained('erp_enquiries')->nullOnDelete();
            $table->date('quote_date');
            $table->date('valid_till')->nullable();
            $table->unsignedInteger('revision')->default(0);
            $table->string('payment_terms', 190)->nullable();
            $table->string('freight_terms', 190)->nullable();
            $table->decimal('total_amount', 14, 2)->default(0);
            $table->text('notes')->nullable();
        });

        Schema::create('erp_quotation_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('quotation_id')->constrained('erp_quotations')->cascadeOnDelete();
            $table->foreignId('bag_spec_id')->constrained('erp_bag_specs')->restrictOnDelete();
            $table->unsignedInteger('qty_bags');
            $table->decimal('qty_kg', 14, 3)->default(0);
            $table->decimal('rate_per_bag', 14, 4)->default(0);
            $table->decimal('rate_per_kg', 14, 4)->default(0);
            $table->decimal('amount', 14, 2)->default(0);
            $table->json('cost_snapshot')->nullable();
            $table->timestamps();
        });

        Schema::create('erp_sales_orders', function (Blueprint $table) use ($document): void {
            $document($table);
            $table->string('so_no', 40)->unique();
            $table->foreignId('party_id')->constrained('erp_parties')->restrictOnDelete();
            $table->foreignId('quotation_id')->nullable()->constrained('erp_quotations')->nullOnDelete();
            $table->date('so_date');
            $table->string('customer_po_no', 60)->nullable();
            $table->string('payment_terms', 190)->nullable();
            $table->string('freight_terms', 190)->nullable();
            $table->boolean('credit_override')->default(false);
            $table->decimal('total_amount', 14, 2)->default(0);
            $table->text('notes')->nullable();
            $table->index(['party_id', 'status']);
        });

        Schema::create('erp_sales_order_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('sales_order_id')->constrained('erp_sales_orders')->cascadeOnDelete();
            $table->foreignId('bag_spec_id')->constrained('erp_bag_specs')->restrictOnDelete();
            $table->unsignedInteger('qty_bags');
            $table->decimal('qty_kg', 14, 3)->default(0);
            $table->decimal('rate', 14, 4);
            $table->string('rate_basis', 4)->default('bag');
            $table->decimal('amount', 14, 2)->default(0);
            $table->date('delivery_date')->nullable();
            $table->unsignedInteger('dispatched_bags')->default(0);
            $table->timestamps();
        });

        Schema::create('erp_dispatches', function (Blueprint $table) use ($document): void {
            $document($table, 'planned');
            $table->string('dispatch_no', 40)->unique();
            $table->foreignId('sales_order_id')->constrained('erp_sales_orders')->restrictOnDelete();
            $table->foreignId('party_id')->constrained('erp_parties')->restrictOnDelete();
            $table->foreignId('transporter_id')->nullable()->constrained('erp_parties')->nullOnDelete();
            $table->date('dispatch_date');
            $table->string('vehicle_no', 30)->nullable();
            $table->string('driver_name', 120)->nullable();
            $table->string('lr_no', 60)->nullable();
            $table->decimal('freight_amount', 14, 2)->default(0);
            $table->decimal('gross_kg', 14, 3)->nullable();
            $table->decimal('tare_kg', 14, 3)->nullable();
            $table->string('eway_bill_no', 30)->nullable();
            $table->dateTime('eway_valid_till')->nullable();
            $table->dateTime('delivered_at')->nullable();
            $table->string('pod_remarks', 255)->nullable();
        });

        Schema::create('erp_invoices', function (Blueprint $table) use ($document): void {
            $document($table);
            $table->string('invoice_no', 40)->unique();
            $table->foreignId('party_id')->constrained('erp_parties')->restrictOnDelete();
            $table->foreignId('sales_order_id')->nullable()->constrained('erp_sales_orders')->nullOnDelete();
            $table->foreignId('dispatch_id')->nullable()->constrained('erp_dispatches')->nullOnDelete();
            $table->date('invoice_date');
            $table->date('due_date')->nullable();
            $table->string('place_of_supply', 4)->nullable();
            $table->decimal('taxable_value', 14, 2)->default(0);
            $table->decimal('cgst', 14, 2)->default(0);
            $table->decimal('sgst', 14, 2)->default(0);
            $table->decimal('igst', 14, 2)->default(0);
            $table->decimal('tcs', 14, 2)->default(0);
            $table->decimal('total_amount', 14, 2)->default(0);
            $table->decimal('paid_amount', 14, 2)->default(0);
            $table->string('irn', 80)->nullable();
            $table->string('ack_no', 40)->nullable();
            $table->text('qr_code')->nullable();
            $table->index(['party_id', 'status']);
        });

        Schema::create('erp_invoice_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('invoice_id')->constrained('erp_invoices')->cascadeOnDelete();
            $table->foreignId('sales_order_line_id')->nullable()->constrained('erp_sales_order_lines')->nullOnDelete();
            $table->foreignId('bag_spec_id')->nullable()->constrained('erp_bag_specs')->nullOnDelete();
            $table->string('description', 255)->nullable();
            $table->string('hsn_code', 20)->nullable();
            $table->unsignedInteger('qty_bags')->default(0);
            $table->decimal('qty_kg', 14, 3)->default(0);
            $table->decimal('rate', 14, 4)->default(0);
            $table->string('rate_basis', 4)->default('bag');
            $table->decimal('taxable_value', 14, 2)->default(0);
            $table->decimal('gst_rate', 5, 2)->default(0);
            $table->timestamps();
        });

        Schema::create('erp_receipts', function (Blueprint $table) use ($document): void {
            $document($table, 'posted');
            $table->string('receipt_no', 40)->unique();
            $table->foreignId('party_id')->constrained('erp_parties')->restrictOnDelete();
            $table->foreignId('invoice_id')->nullable()->constrained('erp_invoices')->nullOnDelete();
            $table->date('receipt_date');
            $table->decimal('amount', 14, 2);
            $table->string('mode', 20)->default('bank');
            $table->string('reference', 100)->nullable();
        });

        Schema::create('erp_indents', function (Blueprint $table) use ($document): void {
            $document($table);
            $table->string('indent_no', 40)->unique();
            $table->date('indent_date');
            $table->string('department', 80)->nullable();
            $table->string('priority', 10)->default('normal');
            $table->string('source', 20)->default('manual');
            $table->text('notes')->nullable();
        });

        Schema::create('erp_indent_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('indent_id')->constrained('erp_indents')->cascadeOnDelete();
            $table->foreignId('item_id')->constrained('erp_items')->restrictOnDelete();
            $table->decimal('qty', 14, 3);
            $table->date('required_by')->nullable();
            $table->string('notes', 255)->nullable();
            $table->timestamps();
        });

        Schema::create('erp_purchase_orders', function (Blueprint $table) use ($document): void {
            $document($table);
            $table->string('po_no', 40)->unique();
            $table->foreignId('supplier_id')->constrained('erp_parties')->restrictOnDelete();
            $table->foreignId('indent_id')->nullable()->constrained('erp_indents')->nullOnDelete();
            $table->date('po_date');
            $table->date('delivery_date')->nullable();
            $table->string('payment_terms', 190)->nullable();
            $table->decimal('freight_amount', 14, 2)->default(0);
            $table->unsignedInteger('version')->default(1);
            $table->decimal('total_amount', 14, 2)->default(0);
            $table->text('terms')->nullable();
            $table->index(['supplier_id', 'status']);
        });

        Schema::create('erp_po_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('purchase_order_id')->constrained('erp_purchase_orders')->cascadeOnDelete();
            $table->foreignId('item_id')->constrained('erp_items')->restrictOnDelete();
            $table->decimal('qty', 14, 3);
            $table->decimal('rate', 14, 4);
            $table->decimal('tax_rate', 5, 2)->default(0);
            $table->decimal('received_qty', 14, 3)->default(0);
            $table->timestamps();
        });

        Schema::create('erp_gate_entries', function (Blueprint $table) use ($document): void {
            $document($table, 'open');
            $table->string('gate_no', 40)->unique();
            $table->date('entry_date');
            $table->foreignId('supplier_id')->nullable()->constrained('erp_parties')->nullOnDelete();
            $table->string('vehicle_no', 30);
            $table->string('challan_no', 60)->nullable();
            $table->decimal('invoice_weight_kg', 14, 3)->default(0);
            $table->decimal('gross_kg', 14, 3)->default(0);
            $table->decimal('tare_kg', 14, 3)->default(0);
            $table->decimal('net_kg', 14, 3)->default(0);
            $table->boolean('shortage_flag')->default(false);
        });

        Schema::create('erp_grns', function (Blueprint $table) use ($document): void {
            $document($table);
            $table->string('grn_no', 40)->unique();
            $table->date('grn_date');
            $table->foreignId('purchase_order_id')->nullable()->constrained('erp_purchase_orders')->nullOnDelete();
            $table->foreignId('gate_entry_id')->nullable()->constrained('erp_gate_entries')->nullOnDelete();
            $table->foreignId('supplier_id')->constrained('erp_parties')->restrictOnDelete();
            $table->foreignId('store_id')->nullable()->constrained('erp_stores')->nullOnDelete();
            $table->string('invoice_no', 60)->nullable();
            $table->date('invoice_date')->nullable();
            $table->decimal('weighbridge_net_kg', 14, 3)->nullable();
            $table->text('notes')->nullable();
        });

        Schema::create('erp_grn_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('grn_id')->constrained('erp_grns')->cascadeOnDelete();
            $table->foreignId('po_line_id')->nullable()->constrained('erp_po_lines')->nullOnDelete();
            $table->foreignId('item_id')->constrained('erp_items')->restrictOnDelete();
            $table->string('lot_no', 60);
            $table->unsignedInteger('bag_count')->nullable();
            $table->decimal('qty_kg', 14, 3);
            $table->decimal('accepted_kg', 14, 3)->default(0);
            $table->decimal('rate', 14, 4)->default(0);
            $table->string('qc_status', 15)->default('pending');
            $table->unsignedBigInteger('lot_id')->nullable()->index();
            $table->timestamps();
        });

        Schema::create('erp_granule_prices', function (Blueprint $table) use ($document): void {
            $document($table, 'active');
            $table->foreignId('item_id')->constrained('erp_items')->restrictOnDelete();
            $table->foreignId('supplier_id')->nullable()->constrained('erp_parties')->nullOnDelete();
            $table->date('price_date');
            $table->decimal('rate_per_kg', 12, 4);
            $table->index(['item_id', 'price_date']);
        });

        Schema::create('erp_lots', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('item_id')->constrained('erp_items')->restrictOnDelete();
            $table->string('lot_no', 60);
            $table->string('source_type', 20)->default('grn');
            $table->unsignedBigInteger('source_id')->nullable();
            $table->decimal('qty_kg', 14, 3)->default(0);
            $table->decimal('qty_pcs', 14, 3)->default(0);
            $table->decimal('rate', 14, 4)->default(0);
            $table->string('qc_status', 15)->default('pending');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['item_id', 'lot_no']);
        });

        Schema::create('erp_stock_ledger', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('item_id')->constrained('erp_items')->restrictOnDelete();
            $table->foreignId('lot_id')->nullable()->constrained('erp_lots')->nullOnDelete();
            $table->foreignId('store_id')->constrained('erp_stores')->restrictOnDelete();
            $table->foreignId('plant_id')->nullable()->constrained('hrms_branches')->nullOnDelete();
            $table->string('txn_type', 30);
            $table->unsignedBigInteger('txn_id')->nullable();
            $table->decimal('qty_kg_in', 14, 3)->default(0);
            $table->decimal('qty_kg_out', 14, 3)->default(0);
            $table->decimal('qty_pcs_in', 14, 3)->default(0);
            $table->decimal('qty_pcs_out', 14, 3)->default(0);
            $table->decimal('rate', 14, 4)->default(0);
            $table->decimal('value', 16, 2)->default(0);
            $table->unsignedBigInteger('reversal_of_id')->nullable()->index();
            $table->string('remarks', 255)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('posted_at')->useCurrent();
            $table->index(['item_id', 'store_id']);
            $table->index(['txn_type', 'txn_id']);
        });

        Schema::create('erp_barcodes', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 60)->unique();
            $table->string('entity_type', 20);
            $table->unsignedBigInteger('entity_id');
            $table->timestamp('printed_at')->nullable();
            $table->timestamps();
            $table->index(['entity_type', 'entity_id']);
        });
    }

    public function down(): void
    {
        foreach (['erp_barcodes', 'erp_stock_ledger', 'erp_lots', 'erp_granule_prices', 'erp_grn_lines', 'erp_grns', 'erp_gate_entries', 'erp_po_lines', 'erp_purchase_orders', 'erp_indent_lines', 'erp_indents', 'erp_receipts', 'erp_invoice_lines', 'erp_invoices', 'erp_dispatches', 'erp_sales_order_lines', 'erp_sales_orders', 'erp_quotation_lines', 'erp_quotations', 'erp_enquiries'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
