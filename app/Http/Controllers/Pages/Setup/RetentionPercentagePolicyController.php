<?php

declare(strict_types=1);

namespace App\Http\Controllers\Pages\Setup;

use App\Http\Controllers\Controller;
use App\Models\ComBranch;
use App\Models\DepartmentModel;
use App\Models\RetentionPercentagePolicy;
use App\Services\RetentionPercentagePolicyService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class RetentionPercentagePolicyController extends Controller
{
    public function __construct(private readonly RetentionPercentagePolicyService $policies)
    {
        $this->middleware(['auth', 'backoffice.context']);
    }

    public function index()
    {
        return view('pages.setup.retention_percentage_policies.index', [
            'fallback' => $this->policies->fallback(),
            'branches' => ComBranch::query()->orderBy('name')->get(['id', 'name']),
            'departments' => DepartmentModel::query()->orderBy('name')->get(['id', 'combranch', 'name']),
            'overrides' => RetentionPercentagePolicy::query()
                ->where('scope_type', RetentionPercentagePolicy::SCOPE_BRANCH_DEPARTMENT)
                ->orderBy('branch_id')->orderBy('department_id')->get(),
        ]);
    }

    public function saveFallback(Request $request): JsonResponse
    {
        $data = $request->validate([
            'minimum_percentage' => ['required', 'numeric', 'gt:0', 'max:100'],
            'enabled' => ['nullable', 'boolean'],
        ]);

        $policy = $this->policies->saveFallback((float) $data['minimum_percentage'], (bool) ($data['enabled'] ?? true));

        return response()->json(['message' => 'Default / Fallback Minimum Percentage saved.', 'data' => $policy]);
    }

    public function saveOverride(Request $request): JsonResponse
    {
        $data = $request->validate([
            'branch_id' => ['required', 'integer', 'exists:combranch,id'],
            'department_id' => ['required', 'integer', 'exists:comoffice,id'],
            'minimum_percentage' => ['required', 'numeric', 'gt:0', 'max:100'],
            'enabled' => ['nullable', 'boolean'],
        ]);

        $policy = $this->policies->saveOverride(
            (int) $data['branch_id'],
            (int) $data['department_id'],
            (float) $data['minimum_percentage'],
            (bool) ($data['enabled'] ?? true)
        );

        return response()->json(['message' => 'Branch + Department Override saved.', 'data' => $policy]);
    }

    public function destroyOverride(int $id): JsonResponse
    {
        RetentionPercentagePolicy::query()
            ->whereKey($id)
            ->where('scope_type', RetentionPercentagePolicy::SCOPE_BRANCH_DEPARTMENT)
            ->delete();

        return response()->json(['message' => 'Branch + Department Override removed.']);
    }
}
