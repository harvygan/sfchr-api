<?php

declare(strict_types=1);

namespace App\ValueObjects\Payroll;

use App\Models\PayrollDeductionArrear;
use InvalidArgumentException;

final readonly class PayrollDeductionArrearSource
{
    public function __construct(
        public string $sourceType,
        public ?int $retentionScheduleId = null,
        public ?int $accountChargeId = null,
        public ?int $accountChargeScheduleId = null,
        public ?int $governmentLoanId = null,
        public ?int $governmentLoanScheduleId = null,
    ) {
        if ($sourceType === PayrollDeductionArrear::SOURCE_RETENTION) {
            if (! $retentionScheduleId || $accountChargeId || $accountChargeScheduleId || $governmentLoanId || $governmentLoanScheduleId) {
                throw new InvalidArgumentException('Retention arrears require only a retention schedule reference.');
            }

            return;
        }

        if (in_array($sourceType, [PayrollDeductionArrear::SOURCE_CASH_ADVANCE, PayrollDeductionArrear::SOURCE_COMPANY_LOAN], true)) {
            if (! $accountChargeId || $retentionScheduleId || $governmentLoanId || $governmentLoanScheduleId) {
                throw new InvalidArgumentException('Cash Advance and Company Loan arrears require an account charge reference.');
            }

            return;
        }

        if ($sourceType === PayrollDeductionArrear::SOURCE_GENERAL_CHARGE) {
            if (! $accountChargeId || ! $accountChargeScheduleId || $retentionScheduleId || $governmentLoanId || $governmentLoanScheduleId) {
                throw new InvalidArgumentException('General Charge arrears require only an account charge and schedule reference.');
            }

            return;
        }

        if ($sourceType === PayrollDeductionArrear::SOURCE_GOVERNMENT_LOAN) {
            if (! $governmentLoanId || ! $governmentLoanScheduleId || $retentionScheduleId || $accountChargeId || $accountChargeScheduleId) {
                throw new InvalidArgumentException('Government Loan arrears require only loan and schedule references.');
            }

            return;
        }

        throw new InvalidArgumentException('Unsupported payroll deduction arrears source type.');
    }
}
