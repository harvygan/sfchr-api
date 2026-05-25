<?php

namespace App\Http\Controllers\Pages\Setup;

use App\Http\Controllers\Controller;
use App\Models\MemoSeverityLevel;
use App\Services\System\ActivityLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class MemoSeverityLevelController extends Controller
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
                'levels' => MemoSeverityLevel::query()->orderBy('sort_order')->orderBy('name')->get(),
            ],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $level = MemoSeverityLevel::create($this->validated($request));
        $this->logActivity('create', sprintf('Created memo severity level: id=%d, name=%s.', $level->id, $level->name));

        return response()->json(['status' => true, 'message' => 'Severity level saved successfully.']);
    }

    public function update(Request $request): JsonResponse
    {
        $request->validate(['id' => ['required', 'integer', 'exists:memo_severity_levels,id']]);
        $level = MemoSeverityLevel::findOrFail((int) $request->input('id'));
        $level->update($this->validated($request, $level->id));

        $this->logActivity('update', sprintf('Updated memo severity level: id=%d, name=%s.', $level->id, $level->name));

        return response()->json(['status' => true, 'message' => 'Severity level updated successfully.']);
    }

    public function destroy(Request $request): JsonResponse
    {
        $validated = $request->validate(['id' => ['required', 'integer', 'exists:memo_severity_levels,id']]);
        $level = MemoSeverityLevel::findOrFail((int) $validated['id']);

        if ($level->memos()->exists()) {
            $level->update(['is_active' => false]);
            $message = 'Severity level deactivated because it is already used by memos.';
            $action = 'deactivate';
        } else {
            $level->delete();
            $message = 'Severity level deleted successfully.';
            $action = 'delete';
        }

        $this->logActivity($action, sprintf('%s memo severity level: id=%d, name=%s.', ucfirst($action), $level->id, $level->name));

        return response()->json(['status' => true, 'message' => $message]);
    }

    private function validated(Request $request, ?int $ignoreId = null): array
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150', Rule::unique('memo_severity_levels', 'name')->ignore($ignoreId)],
            'code' => ['nullable', 'string', 'max:50'],
            'color' => ['nullable', Rule::in(['info', 'warning', 'danger', 'secondary', 'primary', 'success', 'dark'])],
            'sort_order' => ['nullable', 'integer'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $validated['is_active'] = (bool) ($validated['is_active'] ?? true);
        $validated['sort_order'] = (int) ($validated['sort_order'] ?? 0);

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
