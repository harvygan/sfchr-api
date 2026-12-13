<?php

declare(strict_types=1);

namespace Tests\Unit\EmployeePortal;

use App\Models\CashAdvance;
use App\Models\CompanyLoanRequest;
use App\Models\EmployeeRetentionRequest;
use App\Models\EmployeeRetentionWithdrawalRequest;
use App\Models\GovernmentLoan;
use App\Models\LeaveFile;
use App\Models\OBTime;
use App\Models\Ovtimereq;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Tests\TestCase;

final class EmployeeFilingBranchSnapshotContractTest extends TestCase
{
    public function test_employee_filing_models_expose_the_branch_at_filing_relation(): void
    {
        foreach ([
            LeaveFile::class,
            OBTime::class,
            Ovtimereq::class,
            CashAdvance::class,
            CompanyLoanRequest::class,
            GovernmentLoan::class,
            EmployeeRetentionRequest::class,
            EmployeeRetentionWithdrawalRequest::class,
        ] as $modelClass) {
            $model = new $modelClass();

            self::assertContains('branch_id_at_filing', $model->getFillable());
            self::assertSame('integer', $model->getCasts()['branch_id_at_filing'] ?? null);

            $relation = $model->branchAtFiling();

            self::assertInstanceOf(BelongsTo::class, $relation);
            self::assertSame('branch_id_at_filing', $relation->getForeignKeyName());
        }
    }
}
