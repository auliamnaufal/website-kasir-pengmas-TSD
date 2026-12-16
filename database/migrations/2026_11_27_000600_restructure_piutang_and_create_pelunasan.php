<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tagihan (spec §6.2/§6.4): a piutang row belongs to exactly one owner —
     * a member (user_id) or a bagian (bagian_id) — and settlements are recorded
     * once per owner+period in tagihan_pelunasan. Corrections are append-only
     * `penyesuaian` rows with a signed amount.
     */
    public function up(): void
    {
        Schema::create('tagihan_pelunasan', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->foreign('user_id')->references('user_id')->on('users')->onDelete('set null');
            $table->unsignedBigInteger('bagian_id')->nullable();
            $table->foreign('bagian_id')->references('id')->on('bagian')->onDelete('set null');
            $table->string('period');
            $table->decimal('amount', 15, 2);
            $table->enum('method', ['tunai', 'transfer']);
            $table->timestamp('paid_at');
            $table->unsignedBigInteger('paid_by')->nullable();
            $table->foreign('paid_by')->references('user_id')->on('users')->onDelete('set null');
            $table->string('note')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->foreign('created_by')->references('user_id')->on('users')->onDelete('set null');
            $table->timestamps();

            $table->index(['period']);
            $table->index(['user_id', 'period']);
            $table->index(['bagian_id', 'period']);
        });

        if (DB::getDriverName() === 'sqlite') {
            $this->rebuildPiutang();

            return;
        }

        DB::statement('ALTER TABLE piutang MODIFY user_id BIGINT UNSIGNED NULL');
        DB::statement("ALTER TABLE piutang MODIFY source_type ENUM('pembelian','pinjaman','kredit','penyesuaian') NOT NULL");

        Schema::table('piutang', function (Blueprint $table) {
            // Owner FKs must not be SET NULL: the XOR check below needs exactly one owner,
            // and MySQL/MariaDB refuse a CHECK on a column with a SET NULL action.
            $table->unsignedBigInteger('bagian_id')->nullable()->after('user_id');
            $table->foreign('bagian_id')->references('id')->on('bagian')->onDelete('restrict');
            $table->string('keterangan')->nullable()->after('amount');
            $table->unsignedBigInteger('pelunasan_id')->nullable()->after('period');
            $table->foreign('pelunasan_id')->references('id')->on('tagihan_pelunasan')->onDelete('set null');
        });

        DB::statement('ALTER TABLE piutang ADD CONSTRAINT piutang_owner_xor CHECK ((user_id IS NULL) <> (bagian_id IS NULL))');
    }

    /**
     * SQLite cannot alter an enum check or add FKs after creation, so the
     * ledger is rebuilt in place with the same rows.
     */
    private function rebuildPiutang(): void
    {
        Schema::create('piutang_temp', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->foreign('user_id')->references('user_id')->on('users')->onDelete('restrict');
            $table->unsignedBigInteger('bagian_id')->nullable();
            $table->foreign('bagian_id')->references('id')->on('bagian')->onDelete('restrict');
            $table->enum('source_type', ['pembelian', 'pinjaman', 'kredit', 'penyesuaian']);
            $table->unsignedBigInteger('source_id');
            $table->decimal('amount', 15, 2);
            $table->string('keterangan')->nullable();
            $table->enum('status', ['belum_lunas', 'lunas'])->default('belum_lunas');
            $table->string('period');
            $table->unsignedBigInteger('pelunasan_id')->nullable();
            $table->foreign('pelunasan_id')->references('id')->on('tagihan_pelunasan')->onDelete('set null');
            $table->timestamp('settled_at')->nullable();
            $table->unsignedBigInteger('settled_by')->nullable();
            $table->foreign('settled_by')->references('user_id')->on('users')->onDelete('set null');
            $table->unsignedBigInteger('created_by')->nullable();
            $table->foreign('created_by')->references('user_id')->on('users')->onDelete('set null');
            $table->timestamps();
        });

        DB::statement('INSERT INTO piutang_temp (id, user_id, source_type, source_id, amount, status, period, settled_at, settled_by, created_by, created_at, updated_at)
            SELECT id, user_id, source_type, source_id, amount, status, period, settled_at, settled_by, created_by, created_at, updated_at FROM piutang');

        Schema::drop('piutang');
        Schema::rename('piutang_temp', 'piutang');
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'sqlite') {
            DB::statement('ALTER TABLE piutang DROP CHECK piutang_owner_xor');
            Schema::table('piutang', function (Blueprint $table) {
                $table->dropForeign(['pelunasan_id']);
                $table->dropForeign(['bagian_id']);
                $table->dropColumn(['pelunasan_id', 'bagian_id', 'keterangan']);
            });
            DB::statement("ALTER TABLE piutang MODIFY source_type ENUM('pembelian','pinjaman','kredit') NOT NULL");
            DB::statement('ALTER TABLE piutang MODIFY user_id BIGINT UNSIGNED NOT NULL');
        }

        Schema::dropIfExists('tagihan_pelunasan');
    }
};
