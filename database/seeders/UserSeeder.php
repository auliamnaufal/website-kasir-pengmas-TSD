<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use App\Models\User;

class UserSeeder extends Seeder
{
    /**
     * Demo accounts for local/QA. Nomor anggota is entered manually because it
     * is the login identity and never generated (ADR-0002).
     */
    public function run(): void
    {
        User::create([
            'nomor_anggota' => 'ADM00001',
            'name' => 'Admin User',
            'email' => 'admin@example.com',
            'password' => Hash::make('password'),
            'role' => 'admin',
            'nik' => '3200000000000001',
            'jabatan' => 'Direksi',
            'must_change_password' => false,
        ]);

        User::create([
            'nomor_anggota' => 'ANG00001',
            'name' => 'Karyawan User',
            'email' => 'karyawan@example.com',
            'password' => Hash::make('password'),
            'role' => 'kasir',
            'nik' => '3200000000000002',
            'jabatan' => 'Staff',
            'must_change_password' => false,
        ]);
    }
}
