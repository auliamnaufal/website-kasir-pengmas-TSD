<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::table('users')->where('nomor_anggota', 'KOPKAR01')->exists()) {
            return;
        }

        DB::table('users')
            ->where('nomor_anggota', 'ADM00001')
            ->update(['nomor_anggota' => 'KOPKAR01']);
    }

    public function down(): void
    {
        if (DB::table('users')->where('nomor_anggota', 'ADM00001')->exists()) {
            return;
        }

        DB::table('users')
            ->where('nomor_anggota', 'KOPKAR01')
            ->update(['nomor_anggota' => 'ADM00001']);
    }
};
