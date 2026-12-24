<?php

namespace App\Modules\Foundation;

use App\Modules\Foundation\Contracts\ContactDirectory;
use App\Modules\Foundation\Contracts\DeliveryRequests;
use App\Modules\Foundation\Contracts\EmployeeDirectory;
use App\Modules\Foundation\Contracts\IncomingGoods;
use App\Modules\Foundation\Contracts\StockReservations;
use App\Modules\Foundation\Contracts\TaxableTransactions;
use App\Modules\Foundation\Http\Middleware\EnsureModuleEnabled;
use App\Modules\Foundation\Listeners\LogAuthEvents;
use App\Modules\Foundation\Models\Company;
use App\Modules\Foundation\Services\Attachables;
use App\Modules\Foundation\Services\CurrentCompany;
use App\Modules\Foundation\Services\Deletions;
use App\Modules\Foundation\Services\ModuleRegistry;
use App\Modules\Foundation\Services\PermissionChecker;
use App\Modules\Foundation\Services\Reopenings;
use App\Modules\Foundation\Support\ModuleDefinition;
use App\Modules\Foundation\Support\NoContacts;
use App\Modules\Foundation\Support\NoDeliveryRequests;
use App\Modules\Foundation\Support\NoEmployees;
use App\Modules\Foundation\Support\NoIncomingGoods;
use App\Modules\Foundation\Support\ReservationBook;
use App\Modules\Foundation\Support\TaxableLedger;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

/**
 * Foundation is the one module every install has. It owns companies, users, roles,
 * fiscal periods, document numbers, the activity log and the per-company module switches.
 * It depends on no other module; the others depend on it.
 */
class FoundationServiceProvider extends ServiceProvider
{
    public const PERMISSIONS = [
        'foundation.companies.view', 'foundation.companies.create', 'foundation.companies.configure',
        'foundation.users.view', 'foundation.users.create', 'foundation.users.configure',
        'foundation.roles.view', 'foundation.roles.configure',
        'foundation.modules.view', 'foundation.modules.configure',
        'foundation.periods.view', 'foundation.periods.configure', 'foundation.periods.post_closed',
        'foundation.payments.view', 'foundation.payments.configure',
        'foundation.numbering.view',
        'foundation.activity.view',
    ];

    public function register(): void
    {
        $this->app->singleton(ModuleRegistry::class);
        $this->app->singleton(Attachables::class);
        $this->app->singleton(Deletions::class);
        $this->app->singleton(Reopenings::class);
        $this->app->scoped(CurrentCompany::class);
        $this->app->scoped(PermissionChecker::class);
        // Stand-ins so a module that reads these works alone; the module that supplies them rebinds.
        $this->app->bind(IncomingGoods::class, NoIncomingGoods::class);
        $this->app->bind(StockReservations::class, ReservationBook::class);
        $this->app->bind(DeliveryRequests::class, NoDeliveryRequests::class);
        $this->app->bind(TaxableTransactions::class, TaxableLedger::class);
        $this->app->bind(EmployeeDirectory::class, NoEmployees::class);
        $this->app->bind(ContactDirectory::class, NoContacts::class);
    }

    public function boot(Router $router): void
    {
        $types = $this->app->make(Attachables::class);
        $types->register('company', Company::class, 'foundation.companies.view', 'foundation.companies.configure');
        $this->app->make(Deletions::class)->never('company', 'A company cannot be deleted. Switch off its modules or users instead.');
        $this->loadMigrationsFrom(__DIR__.'/Database/migrations');
        $this->loadRoutesFrom(__DIR__.'/routes/web.php');

        // The web-group middleware (EnsureUserActive, ResolveCompany, ShareFoundationProps) is listed in bootstrap/app.php,
        // because the framework rebuilds the group after providers boot.
        $router->aliasMiddleware('module', EnsureModuleEnabled::class);

        $this->app->make(ModuleRegistry::class)->register(new ModuleDefinition(
            key: 'foundation',
            name: 'Setup',
            group: 'Setup',
            icon: 'settings',
            navigation: [
                ['title' => 'Company', 'icon' => 'building', 'href' => '/foundation/companies', 'permission' => 'foundation.companies.view'],
                ['title' => 'Users', 'icon' => 'users', 'href' => '/foundation/users', 'permission' => 'foundation.users.view'],
                ['title' => 'Roles', 'icon' => 'shield', 'href' => '/foundation/roles', 'permission' => 'foundation.roles.view'],
                ['title' => 'Modules', 'icon' => 'blocks', 'href' => '/foundation/modules', 'permission' => 'foundation.modules.view'],
                ['title' => 'Payment terms', 'icon' => 'wallet', 'href' => '/foundation/payment-terms', 'permission' => 'foundation.payments.view'],
                ['title' => 'Payment methods', 'icon' => 'banknote', 'href' => '/foundation/payment-methods', 'permission' => 'foundation.payments.view'],
                ['title' => 'Fiscal periods', 'icon' => 'calendar', 'href' => '/foundation/periods', 'permission' => 'foundation.periods.view'],
                ['title' => 'Document numbers', 'icon' => 'hash', 'href' => '/foundation/numbering', 'permission' => 'foundation.numbering.view'],
                ['title' => 'Activity log', 'icon' => 'history', 'href' => '/foundation/activity', 'permission' => 'foundation.activity.view'],
                ['title' => 'Deleted records', 'icon' => 'archive', 'href' => '/foundation/deleted', 'permission' => 'foundation.activity.view'],
            ],
            permissions: self::PERMISSIONS,
            core: true,
        ));

        // Dotted abilities ("inventory.stock.view") are role permissions; plain Gate abilities are untouched.
        Gate::before(function ($user, string $ability) {
            return str_contains($ability, '.') ? app(PermissionChecker::class)->allows($user, $ability) : null;
        });

        $listener = LogAuthEvents::class;
        Event::listen(Login::class, [$listener, 'onLogin']);
        Event::listen(Logout::class, [$listener, 'onLogout']);
        Event::listen(Failed::class, [$listener, 'onFailed']);
        Event::listen(Lockout::class, [$listener, 'onLockout']);
    }
}
