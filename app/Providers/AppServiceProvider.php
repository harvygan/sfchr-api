<?php

namespace App\Providers;

use App\Models\UserManagement\UserModel;
use App\Services\Approval\DepartmentApproverResolver;
use App\Support\Authorization\DepartmentApproverPermissionBundle;
use Illuminate\Support\Facades\Gate;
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
