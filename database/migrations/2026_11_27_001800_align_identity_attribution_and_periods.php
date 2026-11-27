<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Spec issue #18.
 *
 * - Membership rows no longer carry login credentials: password becomes
 *   nullable and every `anggota` row loses its password after the backup.
 * - Sales store the known buyer and the office requester as member relations.
 * - Settlement may be paid by payroll deduction (no cash movement).
 * - Fields the client does not use are dropped (nik, gaji, max potongan).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('password')->nullable()->change();
        });

        if (Schema::hasColumn('users', 'nik')) {
            if (Schema::hasIndex('users', 'users_nik_unique')) {
                Schema::table('users', function (Blueprint $table) {
                    $table->dropUnique('users_nik_unique');
                });
            }
            Schema::table('users', function (Blueprint $table) {
                $table->dropColumn('nik');
            });
        }

        if (Schema::hasColumn('users', 'gaji')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropColumn('gaji');
            });
        }

        if (Schema::hasColumn('jabatan_configs', 'max_potongan_persen')) {
            Schema::table('jabatan_configs', function (Blueprint $table) {
                $table->dropColumn('max_potongan_persen');
            });
        }

        Schema::table('orders', function (Blueprint $table) {
            $table->unsignedBigInteger('pembeli_user_id')->nullable()->after('user_id');
            $table->unsignedBigInteger('peminta_user_id')->nullable()->after('pembeli_user_id');
            $table->index('pembeli_user_id');
            $table->index('peminta_user_id');
        });

        if (DB::getDriverName() !== 'sqlite') {
            Schema::table('orders', function (Blueprint $table) {
                $table->foreign('pembeli_user_id')->references('user_id')->on('users')->onDelete('set null');
                $table->foreign('peminta_user_id')->references('user_id')->on('users')->onDelete('set null');
            });
        }

        Schema::table('tagihan_pelunasan', function (Blueprint $table) {
            $table->enum('method', ['tunai', 'transfer', 'potong_gaji'])->change();
        });

        // Only Admin and Kasir keep login credentials (ADR-0001 amendment).
        DB::table('users')
            ->where('role', 'anggota')
            ->update(['password' => null, 'must_change_password' => false]);
    }

    public function down(): void
    {
        Schema::table('tagihan_pelunasan', function (Blueprint $table) {
            $table->enum('method', ['tunai', 'transfer'])->change();
        });

        if (DB::getDriverName() !== 'sqlite') {
            Schema::table('orders', function (Blueprint $table) {
                $table->dropForeign(['pembeli_user_id']);
                $table->dropForeign(['peminta_user_id']);
            });
        }

        Schema::table('orders', function (Blueprint $table) {
            $table->dropIndex(['pembeli_user_id']);
            $table->dropIndex(['peminta_user_id']);
            $table->dropColumn(['pembeli_user_id', 'peminta_user_id']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->string('nik')->nullable()->unique()->after('name');
            $table->decimal('gaji', 12, 2)->nullable()->after('jabatan');
        });

        Schema::table('jabatan_configs', function (Blueprint $table) {
            $table->decimal('max_potongan_persen', 5, 2)->default(50)->after('simpanan_wajib');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->string('password')->nullable(false)->change();
        });
    }
};
