<?php

declare(strict_types=1);

namespace App\Services\Leave;

use App\Models\LeaveFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Keep adopted submissions out of legacy Leave print and edit paths. */
final class LeaveFilingLegacyGuard
{
    public function assertLegacy(LeaveFile $leave): void
    {
        abort_if(
            Schema::hasTable('leave_filing_submissions')
                && DB::table('leave_filing_submissions')->where('leavefile_id', $leave->id)->exists(),
            422,
            'This request uses the new leave filing workflow. Use its adopted Leave form instead.'
        );
    }
}
