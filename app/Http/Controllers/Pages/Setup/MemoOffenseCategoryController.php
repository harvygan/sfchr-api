<?php

namespace App\Http\Controllers\Pages\Setup;

use App\Http\Controllers\Controller;
use App\Models\MemoOffenseCategory;
use App\Services\System\ActivityLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class MemoOffenseCategoryController extends Controller
{
    public function __construct(
        private readonly ActivityLogger $activityLogger
    ) {
        $this->middleware('auth');
    }

    public function load(): JsonResponse
    {
        return response()->json([
            'status' => true,
            'data' => [
                'categories' => MemoOffenseCategory::query()->orderBy('name')->get(),
            ],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $this->validated($request);
        $category = MemoOffenseCategory::create($validated);

        $this->logActivity('create', sprintf('Created memo offense category: id=%d, name=%s.', $category->id, $category->name));

        return response()->json(['status' => true, 'message' => 'Offense category saved successfully.']);
    }

    public function update(Request $request): JsonResponse
    {
        $request->validate(['id' => ['required', 'integer', 'exists:memo_offense_categories,id']]);
        $category = MemoOffenseCategory::findOrFail((int) $request->input('id'));
        $category->update($this->validated($request, $category->id));

        $this->logActivity('update', sprintf('Updated memo offense category: id=%d, name=%s.', $category->id, $category->name));

        return response()->json(['status' => true, 'message' => 'Offense category updated successfully.']);
    }

    public function destroy(Request $request): JsonResponse
    {
        $validated = $request->validate(['id' => ['required', 'integer', 'exists:memo_offense_categories,id']]);
        $category = MemoOffenseCategory::findOrFail((int) $validated['id']);

        if ($category->memos()->exists()) {
            $category->update(['is_active' => false]);
            $message = 'Offense category deactivated because it is already used by memos.';
            $action = 'deactivate';
        } else {
            $category->delete();
            $message = 'Offense category deleted successfully.';
            $action = 'delete';
        }

        $this->logActivity($action, sprintf('%s memo offense category: id=%d, name=%s.', ucfirst($action), $category->id, $category->name));

        return response()->json(['status' => true, 'message' => $message]);
    }

    private function validated(Request $request, ?int $ignoreId = null): array
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150', Rule::unique('memo_offense_categories', 'name')->ignore($ignoreId)],
            'code' => ['nullable', 'string', 'max:50'],
            'description' => ['nullable', 'string', 'max:1000'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $validated['is_active'] = (bool) ($validated['is_active'] ?? true);

        return $validated;
    }

    private function logActivity(string $actionKey, string $activity): void
    {
        try {
            $this->activityLogger->write('memo_management', $actionKey, $activity);
        } catch (\Throwable) {
        }
    }
}
