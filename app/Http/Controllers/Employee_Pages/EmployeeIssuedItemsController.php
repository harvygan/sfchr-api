<?php

declare(strict_types=1);

namespace App\Http\Controllers\Employee_Pages;

use App\Http\Controllers\Controller;
use App\Models\EmployeeIssuedItem;
use App\Models\EmployeeModel;
use App\Services\System\ActivityLogger;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

class EmployeeIssuedItemsController extends Controller
{
    private const MODULE_KEY = 'employee_issued_items';

    public function __construct(
        private readonly ActivityLogger $activityLogger
    ) {
        $this->middleware(['role:employee']);
    }

    public function index(): View
    {
        $employee = $this->resolveEmployee();

        abort_if(! $employee, 404, 'Employee record not found for the logged-in user.');

        $this->logActivity(
            'view',
            sprintf(
                'Viewed employee issued items page: employee=%s.',
                $this->formatEmployeeReference($employee)
            ),
            $employee->id
        );

        return view('pages.employee_page.employee_issued_items.index', [
            'pageTitle' => 'My Issued Items',
        ]);
    }

    public function list(Request $request): JsonResponse
    {
        $employee = $this->resolveEmployee();

        if (! $employee) {
            return response()->json([
                'message' => 'Employee record not found for the logged-in user.',
            ], 404);
        }

        $validated = $request->validate([
            'status' => ['nullable', 'in:issued,partial,returned,lost,damaged,mixed'],
            'company_item_id' => ['nullable', 'integer'],
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date'],
        ]);

        $query = EmployeeIssuedItem::query()
            ->with([
                'item:id,item_name,category,default_value',
                'issuer:id,fullname,username,uname',
                'returnProcessor:id,fullname,username,uname',
            ])
            ->where('employee_id', $employee->id)
            ->orderByDesc('date_issued')
            ->orderByDesc('id');

        if (!empty($validated['status'])) {
            $query->where('status', $validated['status']);
        }

        if (!empty($validated['company_item_id'])) {
            $query->where('company_item_id', (int) $validated['company_item_id']);
        }

        if (!empty($validated['date_from'])) {
            $query->whereDate('date_issued', '>=', $validated['date_from']);
        }

        if (!empty($validated['date_to'])) {
            $query->whereDate('date_issued', '<=', $validated['date_to']);
        }

        $rows = $query->get()->map(function (EmployeeIssuedItem $row) {
            $status = $this->resolveStatus($row);

            return [
                'id' => (int) $row->id,
                'item_name' => (string) ($row->item?->item_name ?? ''),
                'item_category' => (string) ($row->item?->category ?? ''),
                'item_default_value' => $row->item?->default_value !== null ? (float) $row->item->default_value : null,
                'quantity' => (int) $row->quantity,
                'returned_quantity' => (int) $row->returned_quantity,
                'lost_quantity' => (int) $row->lost_quantity,
                'damaged_quantity' => (int) $row->damaged_quantity,
                'active_quantity' => (int) $row->active_quantity,
                'date_issued' => optional($row->date_issued)->format('Y-m-d'),
                'issued_by_name' => $this->formatUserDisplayName($row->issuer),
                'item_condition' => (string) ($row->item_condition ?? ''),
                'remarks' => (string) ($row->remarks ?? ''),
                'status' => $status,
                'date_returned' => optional($row->date_returned)->format('Y-m-d'),
                'returned_by_name' => $this->formatUserDisplayName($row->returnProcessor),
            ];
        })->filter(function (array $row) use ($validated) {
            if (!empty($validated['status']) && $row['status'] !== $validated['status']) {
                return false;
            }

            return true;
        })->values();

        return response()->json([
            'status' => true,
            'data' => [
                'list' => $rows,
            ],
        ]);
    }

    public function items(): JsonResponse
    {
        $employee = $this->resolveEmployee();

        if (! $employee) {
            return response()->json([
                'message' => 'Employee record not found for the logged-in user.',
            ], 404);
        }

        $rows = EmployeeIssuedItem::query()
            ->with('item:id,item_name,category')
            ->where('employee_id', $employee->id)
            ->get()
            ->pluck('item')
            ->filter()
            ->unique('id')
            ->sortBy('item_name', SORT_NATURAL | SORT_FLAG_CASE)
            ->values()
            ->map(fn ($item) => [
                'id' => (int) $item->id,
                'item_name' => (string) $item->item_name,
                'category' => (string) ($item->category ?? ''),
            ]);

        return response()->json([
            'status' => true,
            'data' => [
                'list' => $rows,
            ],
        ]);
    }

    private function resolveEmployee(): ?EmployeeModel
    {
        $user = Auth::user();

        if (! $user) {
            throw new AccessDeniedHttpException('Unauthenticated.');
        }

        if (isset($user->employee) && $user->employee instanceof EmployeeModel) {
            return $user->employee;
        }

        return EmployeeModel::query()
            ->where('id', $user->employee_id ?? 0)
            ->orWhere('accname', $user->username ?? $user->email ?? '')
            ->first();
    }

    private function formatUserDisplayName(mixed $user): string
    {
        if (! $user) {
            return 'Unknown';
        }

        $name = trim((string) ($user->fullname ?? ''));
        if ($name !== '') {
            return $name;
        }

        $name = trim((string) ($user->username ?? ''));
        if ($name !== '') {
            return $name;
        }

        return trim((string) ($user->uname ?? '')) ?: 'Unknown';
    }

    private function formatEmployeeReference(?EmployeeModel $employee): string
    {
        if (! $employee) {
            return 'id=null, ecode=null, name=Unknown';
        }

        $name = trim(
            trim((string) ($employee->fname ?? '')) . ' ' .
            trim((string) ($employee->mname ?? '')) . ' ' .
            trim((string) ($employee->lname ?? ''))
        );

        return sprintf(
            'id=%d, ecode=%s, name=%s',
            (int) $employee->id,
            $this->formatAuditValue($employee->ecode ?? null),
            $this->formatAuditValue($name !== '' ? $name : null)
        );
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
            // Keep logging non-blocking.
        }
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

    private function resolveStatus(EmployeeIssuedItem $record): string
    {
        $quantity = (int) $record->quantity;
        $returnedQuantity = (int) $record->returned_quantity;
        $lostQuantity = (int) $record->lost_quantity;
        $damagedQuantity = (int) $record->damaged_quantity;
        $activeQuantity = max(0, $quantity - $returnedQuantity - $lostQuantity - $damagedQuantity);

        if ($activeQuantity > 0 && $returnedQuantity === 0 && $lostQuantity === 0 && $damagedQuantity === 0) {
            return 'issued';
        }

        if ($activeQuantity > 0) {
            return 'partial';
        }

        if ($returnedQuantity > 0 && $lostQuantity === 0 && $damagedQuantity === 0) {
            return 'returned';
        }

        if ($lostQuantity > 0 && $returnedQuantity === 0 && $damagedQuantity === 0) {
            return 'lost';
        }

        if ($damagedQuantity > 0 && $returnedQuantity === 0 && $lostQuantity === 0) {
            return 'damaged';
        }

        return 'mixed';
    }
}
