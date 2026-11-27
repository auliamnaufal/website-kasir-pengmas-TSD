<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\StockService;
use Illuminate\Console\Command;

class SnapshotStock extends Command
{
    protected $signature = 'stok:snapshot-awal';

    protected $description = 'Buat batch saldo awal untuk produk yang punya stok tetapi belum punya batch (go-live)';

    public function handle(StockService $stock): int
    {
        $admin = User::where('role', 'admin')->orderBy('user_id')->first();

        if (! $admin) {
            $this->error('Tidak ada akun admin untuk dicatat sebagai pembuat snapshot.');

            return self::FAILURE;
        }

        $count = $stock->openingSnapshot($admin);

        $this->info($count > 0
            ? "Snapshot saldo awal dibuat untuk {$count} produk."
            : 'Semua produk berstok sudah memiliki batch.');

        return self::SUCCESS;
    }
}
