<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('contracts', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->string('lead_id')->nullable();
            $table->string('customer_name');
            $table->string('contract_title');
            $table->decimal('amount', 12, 2);
            $table->string('currency')->default('IDR');
            $table->string('status')->default('DRAFT'); // DRAFT, SIGNED
            $table->string('invoice_status')->default('PENDING'); // PENDING, CREATED, FAILED
            $table->string('erpnext_invoice_id')->nullable();
            $table->string('payment_status')->default('UNPAID'); // UNPAID, PAID
            $table->timestamps();

            $table->foreign('lead_id')->references('id')->on('leads')->onDelete('set null');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('contracts');
    }
};
