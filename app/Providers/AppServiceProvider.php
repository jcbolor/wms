<?php

namespace App\Providers;

use App\Models\ApprovalRule;
use App\Models\Customer;
use App\Models\CycleCount;
use App\Models\DeliveryShortfall;
use App\Models\InventoryAdjustment;
use App\Models\Product;
use App\Models\Receipt;
use App\Models\Role;
use App\Models\Sku;
use App\Models\StockRequest;
use App\Models\StockRequestLine;
use App\Models\StockReturn;
use App\Models\StockTransaction;
use App\Models\Store;
use App\Models\Supplier;
use App\Models\TransferRequest;
use App\Models\User;
use App\Models\Warehouse;
use App\Support\Dashboard\WorkAlerts;
use App\Support\Tenancy\CurrentCustomer;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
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

        // New floor work is pushed to the people who do it as soon as it is waiting for them.
        foreach (WorkAlerts::watchedModels() as $model) {
            $model::saved(fn ($record) => app(WorkAlerts::class)->saved($record));
        }

        // The emailed link opens the app's own reset page. The email address is typed there,
        // not carried in the link, so it never sits in browser history or server logs.
        ResetPassword::createUrlUsing(fn (User $user, string $token): string => url("/reset-password/{$token}"));

        // Short, stable names in polymorphic columns (audit log, API tokens) instead of class names.
        Relation::enforceMorphMap([
            'customer' => Customer::class,
            'user' => User::class,
            'role' => Role::class,
            'approval_rule' => ApprovalRule::class,
            'warehouse' => Warehouse::class,
            'product' => Product::class,
            'sku' => Sku::class,
            'store' => Store::class,
            'supplier' => Supplier::class,
            'stock_transaction' => StockTransaction::class,
            'receipt' => Receipt::class,
            'transfer_request' => TransferRequest::class,
            'inventory_adjustment' => InventoryAdjustment::class,
            'cycle_count' => CycleCount::class,
            'stock_request' => StockRequest::class,
            'stock_request_line' => StockRequestLine::class,
            'stock_return' => StockReturn::class,
            'delivery_shortfall' => DeliveryShortfall::class,
        ]);

        // Every customer-owned table starts with this column; the foreign key also indexes it.
        Blueprint::macro('forCustomer', function () {
            /** @var Blueprint $this */
            return $this->foreignId('customer_id')->constrained()->restrictOnDelete();
        });

        // Abilities are permission keys (App\Enums\Permission), granted through the user's roles.
        Gate::before(fn (User $user, string $ability) => $user->hasPermission($ability) ? true : null);

        // Users are not customer-scoped by a global scope (sign-in needs them first),
        // so route lookups are limited to the current customer here.
        Route::bind('user', fn (string $value) => User::query()
            ->where('customer_id', app(CurrentCustomer::class)->id())
            ->findOrFail($value));
    }
}
