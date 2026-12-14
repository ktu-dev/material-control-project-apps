<?php

namespace App\Providers;

use App\Models\MaterialRequest;
use App\Models\MaterialRequestEdit;
use App\Models\MtoRevision;
use App\Models\MtoRevisionEdit;
use App\Models\Project;
use App\Observers\ActivityObserver;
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
        MaterialRequest::observe(ActivityObserver::class);
        MaterialRequestEdit::observe(ActivityObserver::class);
        MtoRevision::observe(ActivityObserver::class);
        MtoRevisionEdit::observe(ActivityObserver::class);
        Project::observe(ActivityObserver::class);
    }
}
