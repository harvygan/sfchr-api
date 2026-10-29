<?php

declare(strict_types=1);

namespace App\Http\Controllers\Pages\Setup;

use App\Http\Controllers\Controller;
use App\Models\ComBranch;
use App\Models\UserManagement\UserModel;
use App\Services\System\ActivityLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class BranchController extends Controller
{
    private const MODULE_KEY = 'branch';

    public function __construct(
        private readonly ActivityLogger $activityLogger
    ) {
        $this->middleware('auth');
    }

    public function index()
    {
        abort_unless(auth()->user()?->can('view branch'), 403);

        $this->logActivity(
            actionKey: 'view',
            activity: 'Viewed branch setup page for branch management.'
        );

        return view('pages.setup.branch.index');
    }

    public function loadBranch(): JsonResponse
    {
        abort_unless(auth()->user()?->can('view branch'), 403);

        $branches = ComBranch::with('head')->get();
        $users = UserModel::all();

        $branches->transform(function ($branch) {
            if ($branch->head) {
                $branch->head->fullname = $branch->head->fullname ?? $branch->head->username ?? $branch->head->uname ?? 'No Name';
            }

            return $branch;
        });

        $users->transform(function ($user) {
            $user->fullname = $user->fullname ?? $user->username ?? $user->uname ?? 'No Name';

            return $user;
        });

        return response()->json([
            'status' => true,
            'code' => 200,
            'data' => [
                'branches' => $branches,
                'users' => $users,
            ],
        ]);
    }

    public function createBranch(Request $request): JsonResponse
    {
        abort_unless(auth()->user()?->can('create branch'), 403);

        try {
            $validated = $request->validate([
                'code' => 'required|string',
                'name' => 'nullable|string',
                'address' => 'required|string',
                'telno' => 'required|string',
                'headid' => 'nullable|string',
                'emplat' => 'nullable|numeric|between:-90,90',
                'emplng' => 'nullable|numeric|between:-180,180',
                'account_filter_enabled' => 'nullable|boolean',
            ]);

            if (ComBranch::where('code', $validated['code'])->exists()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Branch code already exists.',
                    'errors' => ['code' => ['This branch code is already taken.']],
                ], 200);
            }

            $branch = ComBranch::create($validated);
            $branch->update(['account_filter_enabled' => $request->boolean('account_filter_enabled')]);
            $branch->load('head');

            $this->logActivity(
                actionKey: 'create',
                activity: sprintf(
                    'Created branch: %s.',
                    $this->describeBranch($branch)
                )
            );

            return response()->json([
                'success' => true,
                'message' => 'Branch created successfully!',
                'data' => $branch,
            ], 201);
        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $e->errors(),
            ], 422);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Something went wrong!',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    public function updateBranch(Request $request): JsonResponse
    {
        abort_unless(auth()->user()?->can('update branch'), 403);

        try {
            $validated = $request->validate([
                'id' => 'required|integer|exists:combranch,id',
                'code' => 'required|string',
                'name' => 'nullable|string',
                'address' => 'required|string',
                'telno' => 'required|string',
                'headid' => 'nullable|integer|exists:muser,id',
                'emplat' => 'nullable|numeric|between:-90,90',
                'emplng' => 'nullable|numeric|between:-180,180',
                'account_filter_enabled' => 'nullable|boolean',
            ]);

            if (
                ComBranch::where('code', $validated['code'])
                    ->where('id', '!=', $validated['id'])
                    ->exists()
            ) {
                return response()->json([
                    'success' => false,
                    'message' => 'Branch code already exists.',
                ], 409);
            }

            $branch = ComBranch::with('head')->findOrFail($validated['id']);
            $old = $branch->getOriginal();

            $branch->update(array_merge($validated, [
                'account_filter_enabled' => $request->boolean('account_filter_enabled'),
            ]));
            $branch->load('head');

            $this->logActivity(
                actionKey: 'update',
                activity: sprintf(
                    'Updated branch: %s; changes: %s.',
                    $this->describeBranch($branch),
                    $this->buildBranchChangeSummary($old, $branch)
                )
            );

            return response()->json([
                'success' => true,
                'message' => 'Branch updated successfully!',
                'data' => $branch,
            ], 200);
        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $e->errors(),
            ], 422);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Something went wrong!',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    public function deleteBranch(Request $request): JsonResponse
    {
        abort_unless(auth()->user()?->can('delete branch'), 403);

        try {
            $validated = $request->validate([
                'id' => 'required|integer|exists:combranch,id',
            ]);

            $branch = ComBranch::with('head')->findOrFail($validated['id']);
            $branchSummary = $this->describeBranch($branch);

            $branch->delete();

            $this->logActivity(
                actionKey: 'delete',
                activity: sprintf(
                    'Deleted branch: %s.',
                    $branchSummary
                )
            );

            return response()->json([
                'success' => true,
                'message' => 'Branch deleted successfully.',
            ], 200);
        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $e->errors(),
            ], 422);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to delete branch.',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    private function logActivity(string $actionKey, string $activity): void
    {
        try {
            $this->activityLogger->write(
                moduleKey: self::MODULE_KEY,
                actionKey: $actionKey,
                activity: $activity,
                employeeId: null
            );
        } catch (\Throwable) {
            // Keep logging non-blocking so branch management actions still work.
        }
    }

    private function describeBranch(ComBranch $branch): string
    {
        $branch->loadMissing('head');

        return sprintf(
            'id=%d, code=%s, name=%s, address=%s, telno=%s, head=%s',
            (int) $branch->id,
            $this->formatAuditValue($branch->code),
            $this->formatAuditValue($branch->name),
            $this->formatAuditValue($branch->address),
            $this->formatAuditValue($branch->telno),
            $this->formatHeadReference(
                $this->normalizeNullableInt($branch->headid),
                $branch->head
            )
        );
    }

    private function buildBranchChangeSummary(array $old, ComBranch $branch): string
    {
        $branch->loadMissing('head');

        $fields = ['code', 'name', 'address', 'telno', 'account_filter_enabled'];
        $changes = [];

        foreach ($fields as $field) {
            $oldValue = $old[$field] ?? null;
            $newValue = $branch->{$field};

            if ((string) $oldValue !== (string) $newValue) {
                $changes[] = sprintf(
                    '%s: %s -> %s',
                    $field,
                    $this->formatAuditValue($oldValue),
                    $this->formatAuditValue($newValue)
                );
            }
        }

        $oldHeadId = $this->normalizeNullableInt($old['headid'] ?? null);
        $newHeadId = $this->normalizeNullableInt($branch->headid);

        if ($oldHeadId !== $newHeadId) {
            $headIds = array_values(array_unique(array_filter([$oldHeadId, $newHeadId])));
            $heads = $headIds === []
                ? collect()
                : UserModel::query()->whereIn('id', $headIds)->get()->keyBy('id');

            $changes[] = sprintf(
                'head: %s -> %s',
                $this->formatHeadReference($oldHeadId, $heads->get($oldHeadId)),
                $this->formatHeadReference($newHeadId, $heads->get($newHeadId) ?? $branch->head)
            );
        }

        return empty($changes)
            ? 'no field values changed'
            : implode('; ', $changes);
    }

    private function formatHeadReference(?int $headId, ?UserModel $head = null): string
    {
        if ($headId === null) {
            return 'null';
        }

        $head ??= UserModel::query()->find($headId);

        return sprintf(
            'id=%d, name=%s',
            $headId,
            $this->formatAuditValue($this->resolveUserDisplayName($head))
        );
    }

    private function resolveUserDisplayName(?UserModel $user): string
    {
        if ($user === null) {
            return 'Unknown';
        }

        $displayName = trim((string) ($user->fullname ?? ''));

        if ($displayName !== '') {
            return $displayName;
        }

        $displayName = trim((string) ($user->username ?? ''));

        if ($displayName !== '') {
            return $displayName;
        }

        $displayName = trim((string) ($user->uname ?? ''));

        return $displayName !== '' ? $displayName : 'Unknown';
    }

    private function normalizeNullableInt(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (! is_numeric($value)) {
            return null;
        }

        return (int) $value;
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
