<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('kas_transaksi', function (Blueprint $table) {
            $table->string('unit')->default('pertokoan')->after('amount');
            $table->string('kategori')->nullable()->after('unit');
            $table->index(['unit', 'occurred_at']);
        });

        Schema::table('simpanan', function (Blueprint $table) {
            $table->string('arah')->default('masuk')->after('jenis');
        });

        Schema::create('simpanan_pokok', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->foreign('user_id')->references('user_id')->on('users')->onDelete('cascade');
            $table->decimal('jumlah', 15, 2);
            $table->string('arah')->default('masuk');
            $table->date('tanggal');
            $table->string('keterangan')->nullable();
            $table->unsignedBigInteger('dibuat_oleh')->nullable();
            $table->foreign('dibuat_oleh')->references('user_id')->on('users')->onDelete('set null');
            $table->timestamps();
            $table->index(['user_id', 'tanggal']);
        });

        Schema::create('pinjaman_angsuran_pembayaran', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('pinjaman_angsuran_id');
            $table->foreign('pinjaman_angsuran_id', 'pembayaran_angsuran_fk')->references('id')->on('pinjaman_angsuran')->onDelete('cascade');
            $table->decimal('jumlah', 15, 2);
            $table->timestamp('dibayar_pada');
            $table->string('sumber')->default('tunai');
            $table->string('catatan')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->foreign('created_by')->references('user_id')->on('users')->onDelete('set null');
            $table->timestamps();
            $table->index(['pinjaman_angsuran_id', 'dibayar_pada'], 'pembayaran_angsuran_index');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->string('kelompok_penagihan')->default('pegawai_pdam')->after('bagian_id');
        });

        Schema::table('bagian', function (Blueprint $table) {
            $table->unsignedBigInteger('induk_id')->nullable()->after('nama');
            $table->unsignedBigInteger('kepala_user_id')->nullable()->after('induk_id');
            $table->foreign('induk_id')->references('id')->on('bagian')->onDelete('set null');
            $table->foreign('kepala_user_id')->references('user_id')->on('users')->onDelete('set null');
        });

        Schema::table('categories', function (Blueprint $table) {
            $table->string('jenis_piutang')->default('pertokoan')->after('category_name');
        });

        Schema::create('mata_anggaran', function (Blueprint $table) {
            $table->id();
            $table->string('kode')->unique();
            $table->string('nama');
            $table->string('kelompok')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::table('products', function (Blueprint $table) {
            $table->string('jenis_permintaan')->nullable()->after('category_id');
            $table->boolean('is_layanan')->default(false)->after('jenis_permintaan');
            $table->unsignedBigInteger('mata_anggaran_id')->nullable()->after('kode_perkiraan');
            $table->foreign('mata_anggaran_id')->references('id')->on('mata_anggaran')->onDelete('set null');
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->string('peruntukan')->nullable()->after('peminta_user_id');
        });

        Schema::create('pengaturan', function (Blueprint $table) {
            $table->id();
            $table->string('kunci')->unique();
            $table->text('nilai')->nullable();
            $table->timestamps();
        });

        Schema::create('kas_saldo_awal', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('tahun');
            $table->string('unit')->default('simpan_pinjam');
            $table->decimal('jumlah', 15, 2)->default(0);
            $table->timestamps();
            $table->unique(['tahun', 'unit']);
        });

        Schema::create('kas_fisik', function (Blueprint $table) {
            $table->id();
            $table->date('tanggal');
            $table->string('pemegang');
            $table->decimal('jumlah', 15, 2);
            $table->unsignedBigInteger('created_by')->nullable();
            $table->foreign('created_by')->references('user_id')->on('users')->onDelete('set null');
            $table->timestamps();
            $table->index(['tanggal']);
        });

        $now = now();
        DB::table('mata_anggaran')->insert([
            ['kode' => '96.01.99', 'nama' => 'Konsumsi', 'kelompok' => 'Konsumsi', 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
            ['kode' => '96.02.11', 'nama' => 'ATK', 'kelompok' => 'ATK', 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
            ['kode' => '96.02.12', 'nama' => 'Fotocopy', 'kelompok' => 'Fotocopy', 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
            ['kode' => '96.02.51', 'nama' => 'Rapat', 'kelompok' => 'Konsumsi', 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
            ['kode' => '96.02.52', 'nama' => 'Tamu', 'kelompok' => 'Konsumsi', 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
            ['kode' => '96.02.60', 'nama' => 'Materai', 'kelompok' => 'ATK', 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
            ['kode' => '96.02.90', 'nama' => 'Lain-lain', 'kelompok' => 'ATK', 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
            ['kode' => '96.08.23', 'nama' => 'Banwas', 'kelompok' => 'ATK', 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
        ]);

        DB::table('pengaturan')->insert([
            ['kunci' => 'nama_instansi', 'nilai' => 'KANTOR PDAM KABUPATEN GRESIK', 'created_at' => $now, 'updated_at' => $now],
            ['kunci' => 'nama_koperasi', 'nilai' => 'KOPKAR "TIRTA SUCI"', 'created_at' => $now, 'updated_at' => $now],
            ['kunci' => 'kota', 'nilai' => 'Gresik', 'created_at' => $now, 'updated_at' => $now],
            ['kunci' => 'ketua', 'nilai' => null, 'created_at' => $now, 'updated_at' => $now],
            ['kunci' => 'bendahara_sp', 'nilai' => null, 'created_at' => $now, 'updated_at' => $now],
            ['kunci' => 'bendahara_pertokoan', 'nilai' => null, 'created_at' => $now, 'updated_at' => $now],
            ['kunci' => 'administrator_pertokoan', 'nilai' => null, 'created_at' => $now, 'updated_at' => $now],
        ]);
    }

    public function down(): void
    {
        Schema::table('orders', fn (Blueprint $table) => $table->dropColumn('peruntukan'));
        Schema::table('products', function (Blueprint $table) {
            $table->dropForeign(['mata_anggaran_id']);
            $table->dropColumn(['jenis_permintaan', 'is_layanan', 'mata_anggaran_id']);
        });
        Schema::dropIfExists('mata_anggaran');
        Schema::table('categories', fn (Blueprint $table) => $table->dropColumn('jenis_piutang'));
        Schema::table('bagian', function (Blueprint $table) {
            $table->dropForeign(['induk_id']);
            $table->dropForeign(['kepala_user_id']);
            $table->dropColumn(['induk_id', 'kepala_user_id']);
        });
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('kelompok_penagihan'));
        Schema::dropIfExists('pinjaman_angsuran_pembayaran');
        Schema::dropIfExists('simpanan_pokok');
        Schema::table('simpanan', fn (Blueprint $table) => $table->dropColumn('arah'));
        Schema::dropIfExists('kas_fisik');
        Schema::dropIfExists('kas_saldo_awal');
        Schema::dropIfExists('pengaturan');
        Schema::table('kas_transaksi', function (Blueprint $table) {
            $table->dropIndex(['unit', 'occurred_at']);
            $table->dropColumn(['unit', 'kategori']);
        });
    }
};
