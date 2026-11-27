<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('order_details', function (Blueprint $table) {
            $table->decimal('unit_cost', 15, 2)->nullable()->after('unit_price');
        });

        if (DB::getDriverName() === 'sqlite') {
            return;
        }

        DB::statement('ALTER TABLE order_details MODIFY unit_price DECIMAL(15,2) NOT NULL');
        DB::statement('ALTER TABLE payments MODIFY payment_amount DECIMAL(15,2) NOT NULL');
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'sqlite') {
            DB::statement('ALTER TABLE order_details MODIFY unit_price DECIMAL(8,2) NOT NULL');
            DB::statement('ALTER TABLE payments MODIFY payment_amount DECIMAL(8,2) NOT NULL');
        }

        Schema::table('order_details', function (Blueprint $table) {
            $table->dropColumn('unit_cost');
        });
    }
};
