<?php

namespace Database\Seeders;

use App\Models\JabatanConfig;
use Illuminate\Database\Seeder;

class JabatanConfigSeeder extends Seeder
{
    /**
     * Run the database seeds.
     *
     */
    public function run(): void
    {
        $defaults = [
            ['jabatan' => 'Staff', 'level' => 1, 'simpanan_wajib' => 100000],
            ['jabatan' => 'Kasubag', 'level' => 2, 'simpanan_wajib' => 150000],
            ['jabatan' => 'Kabag', 'level' => 3, 'simpanan_wajib' => 200000],
            ['jabatan' => 'Direksi', 'level' => 4, 'simpanan_wajib' => 250000],
        ];

        foreach ($defaults as $config) {
            JabatanConfig::updateOrCreate(['jabatan' => $config['jabatan']], $config);
        }
    }
}
