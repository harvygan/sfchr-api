<?php

declare(strict_types=1);

namespace Tests\Unit\Report;

use App\Http\Controllers\Pages\Report\PayslipController;
use ReflectionClass;
use ReflectionMethod;
use Tests\TestCase;

class PayslipDataMappingContractTest extends TestCase
{
    public function test_payslip_outputs_preserve_sss_and_attendance_values_under_their_current_contracts(): void
    {
        $controller = file_get_contents(app_path('Http/Controllers/Pages/Report/PayslipController.php'));
        $print = file_get_contents(resource_path('views/pages/report/payslip_print.blade.php'));
        $export = file_get_contents(resource_path('views/pages/report/payslip_export.blade.php'));

        self::assertIsString($controller);
        self::assertIsString($print);
        self::assertIsString($export);

        self::assertStringContainsString("['sss contribution', 'sss contri']", $controller);
        self::assertStringContainsString("['sss contribution', 'sss contri']", $export);
        self::assertStringContainsString("['cash advance', 'vale', 'bale']", $controller);
        self::assertStringContainsString("['cash advance', 'vale', 'bale']", $export);
        self::assertStringContainsString("str_contains(\$label, 'sss')", $print);
        self::assertStringContainsString("\$line('SSS, Philhealth, Pagibig Contributions', \$governmentContributions)", $print);

        foreach (['days_worked', 'leave_used', 'regular_overtime_hours', 'rest_day_overtime_hours', 'night_shift_hours', 'night_shift_overtime_hours'] as $key) {
            self::assertStringContainsString("'{$key}' =>", $controller);
            self::assertStringContainsString("\$attendance['{$key}']", $print);
        }

        foreach (['days_worked', 'leave_used', 'overtime_per_hour', 'rest_day_overtime_per_hour', 'night_shift_hours', 'night_shift_overtime_hours'] as $key) {
            self::assertStringContainsString("['attendance']['{$key}']", $export);
        }
    }

    public function test_redesigned_print_renders_representative_sss_attendance_and_totals(): void
    {
        $html = view('pages.report.payslip_print', [
            'title' => 'Payslip Test',
            'settings' => [
                'show_logo' => false,
                'company_name' => 'A&D GROUP INCORPORATED',
                'company_address' => 'Buenavista, Santiago City',
                'support_email' => 'hrsupport@adgi.ph',
                'prepared_by_name' => 'Payroll Tester',
                'prepared_by_position' => 'Payroll',
            ],
            'slips' => [[
                'employee_name' => 'TEST EMPLOYEE',
                'employee_no' => 'TEST-001',
                'department_name' => 'TEST DEPARTMENT',
                'position_name' => 'TEST POSITION',
                'daily_rate' => 500,
                'monthly_salary' => 11000,
                'print_period' => 'August 11, 2026 - August 25, 2026',
                'earnings' => [
                    ['label' => 'Basic Salary', 'amount' => 1000],
                ],
                'deductions' => [
                    ['label' => 'SSS Contri', 'amount' => 275],
                ],
                'attendance' => [
                    'days_worked' => 10,
                    'leave_used' => 1,
                    'regular_overtime_hours' => 2.5,
                    'rest_day_overtime_hours' => 1.25,
                    'night_shift_hours' => 4,
                    'night_shift_overtime_hours' => 0.75,
                    'late_minutes' => 30,
                    'undertime_minutes' => 30,
                ],
                'earnings_total' => 1000,
                'deductions_total' => 275,
                'net_amount' => 725,
            ]],
        ])->render();

        self::assertStringContainsString('TEST EMPLOYEE', $html);
        self::assertMatchesRegularExpression('/Days Worked.*10\.00/s', $html);
        self::assertMatchesRegularExpression('/Paid Leave.*1\.00/s', $html);
        self::assertMatchesRegularExpression('/Regular Overtime.*2\.50/s', $html);
        self::assertMatchesRegularExpression('/Rest Day Overtime.*1\.25/s', $html);
        self::assertMatchesRegularExpression('/Night Shift Overtime.*0\.75/s', $html);
        self::assertMatchesRegularExpression('/Hours Covered.*4\.00/s', $html);
        self::assertMatchesRegularExpression('/Lates\/Undertime.*1\.00/s', $html);
        self::assertMatchesRegularExpression('/SSS, Philhealth, Pagibig Contributions.*275\.00/s', $html);
        self::assertMatchesRegularExpression('/TOTAL GROSS PAY.*1,000\.00/s', $html);
        self::assertMatchesRegularExpression('/TOTAL DEDUCTIONS.*275\.00/s', $html);
        self::assertMatchesRegularExpression('/NET PAY.*725\.00/s', $html);
    }

    public function test_attendance_metrics_use_final_dtr_leave_and_configured_overtime_rates(): void
    {
        $controller = file_get_contents(app_path('Http/Controllers/Pages/Report/PayslipController.php'));

        self::assertIsString($controller);
        self::assertStringContainsString('->backedByFinalDtr()', $controller);
        self::assertStringContainsString('$this->attendanceCalculator->daysWorked($evaluationRows)', $controller);
        self::assertStringContainsString("->whereBetween('dateeffect', [\$dateFrom, \$dateTo])", $controller);
        self::assertStringContainsString("'overtime_per_hour' => \$this->benefitHourlyRate(\$hourlyRate, ['R-OT'])", $controller);
        self::assertStringContainsString("'rest_day_overtime_per_hour' => \$this->benefitHourlyRate(\$hourlyRate, ['RD-OT'])", $controller);
    }

    public function test_print_and_export_keep_cash_advance_and_retention_separate(): void
    {
        $slip = [
            'employee_name' => 'TEST EMPLOYEE', 'employee_no' => 'TEST-002',
            'department_name' => 'TEST', 'position_name' => 'TEST',
            'print_period' => 'August 12, 2026 - August 27, 2026',
            'pay_out_period' => 'August 2026', 'cutoff_period' => '30th Cutoff',
            'monthly_salary' => 10000, 'semi_monthly_salary' => 5000, 'daily_rate' => 500,
            'earnings' => [['label' => 'Basic Salary', 'amount' => 10000]],
            'deductions' => [
                ['label' => 'Retention / Employee Savings', 'amount' => 200],
                ['label' => 'Cash Advance/Bale Deduction', 'amount' => 1000],
            ],
            'attendance' => [], 'earnings_total' => 10000,
            'deductions_total' => 1200, 'net_amount' => 8800,
        ];

        $print = view('pages.report.payslip_print', ['slips' => [$slip], 'settings' => ['show_logo' => false]])->render();
        self::assertMatchesRegularExpression('/Cash Advance.*1,000\.00/s', $print);
        self::assertMatchesRegularExpression('/Retention.*200\.00/s', $print);
        self::assertMatchesRegularExpression('/TOTAL DEDUCTIONS.*1,200\.00/s', $print);
        self::assertMatchesRegularExpression('/NET PAY.*8,800\.00/s', $print);

        $export = view('pages.report.payslip_export', ['slips' => [$slip], 'settings' => ['show_logo' => false]])->render();
        self::assertMatchesRegularExpression('/Cash Advance \/ Vale.*1,000\.00/s', $export);
        self::assertMatchesRegularExpression('/Retention.*200\.00/s', $export);
        self::assertMatchesRegularExpression('/Total Deductions.*1,200\.00/s', $export);
    }

    public function test_government_loans_use_descriptive_labels_and_remain_distinct_from_contributions(): void
    {
        $controller = file_get_contents(app_path('Http/Controllers/Pages/Report/PayslipController.php'));
        self::assertStringContainsString("'pr.government_loan_id'", $controller);
        self::assertStringContainsString("'Government Loan'", $controller);
        self::assertStringContainsString("'ga.code as agency_code'", $controller);
        self::assertStringContainsString("'gt.name as loan_type'", $controller);

        $slip = [
            'employee_name' => 'TEST EMPLOYEE', 'employee_no' => 'TEST-GL-001',
            'department_name' => 'TEST', 'position_name' => 'TEST',
            'print_period' => 'August 12, 2026 - August 27, 2026',
            'pay_out_period' => 'August 2026', 'cutoff_period' => '30th Cutoff',
            'monthly_salary' => 10000, 'semi_monthly_salary' => 5000, 'daily_rate' => 500,
            'earnings' => [['label' => 'Basic Salary', 'amount' => 1500]],
            'deductions' => [
                ['label' => 'SSS Contri', 'amount' => 250],
                ['label' => 'SSS Salary Loan', 'amount' => 500],
                ['label' => 'Pag-IBIG Multi-Purpose Loan', 'amount' => 300],
                ['label' => 'Cash Advance/Bale Deduction', 'amount' => 200],
                ['label' => 'Retention / Employee Savings', 'amount' => 100],
            ],
            'attendance' => [], 'earnings_total' => 1500,
            'deductions_total' => 1350, 'net_amount' => 150,
        ];

        $print = view('pages.report.payslip_print', ['slips' => [$slip], 'settings' => ['show_logo' => false]])->render();
        self::assertMatchesRegularExpression('/Government Loans.*800\.00/s', $print);
        self::assertMatchesRegularExpression('/TOTAL DEDUCTIONS.*1,350\.00/s', $print);

        $export = view('pages.report.payslip_export', ['slips' => [$slip], 'settings' => ['show_logo' => false]])->render();
        self::assertMatchesRegularExpression('/SSS Salary Loan.*500\.00/s', $export);
        self::assertMatchesRegularExpression('/Pag-IBIG Multi-Purpose Loan.*300\.00/s', $export);
        self::assertDoesNotMatchRegularExpression('/PAGIBIG Contribution(?:(?!<\/tr>).)*300\.00/s', $export);
    }

    public function test_sss_contri_release_label_resolves_to_the_payslip_amount(): void
    {
        $controller = (new ReflectionClass(PayslipController::class))->newInstanceWithoutConstructor();
        $method = new ReflectionMethod($controller, 'amountForPayslipLines');

        $amount = $method->invoke($controller, [
            ['label' => 'SSS Contri', 'amount' => 275.00],
        ], ['sss contribution', 'sss contri']);

        self::assertSame(275.0, $amount);
    }
}
