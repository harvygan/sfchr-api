<?php

declare(strict_types=1);

namespace App\Http\Controllers\Pages\Setup;

use App\Http\Controllers\Controller;
use App\Models\CompanyItem;
use App\Services\System\ActivityLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class CompanyIssuedItemController extends Controller
{
    private const MODULE_KEY = 'company_issued_items';

    public function __construct(
        private readonly ActivityLogger $activityLogger
    ) {
        $this->middleware('auth');
    }

    public function index()
    {
        $this->logActivity(
            actionKey: 'view',
            activity: 'Viewed company issued items setup page for item master list management.'
        );

        return view('pages.setup.company_issued_items.index');
    }

    public function load(): JsonResponse
    {
        $items = CompanyItem::query()
            ->orderByDesc('is_active')
            ->orderBy('item_name')
            ->get();

        return response()->json([
            'status' => true,
            'data' => [
                'items' => $items,
            ],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        try {
            $validated = $request->validate([
                'item_name' => ['required', 'string', 'max:150', 'unique:company_items,item_name'],
                'category' => ['nullable', 'string', 'max:100'],
                'description' => ['nullable', 'string', 'max:1000'],
                'default_value' => ['nullable', 'numeric', 'min:0'],
                'is_active' => ['required', 'boolean'],
            ]);

            $item = CompanyItem::create($validated);

            $this->logActivity(
                actionKey: 'create',
                activity: sprintf(
                    'Created company issued item: %s.',
                    $this->describeItem($item)
                )
            );

            return response()->json([
                'status' => true,
                'message' => 'Company issued item created successfully.',
                'data' => $item,
            ], 201);
        } catch (ValidationException $e) {
            return response()->json([
                'status' => false,
                'message' => 'Validation failed.',
                'errors' => $e->errors(),
            ], 422);
        } catch (\Throwable $e) {
            return response()->json([
                'status' => false,
                'message' => 'Failed to create company issued item.',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    public function update(Request $request): JsonResponse
    {
        try {
            $validated = $request->validate([
                'id' => ['required', 'integer', 'exists:company_items,id'],
                'item_name' => [
                    'required',
                    'string',
                    'max:150',
                    Rule::unique('company_items', 'item_name')->ignore($request->id),
                ],
                'category' => ['nullable', 'string', 'max:100'],
                'description' => ['nullable', 'string', 'max:1000'],
                'default_value' => ['nullable', 'numeric', 'min:0'],
                'is_active' => ['required', 'boolean'],
            ]);

            $item = CompanyItem::findOrFail((int) $validated['id']);
            $old = $item->getOriginal();
            $item->update($validated);

            $this->logActivity(
                actionKey: 'update',
                activity: sprintf(
                    'Updated company issued item: %s; changes: %s.',
                    $this->describeItem($item),
                    $this->buildChangeSummary($old, $item)
                )
            );

            return response()->json([
                'status' => true,
                'message' => 'Company issued item updated successfully.',
                'data' => $item,
            ]);
        } catch (ValidationException $e) {
            return response()->json([
                'status' => false,
                'message' => 'Validation failed.',
                'errors' => $e->errors(),
            ], 422);
        } catch (\Throwable $e) {
            return response()->json([
                'status' => false,
                'message' => 'Failed to update company issued item.',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    public function destroy(Request $request): JsonResponse
    {
        try {
            $validated = $request->validate([
                'id' => ['required', 'integer', 'exists:company_items,id'],
            ]);

            $item = CompanyItem::findOrFail((int) $validated['id']);
            $summary = $this->describeItem($item);
            $item->delete();

            $this->logActivity(
                actionKey: 'delete',
                activity: sprintf('Deleted company issued item: %s.', $summary)
            );

            return response()->json([
                'status' => true,
                'message' => 'Company issued item deleted successfully.',
            ]);
        } catch (ValidationException $e) {
            return response()->json([
                'status' => false,
                'message' => 'Validation failed.',
                'errors' => $e->errors(),
            ], 422);
        } catch (\Throwable $e) {
            return response()->json([
                'status' => false,
                'message' => 'Failed to delete company issued item.',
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
            // Keep logging non-blocking so setup actions still work.
        }
    }

    private function describeItem(CompanyItem $item): string
    {
        return sprintf(
            'id=%d, item_name=%s, category=%s, default_value=%s, status=%s',
            (int) $item->id,
            $this->formatAuditValue($item->item_name),
            $this->formatAuditValue($item->category),
            $this->formatDecimalValue($item->default_value),
            $item->is_active ? 'Active' : 'Inactive'
        );
    }

    private function buildChangeSummary(array $old, CompanyItem $item): string
    {
        $fields = ['item_name', 'category', 'description'];
        $changes = [];

        foreach ($fields as $field) {
            $oldValue = $old[$field] ?? null;
            $newValue = $item->{$field};

            if ((string) $oldValue !== (string) $newValue) {
                $changes[] = sprintf(
                    '%s: %s -> %s',
                    $field,
                    $this->formatAuditValue($oldValue),
                    $this->formatAuditValue($newValue)
                );
            }
        }

        $oldDefaultValue = $old['default_value'] ?? null;
        if ((float) $oldDefaultValue !== (float) ($item->default_value ?? 0)) {
            $changes[] = sprintf(
                'default_value: %s -> %s',
                $this->formatDecimalValue($oldDefaultValue),
                $this->formatDecimalValue($item->default_value)
            );
        }

        $oldStatus = (bool) ($old['is_active'] ?? false);
        if ($oldStatus !== (bool) $item->is_active) {
            $changes[] = sprintf(
                'status: %s -> %s',
                $oldStatus ? 'Active' : 'Inactive',
                $item->is_active ? 'Active' : 'Inactive'
            );
        }

        return empty($changes) ? 'no field values changed' : implode('; ', $changes);
    }

    private function formatAuditValue(mixed $value): string
    {
        if ($value === null || $value === '') {
            return 'null';
        }

        return (string) $value;
    }

    private function formatDecimalValue(mixed $value): string
    {
        if ($value === null || $value === '') {
            return 'null';
        }

        return number_format((float) $value, 2, '.', '');
    }
}
