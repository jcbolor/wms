<?php

namespace App\Providers;

use App\Support\Tenancy\CurrentCustomer;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Scoped, so the customer context never leaks between requests or queued jobs.
        $this->app->scoped(CurrentCustomer::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Outside production, fail on lazy loading (N+1 queries), unknown attributes
        // and silently discarded mass-assignment instead of letting them slip through.
        Model::shouldBeStrict(! $this->app->isProduction());

        DB::prohibitDestructiveCommands($this->app->isProduction());

        Vite::prefetch(concurrency: 3);

        // Every customer-owned table starts with this column; the foreign key also indexes it.
        Blueprint::macro('forCustomer', function () {
            /** @var Blueprint $this */
            return $this->foreignId('customer_id')->constrained()->restrictOnDelete();
        });
    }
}
