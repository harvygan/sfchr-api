<?php

declare(strict_types=1);

namespace App\Services\Leave;

use App\Models\EmployeeModel;
use App\Services\BranchBrandingService;
use App\Support\Payroll\MonetizationPayrollDisplay;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/** Read-only, bucket-specific historical forms. Printing has no financial side effects. */
final class MonetizationFormService
{
    public function __construct(private readonly BranchBrandingService $branding) {}

    public function render(object $application): View
    {
        $employee = EmployeeModel::query()->findOrFail((int) $application->employee_id);
        $settings = DB::table('leave_monetization_settings')->where('id', $application->settings_revision_id)->first();
        $snapshot = json_decode((string) $application->snapshot, true) ?: [];
        $actions = DB::table('leave_monetization_actions')->where('application_id', $application->id)
            ->orderBy('sequence')->get();
        $payable = DB::table('leave_monetization_payables')->where('application_id', $application->id)->first();
        $payment = $payable ? DB::table('leave_monetization_payments')->where('payable_id', $payable->id)->first() : null;
        $payrollPayment = $payable && DB::getSchemaBuilder()->hasTable('leave_monetization_payroll_settlements')
            ? DB::table('leave_monetization_payroll_settlements')->where('payable_id', $payable->id)->first()
            : null;
        $payrollAllocations = $payable && DB::getSchemaBuilder()->hasTable('leave_monetization_payroll_allocations')
            ? DB::table('leave_monetization_payroll_allocations')->where('payable_id', $payable->id)
                ->orderBy('component')->get()
            : collect();
        $tax = $payment ? DB::table('leave_monetization_tax_snapshots')->where('id', $payment->tax_snapshot_id)->first()
            : ($payable ? DB::table('leave_monetization_tax_snapshots')->where('payable_id', $payable->id)->orderByDesc('revision_no')->first() : null);
        $taxResult = $tax ? (json_decode((string) $tax->result, true) ?: []) : [];
        $branchId = $snapshot['applicant']['branch_id'] ?? $employee->branch;
        $branding = $this->branding->resolveForBranchId($branchId ? (int) $branchId : null);
        $institutionName = trim((string) ($settings?->institution_name ?? 'St. Ferdinand College'));
        $logo = null;
        if ($settings?->show_logo && $branding['source'] === 'branch') {
            $logo = $branding['logo_data_uri'];
        } elseif ($settings?->show_logo && strcasecmp($institutionName, 'St. Ferdinand College') === 0) {
            $institutionLogoPath = public_path('images/company-logo/sfclogo.png');
            if (is_file($institutionLogoPath) && is_readable($institutionLogoPath)) {
                $contents = @file_get_contents($institutionLogoPath);
                if (is_string($contents) && $contents !== '' && function_exists('getimagesizefromstring')) {
                    $image = @getimagesizefromstring($contents);
                    if (strtolower((string) ($image['mime'] ?? '')) === 'image/png') {
                        $logo = 'data:image/png;base64,' . base64_encode($contents);
                    }
                }
            }
        }
        $last = DB::table('leave_monetization_applications as a')
            ->join('leave_monetization_payables as o','o.application_id','=','a.id')
            ->leftJoin('leave_monetization_payments as p','p.payable_id','=','o.id')
            ->where('a.employee_id',$employee->id)->where('a.bucket',$application->bucket)
            ->where('a.id','<',$application->id)->whereIn('a.status',['posted','paid'])
            ->orderByDesc('o.posted_at')->first(['o.posted_at','p.payment_date']);
        $completed = [];
        foreach ($actions as $action) {
            if (in_array($action->action, ['complete', 'confirmed', 'posted', 'settled'], true)) {
                $completed[$action->stage] = ['name' => $action->actor_name,
                    'position' => $action->actor_position,
                    'date' => CarbonImmutable::parse($action->acted_at)->timezone(config('app.timezone'))->format('F j, Y')];
            }
        }
        return view($application->bucket === 'vl'
            ? 'pages.employee_page.filling.leave.monetization_vl_form'
            : 'pages.employee_page.filling.leave.monetization_sl_form', [
                'application' => $application, 'employee' => $employee, 'settings' => $settings,
                'snapshot' => $snapshot, 'actions' => $actions, 'completed' => $completed,
                'payable' => $payable, 'payment' => $payment, 'taxResult' => $taxResult,
                'payrollPayment' => $payrollPayment, 'payrollAllocations' => $payrollAllocations,
                'payrollPeriodLabel' => MonetizationPayrollDisplay::periodLabel(
                    $payable?->payroll_year === null ? null : (int) $payable->payroll_year,
                    $payable?->payroll_month === null ? null : (int) $payable->payroll_month,
                    $payable?->payroll_cutoff === null ? null : (int) $payable->payroll_cutoff,
                ),
                'lastClaim' => $last ? CarbonImmutable::parse($last->payment_date ?: $last->posted_at)
                    ->timezone(config('app.timezone'))->format('F j, Y') : '',
                'logo' => $logo,
                'isEstimate' => !$application->approved_at,
            ]);
    }
}
