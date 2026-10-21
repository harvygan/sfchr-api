<?php

declare(strict_types=1);

namespace App\Http\Controllers\Pages\Setup;

use App\Http\Controllers\Controller;
use App\Models\AccountGroup;
use App\Models\EmployeeModel;
use App\Services\System\ActivityLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AccountController extends Controller
{
    private const MODULE_KEY = 'account';

    public function __construct(private readonly ActivityLogger $activityLogger)
    {
        $this->middleware('auth');
    }

    public function index()
    {
        abort_unless(auth()->user()?->can('view account'), 403);

        $this->logActivity('view', 'Viewed account setup page for account classification management.');

        return view('pages.setup.account.index');
    }

    public function load(): JsonResponse
    {
        abort_unless(auth()->user()?->can('view account'), 403);

        return response()->json([
            'status' => true,
            'code' => 200,
            'data' => [
                'accounts' => AccountGroup::query()
                    ->withCount(['employees as employee_assignment_count'])
                    ->orderByDesc('is_active')
                    ->orderBy('code')
                    ->get(),
            ],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        abort_unless(auth()->user()?->can('create account'), 403);

        try {
            $validated = $request->validate([
                'code' => ['required', 'string', 'max:20', 'regex:/^[A-Za-z0-9][A-Za-z0-9 _-]*$/', Rule::unique('account_groups', 'code')],
                'name' => ['nullable', 'string', 'max:100'],
            ]);

            $code = strtoupper(trim($validated['code']));

            if (AccountGroup::query()->whereRaw('UPPER(code) = ?', [$code])->exists()) {
                return response()->json(['success' => false, 'message' => 'Account code already exists.'], 409);
            }

            $account = AccountGroup::create([
                'code' => $code,
                'name' => trim((string) ($validated['name'] ?? '')) ?: $code,
                'is_active' => true,
            ]);

            $this->logActivity('create', sprintf('Created account classification: %s.', $this->describe($account)));

            return response()->json([
                'success' => true,
                'message' => 'Account created successfully!',
                'data' => $account,
            ], 201);
        } catch (ValidationException $e) {
            return response()->json(['success' => false, 'message' => 'Validation failed', 'errors' => $e->errors()], 422);
        } catch (\Throwable $e) {
            return response()->json(['success' => false, 'message' => 'Something went wrong!', 'error' => $e->getMessage()], 500);
        }
    }

    public function update(Request $request): JsonResponse
    {
        abort_unless(auth()->user()?->can('update account'), 403);

        try {
            $validated = $request->validate([
                'id' => ['required', 'integer', 'exists:account_groups,id'],
                'code' => ['required', 'string', 'max:20', 'regex:/^[A-Za-z0-9][A-Za-z0-9 _-]*$/'],
                'name' => ['nullable', 'string', 'max:100'],
            ]);

            $account = AccountGroup::query()->findOrFail((int) $validated['id']);
            $oldCode = $account->code;
            $newCode = strtoupper(trim($validated['code']));

            if (AccountGroup::query()
                ->where('id', '!=', (int) $account->id)
                ->whereRaw('UPPER(code) = ?', [$newCode])
                ->exists()) {
                return response()->json(['success' => false, 'message' => 'Account code already exists.'], 409);
            }

            if ($oldCode !== $newCode && EmployeeModel::query()
                ->whereRaw('UPPER(account_group) = ?', [strtoupper($oldCode)])
                ->exists()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Account code cannot be changed while it is assigned to one or more employees.',
                    'errors' => [
                        'code' => ['This Account code is already assigned to one or more employees. Reassign those employees or create a new Account before changing the code.'],
                    ],
                ], 422);
            }

            $account->update([
                'code' => $newCode,
                'name' => trim((string) ($validated['name'] ?? '')) ?: $newCode,
            ]);

            $account->refresh();
            $this->logActivity('update', sprintf('Updated account classification: %s.', $this->describe($account)));

            return response()->json(['success' => true, 'message' => 'Account updated successfully!', 'data' => $account]);
        } catch (ValidationException $e) {
            return response()->json(['success' => false, 'message' => 'Validation failed', 'errors' => $e->errors()], 422);
        } catch (\Throwable $e) {
            return response()->json(['success' => false, 'message' => 'Something went wrong!', 'error' => $e->getMessage()], 500);
        }
    }

    public function toggleStatus(Request $request): JsonResponse
    {
        abort_unless(auth()->user()?->can('manage account status'), 403);

        try {
            $validated = $request->validate([
                'id' => ['required', 'integer', 'exists:account_groups,id'],
                'is_active' => ['required', 'boolean'],
            ]);

            $account = AccountGroup::query()->findOrFail((int) $validated['id']);
            $account->update(['is_active' => (bool) $validated['is_active']]);

            $this->logActivity(
                'update',
                sprintf('%s account classification: %s.', $account->is_active ? 'Activated' : 'Deactivated', $this->describe($account))
            );

            return response()->json([
                'success' => true,
                'message' => $account->is_active ? 'Account activated successfully!' : 'Account deactivated successfully!',
                'data' => $account,
            ]);
        } catch (ValidationException $e) {
            return response()->json(['success' => false, 'message' => 'Validation failed', 'errors' => $e->errors()], 422);
        } catch (\Throwable $e) {
            return response()->json(['success' => false, 'message' => 'Status update failed.', 'error' => $e->getMessage()], 500);
        }
    }

    private function describe(AccountGroup $account): string
    {
        return sprintf('id=%d, code=%s, name=%s, status=%s', $account->id, $account->code, $account->name, $account->is_active ? 'Active' : 'Inactive');
    }

    private function logActivity(string $actionKey, string $activity): void
    {
        try {
            $this->activityLogger->write(self::MODULE_KEY, $actionKey, $activity, null);
        } catch (\Throwable) {
            // Activity logging must not block account maintenance.
        }
    }
}
