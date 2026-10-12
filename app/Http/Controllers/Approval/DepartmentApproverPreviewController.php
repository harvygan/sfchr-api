<?php

declare(strict_types=1);

namespace App\Http\Controllers\Approval;

use App\Http\Controllers\Controller;
use App\Models\EmployeeModel;
use App\Services\Approval\DepartmentApproverResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class DepartmentApproverPreviewController extends Controller
{
    public function __construct(private readonly DepartmentApproverResolver $resolver)
    {
        $this->middleware('auth');
    }

    public function __invoke(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'employee_id' => ['required', 'integer', 'exists:employee,id'],
            'filing_type' => ['required', Rule::in([
                'leave', 'official_business', 'travel_pass', 'travel_order',
                'overtime_request', 'retention', 'retention_withdrawal', 'cash_advance',
                'company_loan', 'government_loan', 'service_charge', 'general_charge',
            ])],
            'from' => ['required', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
        ]);

        $employee = EmployeeModel::query()->findOrFail((int) $validated['employee_id']);
        $user = $request->user();
        if ($user?->isEmployeeAccount() && (int) $user->employee_id !== (int) $employee->id) {
            abort(403, 'Employee accounts may preview only their own Department approver.');
        }

        $from = $validated['from'];
        $to = $validated['to'] ?? $from;
        if ($validated['filing_type'] === 'government_loan') {
            $from = now(config('app.timezone', 'Asia/Manila'))->toDateString();
            $to = $from;
        }

        $resolution = $this->resolver->resolve(
            $employee,
            $validated['filing_type'],
            $from,
            $to
        );

        return response()->json(['status' => true, 'data' => $resolution->toArray()]);
    }
}
