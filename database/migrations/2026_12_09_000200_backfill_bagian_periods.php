<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('piutang')->whereNotNull('bagian_id')->orderBy('id')->chunkById(200, function ($rows) {
            foreach ($rows as $row) {
                DB::table('piutang')->where('id', $row->id)->update([
                    'period' => \Carbon\Carbon::parse($row->created_at)->format('Y-m'),
                ]);
            }
        });
    }

    public function down(): void
    {
        // Period labels are data; no safe automatic reversal.
    }
};
