<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->unsignedBigInteger('created_by')->nullable();
        });
        Schema::table('orders', function (Blueprint $table) {
            $table->unsignedBigInteger('created_by')->nullable();
        });
        Schema::table('payments', function (Blueprint $table) {
            $table->unsignedBigInteger('created_by')->nullable();
        });
        Schema::table('piutang', function (Blueprint $table) {
            $table->unsignedBigInteger('created_by')->nullable();
        });

        // SQLite cannot add or drop foreign keys after table creation; production
        // runs MySQL, where these history-protecting constraints are enforced.
        if (DB::getDriverName() === 'sqlite') {
            return;
        }

        foreach (['products', 'orders', 'payments', 'piutang'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table) {
                $table->foreign('created_by')->references('user_id')->on('users')->onDelete('set null');
            });
        }

        Schema::table('order_details', function (Blueprint $table) {
            $table->dropForeign(['product_id']);
            $table->foreign('product_id')->references('product_id')->on('products')->onDelete('restrict');
        });

        Schema::table('piutang', function (Blueprint $table) {
            $table->dropForeign(['user_id']);
            $table->foreign('user_id')->references('user_id')->on('users')->onDelete('restrict');
        });

        Schema::table('kredit_barang', function (Blueprint $table) {
            $table->foreign('dibuat_oleh')->references('user_id')->on('users')->onDelete('set null');
        });

        Schema::table('kredit_angsuran', function (Blueprint $table) {
            $table->foreign('dibayar_oleh')->references('user_id')->on('users')->onDelete('set null');
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn('created_by');
        });
        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn('created_by');
        });
        Schema::table('payments', function (Blueprint $table) {
            $table->dropColumn('created_by');
        });

        if (DB::getDriverName() === 'sqlite') {
            Schema::table('piutang', function (Blueprint $table) {
                $table->dropColumn('created_by');
            });

            return;
        }

        Schema::table('kredit_angsuran', function (Blueprint $table) {
            $table->dropForeign(['dibayar_oleh']);
        });
        Schema::table('kredit_barang', function (Blueprint $table) {
            $table->dropForeign(['dibuat_oleh']);
        });
        Schema::table('piutang', function (Blueprint $table) {
            $table->dropForeign(['created_by']);
            $table->dropColumn('created_by');
            $table->dropForeign(['user_id']);
            $table->foreign('user_id')->references('user_id')->on('users')->onDelete('cascade');
        });
        Schema::table('order_details', function (Blueprint $table) {
            $table->dropForeign(['product_id']);
            $table->foreign('product_id')->references('product_id')->on('products')->onDelete('cascade');
        });
        foreach (['products', 'orders', 'payments'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table) {
                $table->dropForeign(['created_by']);
            });
        }
    }
};
