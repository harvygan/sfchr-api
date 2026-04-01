<?php

declare(strict_types=1);

namespace App\Http\Controllers\Pages\Setup;

use App\Http\Controllers\Controller;
use App\Models\UserManagement\UserModel;
use App\Services\System\ActivityLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class UsernameController extends Controller
{
    private const MODULE_KEY = 'username';

    public function __construct(
        private readonly ActivityLogger $activityLogger
    ) {
        $this->middleware('auth');
    }

    public function index()
    {
        abort_unless(auth()->user()?->can('view users'), 403);

        $this->logActivity(
            actionKey: 'view',
            activity: 'Viewed username management page for user account and role assignment administration.'
        );

        return view('pages.setup.username.index');
    }

    public function loadUser(): JsonResponse
    {
        abort_unless(auth()->user()?->can('view users'), 403);

        $users = UserModel::with('roles:name')
            ->select(['id', 'username', 'fullname', 'position'])
            ->orderBy('id')
            ->get()
            ->map(fn ($user) => [
                'id' => $user->id,
                'username' => $user->username,
                'fullname' => $user->fullname,
                'position' => $user->position,
                'role_name' => $user->roles->first()->name ?? '',
            ]);

        $roles = Role::orderBy('name')->get(['name']);

        return response()->json([
            'success' => true,
            'data' => [
                'users' => $users,
                'levels' => $roles,
            ],
        ]);
    }

    public function createUser(Request $request): JsonResponse
    {
        abort_unless(auth()->user()?->can('create users') && auth()->user()?->can('assign roles'), 403);

        $request->validate([
            'role_name' => 'required|string|exists:roles,name',
            'fullname' => 'required|string|max:255',
            'position' => 'nullable|string|max:255',
            'username' => 'required|string|max:255|unique:muser,username',
            'password' => 'required|string|min:4|confirmed',
        ]);

        $user = null;

        DB::transaction(function () use ($request, &$user) {
            $user = UserModel::create([
                'fullname' => $request->fullname,
                'username' => $request->username,
                'uname' => $request->username,
                'position' => $request->position ?? '',
                'spassword' => Hash::make($request->password),
            ]);

            $user->assignRole($request->role_name);

            app(PermissionRegistrar::class)->forgetCachedPermissions();
        });

        $this->logActivity(
            actionKey: 'create',
            activity: sprintf(
                'Created user account: %s.',
                $this->describeUser($user)
            ),
            employeeId: $user?->employee_id
        );

        return response()->json([
            'success' => true,
            'message' => 'User created successfully.',
        ]);
    }

    public function updateUser(Request $request): JsonResponse
    {
        abort_unless(auth()->user()?->can('edit users') && auth()->user()?->can('assign roles'), 403);

        $request->validate([
            'id' => 'required|integer|exists:muser,id',
            'role_name' => 'required|string|exists:roles,name',
            'fullname' => 'required|string|max:255',
            'position' => 'nullable|string|max:255',
            'username' => [
                'required',
                'string',
                'max:255',
                Rule::unique('muser', 'username')->ignore($request->id),
            ],
            'password' => 'nullable|string|min:4|confirmed',
        ]);

        $user = UserModel::with('roles:name')->findOrFail($request->id);
        $old = $user->getOriginal();
        $oldRoleName = $user->roles->first()->name ?? null;
        $passwordUpdated = false;

        DB::transaction(function () use ($request, $user, &$passwordUpdated) {
            $data = [
                'fullname' => $request->fullname,
                'username' => $request->username,
                'uname' => $request->username,
                'position' => $request->position ?? '',
            ];

            if ($request->filled('password')) {
                $data['spassword'] = Hash::make($request->password);
                $passwordUpdated = true;
            }

            $user->update($data);
            $user->syncRoles([$request->role_name]);

            app(PermissionRegistrar::class)->forgetCachedPermissions();
        });

        $user->load('roles:name');

        $this->logActivity(
            actionKey: 'update',
            activity: sprintf(
                'Updated user account: %s; changes: %s.',
                $this->describeUser($user),
                $this->buildUserChangeSummary($old, $user, $oldRoleName, $passwordUpdated)
            ),
            employeeId: $user->employee_id
        );

        return response()->json([
            'success' => true,
            'message' => 'User updated successfully.',
        ]);
    }

    public function deleteUser(Request $request): JsonResponse
    {
        abort_unless(auth()->user()?->can('delete users'), 403);

        $request->validate([
            'id' => 'required|integer|exists:muser,id',
        ]);

        $user = UserModel::with('roles:name')->findOrFail($request->id);
        $userSummary = $this->describeUser($user);
        $employeeId = $user->employee_id;

        $user->delete();

        $this->logActivity(
            actionKey: 'delete',
            activity: sprintf(
                'Deleted user account: %s.',
                $userSummary
            ),
            employeeId: $employeeId
        );

        return response()->json([
            'success' => true,
            'message' => 'User deleted successfully.',
        ]);
    }

    private function logActivity(string $actionKey, string $activity, ?int $employeeId = null): void
    {
        try {
            $this->activityLogger->write(
                moduleKey: self::MODULE_KEY,
                actionKey: $actionKey,
                activity: $activity,
                employeeId: $employeeId
            );
        } catch (\Throwable) {
            // Keep logging non-blocking so username management actions still work.
        }
    }

    private function describeUser(UserModel $user): string
    {
        $roleName = $user->roles->first()->name ?? null;

        return sprintf(
            'id=%d, username=%s, fullname=%s, position=%s, role=%s, employee_id=%s',
            (int) $user->id,
            $this->formatAuditValue($user->username),
            $this->formatAuditValue($user->fullname),
            $this->formatAuditValue($user->position),
            $this->formatAuditValue($roleName),
            $this->formatAuditValue($user->employee_id)
        );
    }

    private function buildUserChangeSummary(
        array $old,
        UserModel $user,
        ?string $oldRoleName,
        bool $passwordUpdated
    ): string {
        $fields = ['fullname', 'username', 'position'];
        $changes = [];

        foreach ($fields as $field) {
            $oldValue = $old[$field] ?? null;
            $newValue = $user->{$field};

            if ((string) $oldValue !== (string) $newValue) {
                $changes[] = sprintf(
                    '%s: %s -> %s',
                    $field,
                    $this->formatAuditValue($oldValue),
                    $this->formatAuditValue($newValue)
                );
            }
        }

        $newRoleName = $user->roles->first()->name ?? null;

        if ((string) $oldRoleName !== (string) $newRoleName) {
            $changes[] = sprintf(
                'role: %s -> %s',
                $this->formatAuditValue($oldRoleName),
                $this->formatAuditValue($newRoleName)
            );
        }

        if ($passwordUpdated) {
            $changes[] = 'password: updated';
        }

        return empty($changes)
            ? 'no field values changed'
            : implode('; ', $changes);
    }

    private function formatAuditValue(mixed $value): string
    {
        if ($value === null || $value === '') {
            return 'null';
        }

        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }

        return (string) $value;
    }
}
