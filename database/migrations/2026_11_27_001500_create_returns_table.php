<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('returns', function (Blueprint $table) {
            $table->id();
            $table->enum('type', ['anggota', 'supplier']);
            $table->unsignedBigInteger('order_detail_id')->nullable();
            $table->foreign('order_detail_id')->references('order_detail_id')->on('order_details')->onDelete('set null');
            $table->unsignedBigInteger('batch_id')->nullable();
            $table->foreign('batch_id')->references('id')->on('product_batches')->onDelete('set null');
            $table->unsignedBigInteger('product_id');
            $table->foreign('product_id')->references('product_id')->on('products')->onDelete('restrict');
            $table->integer('qty');
            $table->enum('condition', ['layak_jual', 'tidak_layak']);
            $table->decimal('refund_amount', 15, 2)->nullable();
            $table->enum('refund_method', ['tunai', 'transfer', 'tagihan'])->nullable();
            $table->string('credit_note_ref')->nullable();
            $table->string('reason');
            $table->unsignedBigInteger('created_by')->nullable();
            $table->foreign('created_by')->references('user_id')->on('users')->onDelete('set null');
            $table->unsignedBigInteger('piutang_id')->nullable();
            $table->foreign('piutang_id')->references('id')->on('piutang')->onDelete('set null');
            $table->timestamp('occurred_at');
            $table->timestamp('cancelled_at')->nullable();
            $table->unsignedBigInteger('cancelled_by')->nullable();
            $table->foreign('cancelled_by')->references('user_id')->on('users')->onDelete('set null');
            $table->string('cancel_reason')->nullable();
            $table->timestamps();

            $table->index(['type', 'occurred_at']);
            $table->index(['product_id', 'occurred_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('returns');
    }
};
