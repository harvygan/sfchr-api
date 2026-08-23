<?php

namespace App\Services\Authorization;

use App\Exceptions\AuthorizationContextNotReadyException;
use App\Models\Permission;
use App\Models\Role;
use App\Models\UserManagement\UserModel;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

class AuthorizationContextReadinessService
{
    /** @return array{ready: bool, failures: array<int, string>} */
    public function inspect(bool $refresh = false): array
    {
        try {
            $key = $this->cacheKey();
        } catch (Throwable $exception) {
            report($exception);

            return [
                'ready' => false,
                'failures' => ['authorization context schema could not be inspected'],
            ];
        }

        try {
            if ($refresh) {
                Cache::forget($key);
            } elseif (Cache::get($key) === true) {
                return ['ready' => true, 'failures' => []];
            }
        } catch (Throwable $exception) {
            report($exception);
        }

        try {
            $failures = $this->infrastructureFailures();
        } catch (Throwable $exception) {
            report($exception);
            $failures = ['authorization context schema could not be inspected'];
        }

        if ($failures === []) {
            try {
                Cache::put($key, true, now()->addSeconds(
                    (int) config('authorization.runtime_readiness_cache_seconds', 300)
                ));
            } catch (Throwable $exception) {
                report($exception);
            }
        }

        return ['ready' => $failures === [], 'failures' => $failures];
    }

    public function ensureReady(): void
    {
        $status = $this->inspect();

        if (! $status['ready']) {
            throw new AuthorizationContextNotReadyException(implode('; ', $status['failures']));
        }
    }

    public function forgetCached(): void
    {
        try {
            Cache::forget($this->cacheKey());
        } catch (Throwable $exception) {
            report($exception);
        }
    }

    /** @return array<int, string> */
    private function infrastructureFailures(): array
    {
        $failures = [];

        foreach ([
            ['muser', 'account_context'],
            ['roles', 'is_employee_role'],
            ['permissions', 'permission_context'],
        ] as [$table, $column]) {
            if (! Schema::hasTable($table) || ! Schema::hasColumn($table, $column)) {
                $failures[] = "$table.$column is unavailable";
            }
        }

        if (config('auth.providers.users.model') !== UserModel::class) {
            $failures[] = 'authorization user model is not configured';
        }

        if (config('permission.models.role') !== Role::class) {
            $failures[] = 'authorization role model is not configured';
        }

        if (config('permission.models.permission') !== Permission::class) {
            $failures[] = 'authorization permission model is not configured';
        }

        return $failures;
    }

    private function cacheKey(): string
    {
        return implode(':', [
            'authorization-context-infrastructure-v2',
            DB::getDefaultConnection(),
            DB::getDriverName(),
            (string) DB::connection()->getDatabaseName(),
        ]);
    }
}
