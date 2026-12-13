<?php

namespace App\Providers;

use App\Models\UserManagement\UserModel;
use App\Services\Approval\DepartmentApproverResolver;
use App\Services\BrowserPdfRenderer;
use App\Services\PdfRenderer;
use App\Support\Authorization\DepartmentApproverPermissionBundle;
use App\Support\MobileApi\LocalMdnsDiscovery;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(PdfRenderer::class, BrowserPdfRenderer::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        if ($this->app->runningInConsole() && ! $this->app->runningUnitTests()) {
            LocalMdnsDiscovery::register();
        }

        Gate::before(function ($user, string $ability): ?bool {
            if (! DepartmentApproverPermissionBundle::isDerivedActionAbility($ability) || ! $user instanceof UserModel) {
                return null;
            }

            return app(DepartmentApproverResolver::class)->isUsableDepartmentApproverAccount($user)
                ? true
                : null;
        });
    }
}
