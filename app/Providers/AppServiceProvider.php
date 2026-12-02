<?php

namespace App\Providers;

use App\Models\Encounter;
use App\Models\Patient;
use App\Observers\ClinicalAuditObserver;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Patient::observe(ClinicalAuditObserver::class);
        Encounter::observe(ClinicalAuditObserver::class);
    }
}
