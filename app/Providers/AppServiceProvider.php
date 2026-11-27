<?php

namespace App\Providers;

use App\Services\Laporan\KreditUnitLaporan;
use App\Services\Laporan\PosUnitLaporan;
use App\Services\Laporan\SimpanPinjamUnitLaporan;
use App\Services\LaporanService;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Unit usaha yang ikut laporan lintas unit. Unit baru cukup menambah
        // kelasnya ke daftar tag ini.
        $this->app->tag([
            PosUnitLaporan::class,
            SimpanPinjamUnitLaporan::class,
            KreditUnitLaporan::class,
        ], 'laporan.unit');
        $this->app->bind(LaporanService::class, fn ($app) => new LaporanService($app->tagged('laporan.unit')));
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        //
    }
}
