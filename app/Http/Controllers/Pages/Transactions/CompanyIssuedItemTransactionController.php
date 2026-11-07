<?php

declare(strict_types=1);

namespace App\Http\Controllers\Pages\Transactions;

use App\Http\Controllers\Controller;
use App\Models\CompanyItem;
use App\Models\EmployeeIssuedItem;
use App\Models\EmployeeModel;
use App\Models\UserManagement\UserModel;
use App\Services\System\ActivityLogger;
use App\Support\OrganizationFilterOptions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class CompanyIssuedItemTransactionController extends Controller
{
    private const MODULE_KEY = 'company_issued_item_transactions';

    public function __construct(
        private readonly ActivityLogger $activityLogger
    ) {
        $this->middleware('auth');
    }

    public function index()
    {
        $this->logActivity(
            actionKey: 'view',
            activity: 'Viewed company issued items transactions page.'
        );

        return view('pages.transaction.company_issued_items');
    }

    public function monitoring()
    {
        $this->logActivity(
            actionKey: 'view',
            activity: 'Viewed company issued items monitoring page.'
        );

        return view('pages.transaction.company_issued_items_monitoring', OrganizationFilterOptions::viewData());
    }

    public function load(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'status' => ['nullable', Rule::in(['issued', 'partial', 'returned', 'lost', 'damaged', 'mixed'])],
            'employee_id' => ['nullable', 'integer'],
            'company_item_id' => ['nullable', 'integer'],
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date'],
        ]);

        $rows = $this->buildIssuedItemsQuery($validated)->get()->map(function (EmployeeIssuedItem $row) {
            $status = $this->resolveStatus($row);

            return [
                'id' => (int) $row->id,
                'employee_id' => (int) $row->employee_id,
                'employee_name' => $this->employeeDisplayName($row->employee),
                'employee_code' => (string) ($row->employee?->ecode ?? ''),
                'company_item_id' => (int) $row->company_item_id,
                'item_name' => (string) ($row->item?->item_name ?? ''),
                'item_category' => (string) ($row->item?->category ?? ''),
                'item_default_value' => $row->item?->default_value !== null ? (float) $row->item->default_value : null,
                'quantity' => (int) $row->quantity,
                'returned_quantity' => (int) $row->returned_quantity,
                'lost_quantity' => (int) $row->lost_quantity,
                'damaged_quantity' => (int) $row->damaged_quantity,
                'active_quantity' => (int) $row->active_quantity,
                'date_issued' => optional($row->date_issued)->format('Y-m-d'),
                'issued_by' => (int) $row->issued_by,
                'issued_by_name' => $this->userDisplayName($row->issuer),
                'item_condition' => (string) ($row->item_condition ?? ''),
                'remarks' => (string) ($row->remarks ?? ''),
                'status' => $status,
                'date_returned' => optional($row->date_returned)->format('Y-m-d'),
                'returned_by' => $row->returned_by ? (int) $row->returned_by : null,
                'returned_by_name' => $this->userDisplayName($row->returnProcessor),
            ];
        })->filter(function (array $row) use ($validated) {
            if (!empty($validated['status']) && $row['status'] !== $validated['status']) {
                return false;
            }

            return true;
        })->values();

        $summary = [
            'active_issued' => $rows->sum('active_quantity'),
            'returned' => $rows->sum('returned_quantity'),
            'lost' => $rows->sum('lost_quantity'),
            'damaged' => $rows->sum('damaged_quantity'),
            'total_records' => $rows->count(),
        ];

        return response()->json([
            'status' => true,
            'data' => [
                'list' => $rows,
                'summary' => $summary,
            ],
        ]);
    }

    public function monitoringLoad(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'employee_id' => ['nullable', 'integer'],
            'company_item_id' => ['nullable', 'integer'],
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date'],
            ...OrganizationFilterOptions::rules(),
        ]);

        $historyRows = OrganizationFilterOptions::applyToEmployeeRelation(
            $this->buildIssuedItemsQuery($validated),
            $validated,
        )
            ->get()
            ->map(function (EmployeeIssuedItem $row) {
                $status = $this->resolveStatus($row);

                return [
                    'id' => (int) $row->id,
                    'employee_id' => (int) $row->employee_id,
                    'employee_name' => $this->employeeDisplayName($row->employee),
                    'employee_code' => (string) ($row->employee?->ecode ?? ''),
                    'company_item_id' => (int) $row->company_item_id,
                    'item_name' => (string) ($row->item?->item_name ?? ''),
                    'item_category' => (string) ($row->item?->category ?? ''),
                    'quantity' => (int) $row->quantity,
                    'returned_quantity' => (int) $row->returned_quantity,
                    'lost_quantity' => (int) $row->lost_quantity,
                    'damaged_quantity' => (int) $row->damaged_quantity,
                    'active_quantity' => (int) $row->active_quantity,
                    'date_issued' => optional($row->date_issued)->format('Y-m-d'),
                    'issued_by_name' => $this->userDisplayName($row->issuer),
                    'item_condition' => (string) ($row->item_condition ?? ''),
                    'remarks' => (string) ($row->remarks ?? ''),
                    'status' => $status,
                    'date_returned' => optional($row->date_returned)->format('Y-m-d'),
                    'returned_by_name' => $this->userDisplayName($row->returnProcessor),
                ];
            })
            ->values();

        $activeHoldings = $historyRows
            ->where('active_quantity', '>', 0)
            ->values();

        $employeeSummary = $historyRows
            ->groupBy('employee_id')
            ->map(function ($rows, $employeeId) {
                $first = $rows->first();
                $activeCount = $rows->sum('active_quantity');
                $returnedCount = $rows->sum('returned_quantity');
                $lostCount = $rows->sum('lost_quantity');
                $damagedCount = $rows->sum('damaged_quantity');

                return [
                    'employee_id' => (int) $employeeId,
                    'employee_name' => (string) ($first['employee_name'] ?? 'Unknown'),
                    'employee_code' => (string) ($first['employee_code'] ?? ''),
                    'active_items' => (int) $activeCount,
                    'returned_items' => (int) $returnedCount,
                    'lost_items' => (int) $lostCount,
                    'damaged_items' => (int) $damagedCount,
                    'total_transactions' => (int) $rows->count(),
                    'latest_issue_date' => (string) ($rows->pluck('date_issued')->filter()->sortDesc()->first() ?? ''),
                ];
            })
            ->sortBy('employee_name', SORT_NATURAL | SORT_FLAG_CASE)
            ->values();

        $summary = [
            'active_issued' => $activeHoldings->sum('active_quantity'),
            'active_holders' => $activeHoldings->pluck('employee_id')->unique()->count(),
            'returned_items' => $historyRows->sum('returned_quantity'),
            'lost_items' => $historyRows->sum('lost_quantity'),
            'damaged_items' => $historyRows->sum('damaged_quantity'),
            'history_records' => $historyRows->count(),
        ];

        return response()->json([
            'status' => true,
            'data' => [
                'summary' => $summary,
                'active_list' => $activeHoldings,
                'employee_summary' => $employeeSummary,
                'history' => $historyRows,
            ],
        ]);
    }

    public function employees(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'q' => ['nullable', 'string'],
        ]);

        $q = trim((string) ($validated['q'] ?? ''));

        $rows = EmployeeModel::query()
            ->select('id', 'ecode', 'lname', 'fname', 'mname')
            ->when($q !== '', function ($query) use ($q) {
                $query->where(function ($sub) use ($q) {
                    $sub->where('ecode', 'like', "%{$q}%")
                        ->orWhere('lname', 'like', "%{$q}%")
                        ->orWhere('fname', 'like', "%{$q}%")
                        ->orWhere('mname', 'like', "%{$q}%");
                });
            })
            ->orderBy('lname')
            ->orderBy('fname')
            ->limit(200)
            ->get()
            ->map(fn (EmployeeModel $employee) => [
                'id' => (int) $employee->id,
                'ecode' => (string) ($employee->ecode ?? ''),
                'name' => $this->employeeDisplayName($employee),
            ]);

        return response()->json([
            'status' => true,
            'data' => [
                'list' => $rows,
            ],
        ]);
    }

    public function items(): JsonResponse
    {
        $rows = CompanyItem::query()
            ->where('is_active', true)
            ->orderBy('item_name')
            ->get(['id', 'item_name', 'category', 'default_value'])
            ->map(fn (CompanyItem $item) => [
                'id' => (int) $item->id,
                'item_name' => (string) $item->item_name,
                'category' => (string) ($item->category ?? ''),
                'default_value' => $item->default_value !== null ? (float) $item->default_value : null,
            ]);

        return response()->json([
            'status' => true,
            'data' => [
                'list' => $rows,
            ],
        ]);
    }

    public function get(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'id' => ['required', 'integer', 'exists:employee_issued_items,id'],
        ]);

        $record = EmployeeIssuedItem::query()
            ->with([
                'employee:id,ecode,lname,fname,mname',
                'item:id,item_name,category,default_value',
                'issuer:id,fullname,username,uname',
                'returnProcessor:id,fullname,username,uname',
            ])
            ->findOrFail((int) $validated['id']);

        return response()->json([
            'status' => true,
            'data' => [
                'record' => [
                    'id' => (int) $record->id,
                    'employee_id' => (int) $record->employee_id,
                    'employee_name' => $this->employeeDisplayName($record->employee),
                    'company_item_id' => (int) $record->company_item_id,
                    'item_name' => (string) ($record->item?->item_name ?? ''),
                    'quantity' => (int) $record->quantity,
                    'returned_quantity' => (int) $record->returned_quantity,
                    'lost_quantity' => (int) $record->lost_quantity,
                    'damaged_quantity' => (int) $record->damaged_quantity,
                    'active_quantity' => (int) $record->active_quantity,
                    'date_issued' => optional($record->date_issued)->format('Y-m-d'),
                    'issued_by' => (int) $record->issued_by,
                    'issued_by_name' => $this->userDisplayName($record->issuer),
                    'item_condition' => (string) ($record->item_condition ?? ''),
                    'remarks' => (string) ($record->remarks ?? ''),
                    'status' => $this->resolveStatus($record),
                    'date_returned' => optional($record->date_returned)->format('Y-m-d'),
                    'returned_by' => $record->returned_by ? (int) $record->returned_by : null,
                    'returned_by_name' => $this->userDisplayName($record->returnProcessor),
                ],
            ],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'employee_id' => ['required', 'integer', 'exists:employee,id'],
            'company_item_id' => ['required', 'integer', 'exists:company_items,id'],
            'quantity' => ['required', 'integer', 'min:1'],
            'date_issued' => ['required', 'date'],
            'item_condition' => ['nullable', Rule::in(['new', 'used', 'damaged'])],
            'remarks' => ['nullable', 'string', 'max:1000'],
        ]);

        $this->ensureNoDuplicateActiveIssuance(
            employeeId: (int) $validated['employee_id'],
            itemId: (int) $validated['company_item_id']
        );

        $record = null;

        DB::transaction(function () use (&$record, $validated) {
            $record = EmployeeIssuedItem::create([
                'employee_id' => (int) $validated['employee_id'],
                'company_item_id' => (int) $validated['company_item_id'],
                'quantity' => (int) $validated['quantity'],
                'returned_quantity' => 0,
                'lost_quantity' => 0,
                'damaged_quantity' => 0,
                'date_issued' => $validated['date_issued'],
                'issued_by' => (int) auth()->id(),
                'item_condition' => $validated['item_condition'] ?? null,
                'remarks' => $validated['remarks'] ?? null,
                'status' => 'issued',
                'date_returned' => null,
                'returned_by' => null,
            ]);
        });

        $record->load(['employee:id,ecode,lname,fname,mname', 'item:id,item_name']);

        $this->logActivity(
            actionKey: 'create',
            activity: sprintf('Created issued item transaction: %s.', $this->describeRecord($record))
        );

        return response()->json([
            'status' => true,
            'message' => 'Issued item transaction saved successfully.',
            'data' => [
                'id' => $record->id,
            ],
        ], 201);
    }

    public function update(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'id' => ['required', 'integer', 'exists:employee_issued_items,id'],
            'employee_id' => ['required', 'integer', 'exists:employee,id'],
            'company_item_id' => ['required', 'integer', 'exists:company_items,id'],
            'quantity' => ['required', 'integer', 'min:1'],
            'date_issued' => ['required', 'date'],
            'item_condition' => ['nullable', Rule::in(['new', 'used', 'damaged'])],
            'remarks' => ['nullable', 'string', 'max:1000'],
        ]);

        $record = EmployeeIssuedItem::findOrFail((int) $validated['id']);
        if ((int) $validated['quantity'] < $record->processed_quantity) {
            throw ValidationException::withMessages([
                'quantity' => ['Quantity cannot be lower than the already returned, lost, and damaged quantities.'],
            ]);
        }

        $this->ensureNoDuplicateActiveIssuance(
            employeeId: (int) $validated['employee_id'],
            itemId: (int) $validated['company_item_id'],
            ignoreId: (int) $record->id
        );

        $old = $record->getOriginal();

        DB::transaction(function () use ($record, $validated) {
            $record->update([
                'employee_id' => (int) $validated['employee_id'],
                'company_item_id' => (int) $validated['company_item_id'],
                'quantity' => (int) $validated['quantity'],
                'date_issued' => $validated['date_issued'],
                'item_condition' => $validated['item_condition'] ?? null,
                'remarks' => $validated['remarks'] ?? null,
                'status' => $this->resolveStatusFromNumbers(
                    quantity: (int) $validated['quantity'],
                    returnedQuantity: (int) $record->returned_quantity,
                    lostQuantity: (int) $record->lost_quantity,
                    damagedQuantity: (int) $record->damaged_quantity,
                ),
            ]);
        });

        $record->load(['employee:id,ecode,lname,fname,mname', 'item:id,item_name']);

        $this->logActivity(
            actionKey: 'update',
            activity: sprintf(
                'Updated issued item transaction: %s; changes: %s.',
                $this->describeRecord($record),
                $this->buildChangeSummary($old, $record)
            )
        );

        return response()->json([
            'status' => true,
            'message' => 'Issued item transaction updated successfully.',
        ]);
    }

    public function updateAccountability(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'id' => ['required', 'integer', 'exists:employee_issued_items,id'],
            'returned_quantity' => ['required', 'integer', 'min:0'],
            'lost_quantity' => ['required', 'integer', 'min:0'],
            'damaged_quantity' => ['required', 'integer', 'min:0'],
            'date_updated' => ['nullable', 'date'],
            'remarks' => ['nullable', 'string', 'max:1000'],
        ]);

        $record = EmployeeIssuedItem::findOrFail((int) $validated['id']);
        $returnedQuantity = (int) $validated['returned_quantity'];
        $lostQuantity = (int) $validated['lost_quantity'];
        $damagedQuantity = (int) $validated['damaged_quantity'];

        if (($returnedQuantity + $lostQuantity + $damagedQuantity) > (int) $record->quantity) {
            throw ValidationException::withMessages([
                'returned_quantity' => ['The total of returned, lost, and damaged quantities cannot exceed the issued quantity.'],
            ]);
        }

        DB::transaction(function () use ($record, $validated) {
            $remarks = trim(implode("\n", array_filter([
                $record->remarks,
                $validated['remarks'] ?? null,
            ])));

            $returnedQuantity = (int) $validated['returned_quantity'];
            $lostQuantity = (int) $validated['lost_quantity'];
            $damagedQuantity = (int) $validated['damaged_quantity'];
            $processedQuantity = $returnedQuantity + $lostQuantity + $damagedQuantity;

            $record->update([
                'returned_quantity' => $returnedQuantity,
                'lost_quantity' => $lostQuantity,
                'damaged_quantity' => $damagedQuantity,
                'status' => $this->resolveStatusFromNumbers(
                    quantity: (int) $record->quantity,
                    returnedQuantity: $returnedQuantity,
                    lostQuantity: $lostQuantity,
                    damagedQuantity: $damagedQuantity,
                ),
                'date_returned' => $processedQuantity > 0
                    ? ($validated['date_updated'] ?? now()->format('Y-m-d'))
                    : null,
                'returned_by' => $processedQuantity > 0 ? (int) auth()->id() : null,
                'remarks' => $remarks !== '' ? $remarks : null,
            ]);
        });

        $record->load(['employee:id,ecode,lname,fname,mname', 'item:id,item_name']);

        $this->logActivity(
            actionKey: 'update',
            activity: sprintf('Updated issued item accountability quantities: %s.', $this->describeRecord($record))
        );

        return response()->json([
            'status' => true,
            'message' => 'Issued item accountability updated successfully.',
        ]);
    }

    public function destroy(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'id' => ['required', 'integer', 'exists:employee_issued_items,id'],
        ]);

        $record = EmployeeIssuedItem::with(['employee:id,ecode,lname,fname,mname', 'item:id,item_name'])
            ->findOrFail((int) $validated['id']);
        $summary = $this->describeRecord($record);
        $record->delete();

        $this->logActivity(
            actionKey: 'delete',
            activity: sprintf('Deleted issued item transaction: %s.', $summary)
        );

        return response()->json([
            'status' => true,
            'message' => 'Issued item transaction deleted successfully.',
        ]);
    }

    private function ensureNoDuplicateActiveIssuance(
        int $employeeId,
        int $itemId,
        ?int $ignoreId = null
    ): void {
        $query = EmployeeIssuedItem::query()
            ->where('employee_id', $employeeId)
            ->where('company_item_id', $itemId)
            ->whereRaw('(quantity - returned_quantity - lost_quantity - damaged_quantity) > 0');

        if ($ignoreId) {
            $query->where('id', '!=', $ignoreId);
        }

        if ($query->exists()) {
            throw ValidationException::withMessages([
                'company_item_id' => ['This employee already has an active issued record for the selected item.'],
            ]);
        }
    }

    private function buildIssuedItemsQuery(array $filters)
    {
        $query = EmployeeIssuedItem::query()
            ->with([
                'employee:id,ecode,lname,fname,mname',
                'item:id,item_name,category,default_value',
                'issuer:id,fullname,username,uname',
                'returnProcessor:id,fullname,username,uname',
            ])
            ->orderByDesc('date_issued')
            ->orderByDesc('id');

        if (!empty($filters['status'])) {
            // handled after quantity-derived status mapping
        }

        if (!empty($filters['employee_id'])) {
            $query->where('employee_id', (int) $filters['employee_id']);
        }

        if (!empty($filters['company_item_id'])) {
            $query->where('company_item_id', (int) $filters['company_item_id']);
        }

        if (!empty($filters['date_from'])) {
            $query->whereDate('date_issued', '>=', $filters['date_from']);
        }

        if (!empty($filters['date_to'])) {
            $query->whereDate('date_issued', '<=', $filters['date_to']);
        }

        return $query;
    }

    private function employeeDisplayName(?EmployeeModel $employee): string
    {
        if (!$employee) {
            return 'Unknown';
        }

        $last = trim((string) ($employee->lname ?? ''));
        $first = trim((string) ($employee->fname ?? ''));
        $middle = trim((string) ($employee->mname ?? ''));

        return trim($last . ', ' . trim($first . ' ' . $middle), ' ,');
    }

    private function userDisplayName(?UserModel $user): string
    {
        if (!$user) {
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
            // Keep logging non-blocking.
        }
    }

    private function describeRecord(EmployeeIssuedItem $record): string
    {
        return sprintf(
            'id=%d, employee=%s, item=%s, quantity=%d, returned=%d, lost=%d, damaged=%d, active=%d, issued_date=%s, status=%s, condition=%s',
            (int) $record->id,
            $this->employeeDisplayName($record->employee),
            (string) ($record->item?->item_name ?? 'Unknown'),
            (int) $record->quantity,
            (int) $record->returned_quantity,
            (int) $record->lost_quantity,
            (int) $record->damaged_quantity,
            (int) $record->active_quantity,
            optional($record->date_issued)->format('Y-m-d') ?: 'null',
            $this->resolveStatus($record),
            (string) ($record->item_condition ?? 'null')
        );
    }

    private function buildChangeSummary(array $old, EmployeeIssuedItem $record): string
    {
        $changes = [];
        $fields = ['employee_id', 'company_item_id', 'quantity', 'returned_quantity', 'lost_quantity', 'damaged_quantity', 'item_condition', 'remarks', 'status'];

        foreach ($fields as $field) {
            $oldValue = $old[$field] ?? null;
            $newValue = $record->{$field};

            if ((string) $oldValue !== (string) $newValue) {
                $changes[] = sprintf('%s: %s -> %s', $field, (string) ($oldValue ?? 'null'), (string) ($newValue ?? 'null'));
            }
        }

        $oldIssued = $old['date_issued'] ?? null;
        $newIssued = optional($record->date_issued)->format('Y-m-d');
        if ((string) $oldIssued !== (string) $newIssued) {
            $changes[] = sprintf('date_issued: %s -> %s', (string) ($oldIssued ?? 'null'), (string) ($newIssued ?? 'null'));
        }

        $oldReturned = $old['date_returned'] ?? null;
        $newReturned = optional($record->date_returned)->format('Y-m-d');
        if ((string) $oldReturned !== (string) $newReturned) {
            $changes[] = sprintf('date_returned: %s -> %s', (string) ($oldReturned ?? 'null'), (string) ($newReturned ?? 'null'));
        }

        return empty($changes) ? 'no field values changed' : implode('; ', $changes);
    }

    private function resolveStatus(EmployeeIssuedItem $record): string
    {
        return $this->resolveStatusFromNumbers(
            quantity: (int) $record->quantity,
            returnedQuantity: (int) $record->returned_quantity,
            lostQuantity: (int) $record->lost_quantity,
            damagedQuantity: (int) $record->damaged_quantity,
        );
    }

    private function resolveStatusFromNumbers(int $quantity, int $returnedQuantity, int $lostQuantity, int $damagedQuantity): string
    {
        $activeQuantity = max(0, $quantity - $returnedQuantity - $lostQuantity - $damagedQuantity);
        $hasReturned = $returnedQuantity > 0;
        $hasLost = $lostQuantity > 0;
        $hasDamaged = $damagedQuantity > 0;

        if ($activeQuantity > 0 && ! $hasReturned && ! $hasLost && ! $hasDamaged) {
            return 'issued';
        }

        if ($activeQuantity > 0) {
            return 'partial';
        }

        if ($hasReturned && ! $hasLost && ! $hasDamaged) {
            return 'returned';
        }

        if ($hasLost && ! $hasReturned && ! $hasDamaged) {
            return 'lost';
        }

        if ($hasDamaged && ! $hasReturned && ! $hasLost) {
            return 'damaged';
        }

        return 'mixed';
    }
}
