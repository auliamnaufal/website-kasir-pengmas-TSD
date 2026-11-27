<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_batches', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('product_id');
            $table->foreign('product_id')->references('product_id')->on('products')->onDelete('restrict');
            $table->unsignedBigInteger('stock_receipt_id');
            $table->foreign('stock_receipt_id')->references('id')->on('stock_receipts')->onDelete('restrict');
            $table->date('expiry_date')->nullable();
            $table->integer('qty_received');
            $table->integer('qty_remaining');
            $table->decimal('unit_cost', 15, 2);
            $table->timestamp('received_at');
            $table->timestamps();

            $table->index(['product_id', 'expiry_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_batches');
    }
};
