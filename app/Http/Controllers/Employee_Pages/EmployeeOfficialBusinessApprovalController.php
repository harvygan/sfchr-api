<?php

declare(strict_types=1);

namespace App\Http\Controllers\Employee_Pages;

use App\Http\Controllers\Controller;
use App\Models\EmployeeModel;
use App\Models\OBTime;
use App\Models\System\LogHistory;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class EmployeeOfficialBusinessApprovalController extends Controller
{
    public function __construct()
    {
        $this->middleware('permission:employee approval official business')->only([
            'index',
            'list',
            'show',
            'note',
            'disapprove',
        ]);
    }

    private const TYPE_OFFICIAL_BUSINESS = 1;

    public function index()
    {
        abort_unless(auth()->user()?->can('employee approval official business'), 403);

        return view('pages.employee_page.approval.official_business.index');
    }

    public function list(Request $request): JsonResponse
    {
        abort_unless(auth()->user()?->can('employee approval official business'), 403);

        $approver = $this->currentEmployee();

        $validated = $request->validate([
            'from'   => ['nullable', 'date'],
            'to'     => ['nullable', 'date', 'after_or_equal:from'],
            'status' => ['nullable', 'in:pending,approved,disapproved,all'],
        ]);

        $query = OBTime::query()
            ->officialBusiness()
            ->with([
                'employee',
                'notedEmployee',
            ])
            ->where('noteid', $approver->id)
            ->orderByDesc('id');

        if (!empty($validated['from'])) {
            $query->whereDate('filingdate', '>=', $validated['from']);
        }

        if (!empty($validated['to'])) {
            $query->whereDate('filingdate', '<=', $validated['to']);
        }

        $status = $validated['status'] ?? 'pending';

        if ($status === 'pending') {
            $query->whereIn('noteapp', [1, 2]);
        } elseif ($status === 'approved') {
            $query->where('noteapp', 0);
        } elseif ($status === 'disapproved') {
            $query->whereIn('noteapp', [8, 9]);
        }

        $rows = $query->get()->map(function (OBTime $row) {
            return [
                'id'            => $row->id,
                'employee_name' => $row->employee?->full_name ?? '',
                'filing_date'   => $row->filingdate ? Carbon::parse($row->filingdate)->format('Y-m-d') : '',
                'purpose'       => $row->lpurpos ?? '',
                'destination'   => $row->placevisit ?? '',
                'travel_from'   => $row->dfdate ? Carbon::parse($row->dfdate)->format('Y-m-d') : '',
                'travel_to'     => $row->dtdate ? Carbon::parse($row->dtdate)->format('Y-m-d') : '',
                'am_in'         => $this->normalizeTime($row->tinam),
                'am_out'        => $this->normalizeTime($row->toutam),
                'pm_in'         => $this->normalizeTime($row->tinpm),
                'pm_out'        => $this->normalizeTime($row->toutpm),
                'status'        => $this->resolveStatus($row),
                'can_approve'   => in_array((int) $row->noteapp, [1, 2], true),
                'can_disapprove'=> in_array((int) $row->noteapp, [1, 2], true),
            ];
        });

        return response()->json([
            'status' => true,
            'data'   => $rows,
        ]);
    }

    public function show(int $id): JsonResponse
    {
        abort_unless(auth()->user()?->can('employee approval official business'), 403);

        $approver = $this->currentEmployee();

        $row = OBTime::query()
            ->officialBusiness()
            ->with([
                'employee',
                'notedEmployee',
            ])
            ->where('id', $id)
            ->where('noteid', $approver->id)
            ->first();

        if (!$row) {
            return response()->json([
                'status'  => false,
                'message' => 'Official business record not found.',
            ], 404);
        }

        return response()->json([
            'status' => true,
            'data'   => [
                'id'            => $row->id,
                'employee_name' => $row->employee?->full_name ?? '',
                'employee_code' => $row->employee?->ecode ?? '',
                'designation'   => $row->employee?->designation ?? '',
                'department'    => $row->employee?->department?->name ?? '',
                'branch'        => $row->employee?->branchDetail?->name ?? '',
                'filing_date'   => $row->filingdate ? Carbon::parse($row->filingdate)->format('Y-m-d') : '',
                'purpose'       => $row->lpurpos ?? '',
                'destination'   => $row->placevisit ?? '',
                'travel_from'   => $row->dfdate ? Carbon::parse($row->dfdate)->format('Y-m-d') : '',
                'travel_to'     => $row->dtdate ? Carbon::parse($row->dtdate)->format('Y-m-d') : '',
                'am_in'         => $this->normalizeTime($row->tinam),
                'am_out'        => $this->normalizeTime($row->toutam),
                'pm_in'         => $this->normalizeTime($row->tinpm),
                'pm_out'        => $this->normalizeTime($row->toutpm),
                'noted_by'      => $row->notedEmployee?->full_name ?? '',
                'status'        => $this->resolveStatus($row),
            ],
        ]);
    }

    public function note(int $id): JsonResponse
    {
        abort_unless(auth()->user()?->can('employee approval official business'), 403);

        $approver = $this->currentEmployee();

        $row = OBTime::query()
            ->officialBusiness()
            ->where('id', $id)
            ->where('noteid', $approver->id)
            ->first();

        abort_if(!$row, 404, 'Official business record not found.');
        abort_if(!in_array((int) $row->noteapp, [1, 2], true), 422, 'Only pending official business records can be noted.');

        DB::transaction(function () use ($row, $approver) {
            $row->noteapp = 0;
            $row->saplv = 0;
            $row->aplv = 0;
            $row->obtype = 1;
            $row->superid = 0;
            $row->suppapp = $approver->id;
            $row->save();

            DB::table('obtimerec')
                ->where('obtimeid', $row->id)
                ->update([
                    'obtype' => 1,
                ]);
        });

        $this->logHistory(sprintf(
            '%s: noted employee official business, record id %s',
            session('acc_name', Auth::user()?->name ?? 'System'),
            $row->id
        ));

        return response()->json([
            'status'  => true,
            'message' => 'Official business noted successfully.',
        ]);
    }

    public function disapprove(Request $request, int $id): JsonResponse
    {
        abort_unless(auth()->user()?->can('employee approval official business'), 403);

        $approver = $this->currentEmployee();

        $request->validate([
            'reason' => ['nullable', 'string', 'max:1000'],
        ]);

        $row = OBTime::query()
            ->officialBusiness()
            ->where('id', $id)
            ->where('noteid', $approver->id)
            ->first();

        abort_if(!$row, 404, 'Official business record not found.');
        abort_if(!in_array((int) $row->noteapp, [1, 2], true), 422, 'Only pending official business records can be disapproved.');

        DB::transaction(function () use ($row) {
            $row->obtype = 9;
            $row->superid = 0;
            $row->saplv = ((int) $row->saplv === 2) ? 9 : 8;
            $row->save();
        });

        $this->logHistory(sprintf(
            '%s: disapproved employee official business, record id %s',
            session('acc_name', Auth::user()?->name ?? 'System'),
            $row->id
        ));

        return response()->json([
            'status'  => true,
            'message' => 'Official business disapproved successfully.',
        ]);
    }

    private function currentEmployee(): EmployeeModel
    {
        $user = auth()->user();
        $employee = null;

        if (!empty($user?->employee_id)) {
            $employee = EmployeeModel::query()
                ->with(['supervisor'])
                ->find($user->employee_id);
        }

        if (!$employee && !empty($user?->username)) {
            $employee = EmployeeModel::query()
                ->with(['supervisor'])
                ->where('accname', $user->username)
                ->first();
        }

        if (!$employee && !empty($user?->uname)) {
            $employee = EmployeeModel::query()
                ->with(['supervisor'])
                ->where('accname', $user->uname)
                ->first();
        }

        abort_if(!$employee, 404, 'Employee record not found.');

        return $employee;
    }

    private function resolveStatus(OBTime $row): string
    {
        return match ((int) $row->noteapp) {
            1 => 'For approval of immediate superior',
            2 => 'For approval of head superior',
            8 => 'Disapproved of immediate superior',
            9 => 'Disapproved of head superior',
            default => 'Approved',
        };
    }

    private function normalizeTime(mixed $value): ?string
    {
        if (empty($value)) {
            return null;
        }

        return substr((string) $value, 0, 8);
    }

    private function logHistory(string $activity): void
    {
        LogHistory::query()->create([
            'uid'      => (string) (session('acc_id') ?? Auth::id() ?? 0),
            'activity' => $activity,
            'logdate'  => now()->format('Y-m-d h:i:s A'),
        ]);
    }
}