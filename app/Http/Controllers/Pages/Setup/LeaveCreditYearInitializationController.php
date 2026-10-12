<?php

declare(strict_types=1);

namespace App\Http\Controllers\Pages\Setup;

use App\Exceptions\LeaveCreditYearInitializationException;
use App\Http\Controllers\Controller;
use App\Models\ComBranch;
use App\Models\DepartmentModel;
use App\Models\EmployeeModel;
use App\Services\Leave\LeaveCreditBalanceService;
use App\Services\Leave\LeaveCreditYearInitializationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Throwable;

final class LeaveCreditYearInitializationController extends Controller
{
    public function __construct(
        private readonly LeaveCreditYearInitializationService $initialization,
        private readonly LeaveCreditBalanceService $balances,
    )
    {
        $this->middleware(['auth', 'backoffice.context']);
    }

    public function index()
    {
        $employees = EmployeeModel::query()
            ->where('emrem', 1)
            ->orderBy('lname')->orderBy('fname')->orderBy('mname')
            ->get(['id', 'ecode', 'dtrid', 'fname', 'mname', 'lname', 'entrydate', 'emrem', 'branch', 'dept']);

        $creditYear = (int) now()->year;
        $balances = $this->balances->calculateMany($employees, $creditYear, now()->toDateString());

        return view('pages.setup.leave_credit_year_initialization.index', [
            'creditYear' => $creditYear,
            'rows' => $employees->map(function (EmployeeModel $employee) use ($balances): array {
                $row = $this->initialization->preview($employee, $balances[(int) $employee->id] ?? null);
                $row['employee']['branch_id'] = $employee->branch === null ? null : (int) $employee->branch;
                $row['employee']['department_id'] = $employee->dept === null ? null : (int) $employee->dept;

                return $row;
            })->values(),
            'branches' => ComBranch::query()->orderBy('name')->get(['id', 'name']),
            'departments' => DepartmentModel::query()->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function preview(Request $request, EmployeeModel $employee): JsonResponse
    {
        try {
            return response()->json([
                'message' => 'Leave-credit initialization preview refreshed.',
                'data' => $this->initialization->preview($employee, null, $request->all()),
            ]);
        } catch (LeaveCreditYearInitializationException $exception) {
            $errors = $exception->category === 'manual_opening_reason_required'
                ? ['manual_opening_reason' => [$exception->getMessage()]]
                : [];

            return response()->json([
                'message' => $exception->getMessage(),
                'category' => $exception->category,
                'errors' => $errors,
            ], $exception->httpStatus);
        }
    }

    public function initialize(Request $request, EmployeeModel $employee): JsonResponse
    {
        $data = $request->validate([
            'fingerprint' => ['required', 'string', 'max:4096'],
            'manual_opening_vl' => ['nullable', 'string', 'max:20'],
            'manual_opening_sl' => ['nullable', 'string', 'max:20'],
            'manual_opening_sil' => ['nullable', 'string', 'max:20'],
            'manual_opening_reason' => ['nullable', 'string', 'max:1000'],
        ]);

        try {
            $result = $this->initialization->initialize(
                (int) $employee->id,
                $data['fingerprint'],
                (int) $request->user()->getAuthIdentifier(),
                $data,
            );
        } catch (LeaveCreditYearInitializationException $exception) {
            return response()->json([
                'message' => $exception->getMessage(),
                'category' => $exception->category,
                'data' => $exception->httpStatus === 409 ? $this->initialization->preview((int) $employee->id) : null,
            ], $exception->httpStatus);
        } catch (Throwable $exception) {
            report($exception);

            return response()->json([
                'message' => 'Unable to initialize the leave-credit year. Please review the current preview and try again.',
            ], 500);
        }

        return response()->json([
            'message' => 'Leave-credit year initialized successfully.',
            'data' => $result,
        ], 201);
    }

    public function reset(Request $request, EmployeeModel $employee): JsonResponse
    {
        $data = $request->validate([
            'fingerprint' => ['required', 'string', 'max:4096'],
            'reason' => ['required', 'string', 'max:1000'],
        ]);

        try {
            $result = $this->initialization->reset(
                (int) $employee->id,
                $data['fingerprint'],
                $data['reason'],
                (int) $request->user()->getAuthIdentifier(),
            );
        } catch (LeaveCreditYearInitializationException $exception) {
            return response()->json([
                'message' => $exception->getMessage(),
                'category' => $exception->category,
                'data' => $exception->httpStatus === 409 ? $this->initialization->preview((int) $employee->id) : null,
            ], $exception->httpStatus);
        } catch (\DomainException $exception) {
            return response()->json([
                'message' => $exception->getMessage(),
                'category' => 'reset_not_applied',
                'data' => $this->initialization->preview((int) $employee->id),
            ], 409);
        } catch (Throwable $exception) {
            report($exception);

            return response()->json([
                'message' => 'Reset failed before the authority was completed. Refresh the preview and retry; no reset authority was committed.',
                'category' => 'reset_failed',
            ], 500);
        }

        return response()->json([
            'message' => 'Leave-credit year reset successfully. Review the current policy preview before initializing again.',
            'data' => $result,
        ]);
    }

    public function reinitialize(Request $request, EmployeeModel $employee): JsonResponse
    {
        $data = $request->validate([
            'fingerprint' => ['required', 'string', 'max:4096'],
            'reason' => ['required', 'string', 'max:1000'],
        ]);

        try {
            $result = $this->initialization->reinitialize(
                (int) $employee->id,
                $data['fingerprint'],
                $data['reason'],
                (int) $request->user()->getAuthIdentifier(),
            );
        } catch (LeaveCreditYearInitializationException $exception) {
            return response()->json([
                'message' => $exception->getMessage(),
                'category' => $exception->category,
                'data' => $exception->httpStatus === 409 ? $this->initialization->preview((int) $employee->id) : null,
            ], $exception->httpStatus);
        } catch (Throwable $exception) {
            report($exception);

            return response()->json([
                'message' => 'Unable to reinitialize the leave-credit year. Please review the current status and try again.',
            ], 500);
        }

        return response()->json([
            'message' => 'Leave-credit year reinitialized successfully and historical usage reconciled.',
            'data' => $this->initialization->preview((int) $employee->id),
        ]);
    }
}
