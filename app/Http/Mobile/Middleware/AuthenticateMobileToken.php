<?php

declare(strict_types=1);

namespace App\Http\Mobile\Middleware;

use App\Models\EmployeeModel;
use App\Models\UserManagement\UserModel;
use App\Services\Authorization\AccountContextService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpFoundation\Response;

final class AuthenticateMobileToken
{
    public function __construct(private readonly AccountContextService $accountContext) {}

    public function handle(Request $request, Closure $next, string $scope = 'self'): Response
    {
        if (app()->environment('production') && ! $request->isSecure()) {
            return response()->json(['ok' => false, 'message' => 'Secure mobile transport is required.'], 403);
        }

        if (! Schema::hasTable('mobile_api_tokens')) {
            return response()->json(['ok' => false, 'message' => 'Mobile authentication is not configured.'], 503);
        }
        $header = trim((string) $request->header('Authorization', ''));
        if (! preg_match('/^Bearer\s+([^\s]+)$/i', $header, $matches)) {
            return response()->json(['ok' => false, 'message' => 'Mobile authentication required.'], 401);
        }

        $token = DB::table('mobile_api_tokens')
            ->where('token_hash', hash('sha256', $matches[1]))
            ->whereNull('revoked_at')
            ->where('expires_at', '>', now())
            ->first();
        if (! $token) {
            return response()->json(['ok' => false, 'message' => 'Invalid or expired mobile token.'], 401);
        }

        $user = UserModel::query()->find((int) $token->user_id);
        $employee = EmployeeModel::query()->find((int) $token->employee_id);
        if (! $user || ($employee && (int) $user->employee_id !== (int) $employee->id)) {
            return response()->json(['ok' => false, 'message' => 'Mobile account is not valid.'], 401);
        }

        try {
            $context = $this->accountContext->validate($user);
        } catch (\Throwable) {
            return response()->json(['ok' => false, 'message' => 'Mobile account is not authorized.'], 403);
        }

        if ($scope === 'backoffice' && $context !== AccountContextService::BACK_OFFICE) {
            return response()->json(['ok' => false, 'message' => 'Back-office mobile access required.'], 403);
        }
        if ($scope === 'backoffice' && ! $user->can('transdtr dtrrecord')) {
            return response()->json(['ok' => false, 'message' => 'DTR status access is not authorized.'], 403);
        }
        if ($scope !== 'backoffice' && ! $employee) {
            return response()->json(['ok' => false, 'message' => 'An employee-linked mobile account is required.'], 403);
        }

        if ($employee) {
            foreach (['emid' => (string) $employee->id, 'ecode' => (string) $employee->ecode, 'dtrid' => (string) $employee->dtrid] as $key => $value) {
                if ($request->filled($key) && trim((string) $request->input($key)) !== $value) {
                    return response()->json(['ok' => false, 'message' => 'The requested resource is not owned by this account.'], 403);
                }
            }

            $request->merge([
                'emid' => (string) $employee->id,
                'ecode' => (string) $employee->ecode,
                'dtrid' => (string) $employee->dtrid,
            ]);
        }
        $request->attributes->set('mobile_user', $user);
        $request->attributes->set('mobile_employee', $employee);
        $request->attributes->set('mobile_token_id', (int) $token->id);
        $request->attributes->set('mobile_device_id', trim((string) ($token->device_id ?? '')));

        DB::table('mobile_api_tokens')->where('id', (int) $token->id)->update(['last_used_at' => now()]);

        return $next($request);
    }
}
