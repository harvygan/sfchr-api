<?php

namespace App\Http\Controllers\Pages\Transactions;

use App\Http\Controllers\Controller;
use App\Models\DeductionModel;
use App\Models\EmployeeModel;
use App\Models\EmLoanModel;
use App\Models\EmLoanScheduleModel;
use App\Models\System\LogHistory;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class LoanController extends Controller
{
    public function index()
    {
        abort_unless(auth()->user()?->can('transother loan'), 403);

        return view('pages.transaction.loan');
    }

    public function deductions(): JsonResponse
    {
        abort_unless(auth()->user()?->can('transother loan'), 403);

        $list = DeductionModel::query()
            ->select('id', 'name')
            ->orderBy('name')
            ->get();

        return response()->json([
            'status' => true,
            'data' => [
                'list' => $list,
            ],
        ]);
    }

    public function load(Request $request): JsonResponse
    {
        abort_unless(auth()->user()?->can('transother loan'), 403);

        $validated = $request->validate([
            'deduction_id' => ['nullable', 'integer'],
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date'],
        ]);

        $query = EmLoanModel::query()
            ->from('emloan as el')
            ->join('employee as em', 'em.id', '=', 'el.employee')
            ->select([
                'el.id as lid',
                'el.employee as employee_id',
                'em.ecode as em_id',
                DB::raw("CONCAT(em.lname, ', ', em.fname, ' ', COALESCE(em.mname, '')) as name"),
                'el.accntno as account_no',
                'el.loanamt as amount',
                'el.nomnth as no_months',
                'el.smnth as raw_start_month',
                'el.emnth as raw_end_month',
                'el.deduction as deduction_id',
                'el.loanstatus as status',
                'el.lperiod as period',
                'el.ldate as loan_date',
                DB::raw("(
                    el.nomnth - (
                        SELECT COUNT(DISTINCT CONCAT(pr.lyr, '-', LPAD(pr.lmnth, 2, '0')))
                        FROM payrelease pr
                        WHERE pr.emid = el.employee
                          AND pr.lnid = el.id
                    )
                ) as rem_months"),
            ])
            ->orderBy('em.lname')
            ->orderBy('em.fname')
            ->orderBy('em.mname');

        if (!empty($validated['date_from'])) {
            $query->whereDate('el.ldate', '>=', $validated['date_from']);
        }

        if (!empty($validated['date_to'])) {
            $query->whereDate('el.ldate', '<=', $validated['date_to']);
        }

        if (!empty($validated['deduction_id'])) {
            $query->where('el.deduction', (int) $validated['deduction_id']);
        }

        $list = $query->get()->map(function ($row) {
            return [
                'lid' => (int) $row->lid,
                'employee_id' => (int) $row->employee_id,
                'em_id' => $row->em_id,
                'name' => trim($row->name),
                'account_no' => $row->account_no,
                'amount' => (float) $row->amount,
                'no_months' => (int) $row->no_months,
                'start_month' => $this->normalizeMonthValue($row->raw_start_month),
                'end_month' => $this->normalizeMonthValue($row->raw_end_month),
                'rem_months' => (int) $row->rem_months,
                'deduction_id' => (int) $row->deduction_id,
                'status' => (int) $row->status,
                'period' => $row->period !== null ? (int) $row->period : null,
                'loan_date' => $row->loan_date,
            ];
        });

        return response()->json([
            'status' => true,
            'data' => [
                'list' => $list,
            ],
        ]);
    }

    public function get(Request $request): JsonResponse
    {
        abort_unless(auth()->user()?->can('transother loan upd'), 403);

        $validated = $request->validate([
            'id' => ['required', 'integer', 'exists:emloan,id'],
        ]);

        $data = EmLoanModel::query()
            ->from('emloan as el')
            ->join('employee as em', 'el.employee', '=', 'em.id')
            ->select([
                'el.id as lid',
                'el.deduction as deduction_id',
                'em.id as em_id',
                DB::raw("CONCAT(em.lname, ', ', em.fname, ' ', COALESCE(em.mname, '')) as name"),
                'el.accntno as account_no',
                'el.loanamt as amount',
                'el.nomnth as no_months',
                'el.loanstatus as status',
                'el.ldate as loan_date',
                DB::raw("(
                    el.nomnth - (
                        SELECT COUNT(DISTINCT CONCAT(pr.lyr, '-', LPAD(pr.lmnth, 2, '0')))
                        FROM payrelease pr
                        WHERE pr.emid = el.employee
                          AND pr.lnid = el.id
                    )
                ) as rem_months"),
            ])
            ->where('el.id', (int) $validated['id'])
            ->first();

        return response()->json([
            'status' => true,
            'data' => $data ? [[
                'lid' => (int) $data->lid,
                'deduction_id' => (int) $data->deduction_id,
                'em_id' => (int) $data->em_id,
                'name' => trim($data->name),
                'account_no' => $data->account_no,
                'amount' => (float) $data->amount,
                'no_months' => (int) $data->no_months,
                'rem_months' => (int) $data->rem_months,
                'status' => (int) $data->status,
                'loan_date' => $data->loan_date,
            ]] : [],
        ]);
    }

    public function employees(Request $request): JsonResponse
    {
        abort_unless(auth()->user()?->can('transother loan'), 403);

        $validated = $request->validate([
            'q' => ['nullable', 'string'],
            'branch_id' => ['nullable', 'integer'],
            'department_id' => ['nullable', 'integer'],
        ]);

        $q = trim((string) ($validated['q'] ?? ''));

        $query = DB::table('employee as em')
            ->leftJoin('combranch as b', 'b.id', '=', 'em.branch')
            ->leftJoin('comoffice as d', 'd.id', '=', 'em.dept')
            ->leftJoin('emposition as p', 'p.id', '=', 'em.empos')
            ->select([
                'em.id',
                'em.ecode as emp_id_no',
                DB::raw("TRIM(CONCAT(COALESCE(em.lname,''), ', ', COALESCE(em.fname,''), IFNULL(CONCAT(' ', em.mname), ''))) as name"),
                'em.branch as branch_id',
                'em.dept as department_id',
                'b.name as branch',
                'd.name as department',
                DB::raw("COALESCE(p.title, em.designation, '') as designation"),
            ])
            ->orderBy('em.lname')
            ->orderBy('em.fname')
            ->orderBy('em.mname');

        if (!empty($validated['branch_id'])) {
            $query->where('em.branch', (int) $validated['branch_id']);
        }

        if (!empty($validated['department_id'])) {
            $query->where('em.dept', (int) $validated['department_id']);
        }

        if ($q !== '') {
            $query->where(function ($sub) use ($q) {
                $sub->where('em.ecode', 'like', "%{$q}%")
                    ->orWhere('em.lname', 'like', "%{$q}%")
                    ->orWhere('em.fname', 'like', "%{$q}%")
                    ->orWhere('em.mname', 'like', "%{$q}%");
            });
        }

        $list = $query->limit(500)->get()->map(function ($row) {
            return [
                'id' => (int) $row->id,
                'emp_id_no' => $row->emp_id_no,
                'name' => trim((string) $row->name),
                'branch_id' => $row->branch_id ? (int) $row->branch_id : null,
                'branch' => $row->branch ?? '',
                'department_id' => $row->department_id ? (int) $row->department_id : null,
                'department' => $row->department ?? '',
                'designation' => $row->designation ?? '',
            ];
        });

        return response()->json([
            'status' => true,
            'data' => [
                'list' => $list,
            ],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        abort_unless(auth()->user()?->can('transother loan add'), 403);

        $validated = $request->validate([
            'account_no' => ['nullable', 'string', 'max:50'],
            'amount' => ['required', 'numeric', 'min:0'],
            'deduction_id' => ['required', 'integer', 'exists:deduction,id'],
            'emp_id' => ['required', 'integer', 'exists:employee,id'],
            'loan_date' => ['required', 'date'],
            'no_months' => ['required', 'integer', 'min:1'],
            'status' => ['required', 'in:1,2'],
        ]);

        $loan = null;

        DB::transaction(function () use (&$loan, $validated) {
            $loan = EmLoanModel::create([
                'accntno' => $validated['account_no'] ?? null,
                'loanamt' => $validated['amount'],
                'deduction' => (int) $validated['deduction_id'],
                'employee' => (int) $validated['emp_id'],
                'ldate' => Carbon::parse($validated['loan_date'])->format('Y-m-d'),
                'nomnth' => (int) $validated['no_months'],
                'loanstatus' => (int) $validated['status'],
            ]);

            LogHistory::create([
                'uid' => auth()->id(),
                'activity' => 'Add employee loan: loan_id=' . $loan->id . ', employee=' . $loan->employee . ', deduction=' . $loan->deduction . ', amount=' . $loan->loanamt . ', date=' . $loan->ldate,
                'logdate' => now(),
                'actionType' => 'Create',
            ]);
        });

        return response()->json([
            'status' => true,
            'message' => 'Loan added successfully',
            'data' => [
                'id' => $loan->id,
            ],
        ]);
    }

    public function update(Request $request): JsonResponse
    {
        abort_unless(auth()->user()?->can('transother loan upd'), 403);

        $validated = $request->validate([
            'id' => ['required', 'integer', 'exists:emloan,id'],
            'account_no' => ['nullable', 'string', 'max:50'],
            'amount' => ['required', 'numeric', 'min:0'],
            'deduction_id' => ['required', 'integer', 'exists:deduction,id'],
            'emp_id' => ['required', 'integer', 'exists:employee,id'],
            'loan_date' => ['required', 'date'],
            'no_months' => ['required', 'integer', 'min:1'],
            'status' => ['required', 'in:1,2'],
        ]);

        $loan = EmLoanModel::findOrFail((int) $validated['id']);
        $old = $loan->getOriginal();

        DB::transaction(function () use ($loan, $validated, $old) {
            $loan->update([
                'accntno' => $validated['account_no'] ?? null,
                'loanamt' => $validated['amount'],
                'deduction' => (int) $validated['deduction_id'],
                'employee' => (int) $validated['emp_id'],
                'ldate' => Carbon::parse($validated['loan_date'])->format('Y-m-d'),
                'nomnth' => (int) $validated['no_months'],
                'loanstatus' => (int) $validated['status'],
            ]);

            LogHistory::create([
                'uid' => auth()->id(),
                'activity' => 'Edit employee loan: loan_id=' . $loan->id . ', old=' . json_encode($old) . ', new=' . json_encode($loan->fresh()->getAttributes()),
                'logdate' => now(),
                'actionType' => 'Update',
            ]);
        });

        return response()->json([
            'status' => true,
            'message' => 'Loan updated successfully',
        ]);
    }

    public function delete(Request $request): JsonResponse
    {
        abort_unless(auth()->user()?->can('transother loan del'), 403);

        $validated = $request->validate([
            'id' => ['required', 'integer', 'exists:emloan,id'],
        ]);

        $loan = EmLoanModel::findOrFail((int) $validated['id']);
        $snapshot = $loan->getAttributes();

        DB::transaction(function () use ($loan, $snapshot) {
            EmLoanScheduleModel::query()
                ->where('emloan', $loan->id)
                ->delete();

            $loan->delete();

            LogHistory::create([
                'uid' => auth()->id(),
                'activity' => 'Delete employee loan: loan_id=' . $snapshot['id'],
                'logdate' => now(),
                'actionType' => 'Delete',
            ]);
        });

        return response()->json([
            'status' => true,
            'message' => 'Loan deleted successfully',
        ]);
    }

    public function loandeducsched(Request $request): JsonResponse
    {
        abort_unless(auth()->user()?->can('transother loan upd'), 403);

        $validated = $request->validate([
            'loan_id' => ['required', 'integer', 'exists:emloan,id'],
        ]);

        $loan = EmLoanModel::query()
            ->from('emloan as el')
            ->join('employee as em', 'em.id', '=', 'el.employee')
            ->select([
                'el.id as lid',
                DB::raw("CONCAT(em.lname, ', ', em.fname, ' ', COALESCE(em.mname, '')) as name"),
                'el.accntno as account_no',
                'el.loanamt as amount',
                'el.nomnth as no_months',
                'el.amortization as monthly_amortization',
                'el.smnth as raw_start_month',
                'el.emnth as raw_end_month',
                'el.lperiod as lperiod',
            ])
            ->where('el.id', (int) $validated['loan_id'])
            ->first();

        $schedule = EmLoanScheduleModel::query()
            ->from('emloansched as s')
            ->selectRaw("
                CONCAT(LPAD(s.lmnth, 2, '0'), '/', s.lyr) as month,
                s.lmnth,
                s.lyr,
                SUM(CASE WHEN s.lperiod = 1 THEN s.amortization ELSE 0 END) as deduction_15,
                SUM(CASE WHEN s.lperiod = 2 THEN s.amortization ELSE 0 END) as deduction_30
            ")
            ->where('s.emloan', (int) $validated['loan_id'])
            ->groupBy('s.lyr', 's.lmnth')
            ->orderBy('s.lyr')
            ->orderBy('s.lmnth')
            ->get();

        $total15 = $schedule->sum('deduction_15');
        $total30 = $schedule->sum('deduction_30');

        return response()->json([
            'status' => true,
            'data' => [
                'loan' => $loan ? [
                    'lid' => (int) $loan->lid,
                    'name' => trim($loan->name),
                    'account_no' => $loan->account_no,
                    'amount' => (float) $loan->amount,
                    'no_months' => (int) $loan->no_months,
                    'monthly_amortization' => $loan->monthly_amortization !== null ? (float) $loan->monthly_amortization : null,
                    'start_month' => $this->normalizeMonthValue($loan->raw_start_month),
                    'end_month' => $this->normalizeMonthValue($loan->raw_end_month),
                    'lperiod' => $loan->lperiod !== null ? (int) $loan->lperiod : 3,
                    'total_15' => (float) $total15,
                    'total_30' => (float) $total30,
                ] : null,
                'schedule' => $schedule->map(function ($row) {
                    return [
                        'month' => $row->month,
                        'deduction_15' => (float) $row->deduction_15,
                        'deduction_30' => (float) $row->deduction_30,
                    ];
                })->values(),
            ],
        ]);
    }

    public function loandeducschedSave(Request $request): JsonResponse
    {
        abort_unless(auth()->user()?->can('transother loan upd'), 403);

        $validated = $request->validate([
            'loan_id' => ['required', 'integer', 'exists:emloan,id'],
            'period' => ['required', 'in:1,2,3'],
            'months' => ['required', 'integer', 'min:1'],
            'start_month' => ['required', 'date_format:Y-m'],
            'end_month' => ['nullable', 'date_format:Y-m'],
            'amortization' => ['required', 'numeric', 'min:0.01'],
        ]);

        $loan = EmLoanModel::findOrFail((int) $validated['loan_id']);
        $period = (int) $validated['period'];
        $months = (int) $validated['months'];
        $amortization = round((float) $validated['amortization'], 2);
        $start = Carbon::createFromFormat('Y-m', $validated['start_month'])->startOfMonth();
        $end = !empty($validated['end_month'])
            ? Carbon::createFromFormat('Y-m', $validated['end_month'])->startOfMonth()
            : $start->copy()->addMonths($months - 1)->startOfMonth();

        DB::transaction(function () use ($loan, $period, $months, $amortization, $start, $end) {
            EmLoanScheduleModel::query()
                ->where('emloan', $loan->id)
                ->delete();

            $loan->update([
                'nomnth' => $months,
                'smnth' => $start->format('Y-m'),
                'emnth' => $end->format('Y-m'),
                'lperiod' => $period,
                'amortization' => $amortization,
            ]);

            for ($x = 0; $x < $months; $x++) {
                $monthDate = $start->copy()->addMonths($x);
                $month = (int) $monthDate->format('m');
                $year = (int) $monthDate->format('Y');

                if ($period === 1) {
                    EmLoanScheduleModel::create([
                        'emloan' => $loan->id,
                        'lperiod' => 1,
                        'lmnth' => $month,
                        'lyr' => $year,
                        'amortization' => $amortization,
                    ]);
                } elseif ($period === 2) {
                    EmLoanScheduleModel::create([
                        'emloan' => $loan->id,
                        'lperiod' => 2,
                        'lmnth' => $month,
                        'lyr' => $year,
                        'amortization' => $amortization,
                    ]);
                } else {
                    $firstHalf = round($amortization / 2, 2);
                    $secondHalf = round($amortization - $firstHalf, 2);

                    EmLoanScheduleModel::create([
                        'emloan' => $loan->id,
                        'lperiod' => 1,
                        'lmnth' => $month,
                        'lyr' => $year,
                        'amortization' => $firstHalf,
                    ]);

                    EmLoanScheduleModel::create([
                        'emloan' => $loan->id,
                        'lperiod' => 2,
                        'lmnth' => $month,
                        'lyr' => $year,
                        'amortization' => $secondHalf,
                    ]);
                }
            }

            LogHistory::create([
                'uid' => auth()->id(),
                'activity' => 'Save loan deduction schedule: loan_id=' . $loan->id . ', months=' . $months . ', period=' . $period . ', amortization=' . $amortization,
                'logdate' => now(),
                'actionType' => 'Update',
            ]);
        });

        return response()->json([
            'status' => true,
            'message' => 'Schedule saved successfully.',
        ]);
    }

    public function loandeducschedDel(Request $request): JsonResponse
    {
        abort_unless(auth()->user()?->can('transother loan upd'), 403);

        $validated = $request->validate([
            'loan_id' => ['required', 'integer', 'exists:emloan,id'],
        ]);

        DB::transaction(function () use ($validated) {
            EmLoanScheduleModel::query()
                ->where('emloan', (int) $validated['loan_id'])
                ->delete();

            LogHistory::create([
                'uid' => auth()->id(),
                'activity' => 'Delete employee schedule loan: loan_id=' . (int) $validated['loan_id'],
                'logdate' => now(),
                'actionType' => 'Delete',
            ]);
        });

        return response()->json([
            'status' => true,
            'message' => 'Schedule deleted successfully',
        ]);
    }

    public function loandeducschedDelRow(Request $request): JsonResponse
    {
        abort_unless(auth()->user()?->can('transother loan upd'), 403);

        $validated = $request->validate([
            'loan_id' => ['required', 'integer', 'exists:emloan,id'],
            'month_label' => ['required', 'string'],
        ]);

        [$month, $year] = array_pad(explode('/', $validated['month_label']), 2, null);

        if (!$month || !$year) {
            return response()->json([
                'status' => false,
                'message' => 'Invalid month selected.',
            ], 422);
        }

        DB::transaction(function () use ($validated, $month, $year) {
            EmLoanScheduleModel::query()
                ->where('emloan', (int) $validated['loan_id'])
                ->where('lmnth', (int) $month)
                ->where('lyr', (int) $year)
                ->delete();

            LogHistory::create([
                'uid' => auth()->id(),
                'activity' => 'Delete loan schedule row: loan_id=' . (int) $validated['loan_id'] . ', month=' . $month . '/' . $year,
                'logdate' => now(),
                'actionType' => 'Delete',
            ]);
        });

        return response()->json([
            'status' => true,
            'message' => 'Schedule row deleted successfully',
        ]);
    }

    private function normalizeMonthValue($value): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = trim((string) $value);

        if ($value === '') {
            return null;
        }

        if (preg_match('/^\d{4}-\d{2}$/', $value)) {
            return $value;
        }

        if (preg_match('/^\d{1,2}\/\d{4}$/', $value)) {
            [$month, $year] = explode('/', $value);
            return sprintf('%04d-%02d', (int) $year, (int) $month);
        }

        if (preg_match('/^\d{1,2}-\d{4}$/', $value)) {
            [$month, $year] = explode('-', $value);
            return sprintf('%04d-%02d', (int) $year, (int) $month);
        }

        if (preg_match('/^\d{4}-\d{1,2}-\d{1,2}$/', $value)) {
            try {
                return Carbon::parse($value)->format('Y-m');
            } catch (\Throwable $e) {
                return null;
            }
        }

        try {
            return Carbon::parse($value)->format('Y-m');
        } catch (\Throwable $e) {
            return null;
        }
    }
}