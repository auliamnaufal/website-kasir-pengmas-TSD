<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Bagian-owned potong-gaji orders must name who requested the purchase (§6.3). */
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->string('diminta_oleh')->nullable()->after('user_id');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn('diminta_oleh');
        });
    }
};
