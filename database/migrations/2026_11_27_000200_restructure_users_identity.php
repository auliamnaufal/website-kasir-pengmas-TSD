<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Nomor Anggota replaces employee_id and is the login identity (ADR-0002).
        // Keep the existing unique index; MySQL and SQLite both allow many NULLs in it.
        Schema::table('users', function (Blueprint $table) {
            $table->renameColumn('employee_id', 'nomor_anggota');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->string('email')->nullable()->change();
            $table->string('phone')->nullable()->after('email');
        });

        // MySQL cannot drop an enum value while rows still use it: widen, backfill,
        // then narrow (spec §11).
        Schema::table('users', function (Blueprint $table) {
            $table->enum('role', ['admin', 'karyawan', 'kasir', 'anggota'])->change();
        });

        DB::table('users')->where('role', 'karyawan')->update(['role' => 'kasir']);

        Schema::table('users', function (Blueprint $table) {
            $table->enum('role', ['admin', 'kasir', 'anggota'])->change();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->unsignedBigInteger('bagian_id')->nullable()->after('jabatan');
            $table->boolean('is_active')->default(true)->after('bagian_id');
            $table->boolean('must_change_password')->default(true)->after('is_active');
            $table->unsignedBigInteger('created_by')->nullable()->after('must_change_password');
        });

        if (DB::getDriverName() !== 'sqlite') {
            Schema::table('users', function (Blueprint $table) {
                $table->foreign('bagian_id')->references('id')->on('bagian')->onDelete('set null');
                $table->foreign('created_by')->references('user_id')->on('users')->onDelete('set null');
            });
        }

        // Only accounts created after this migration must change their password on
        // first login; existing accounts keep the password they already know.
        DB::table('users')->update(['must_change_password' => false]);
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'sqlite') {
            Schema::table('users', function (Blueprint $table) {
                $table->dropForeign(['bagian_id']);
                $table->dropForeign(['created_by']);
            });
        }

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['phone', 'bagian_id', 'is_active', 'must_change_password', 'created_by']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->enum('role', ['admin', 'karyawan', 'kasir', 'anggota'])->change();
        });

        DB::table('users')->whereIn('role', ['kasir', 'anggota'])->update(['role' => 'karyawan']);

        Schema::table('users', function (Blueprint $table) {
            $table->enum('role', ['admin', 'karyawan'])->change();
        });

        DB::table('users')->whereNull('email')->update(['email' => '']);
        Schema::table('users', function (Blueprint $table) {
            $table->string('email')->nullable(false)->change();
            $table->renameColumn('nomor_anggota', 'employee_id');
        });
    }
};
