<?php

declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

class DtrLatePostCoverageContractTest extends TestCase
{
    public function test_posted_late_status_is_scoped_to_the_selected_coverage_dates(): void
    {
        $controller = $this->source('app/Http/Controllers/Pages/Transactions/DailyTimeRecord/DtrRecordController.php');

        self::assertGreaterThanOrEqual(3, substr_count($controller, "->whereDate('basedatefr',"));
        self::assertGreaterThanOrEqual(3, substr_count($controller, "->whereDate('basedateto',"));
        self::assertStringContainsString("'basedatefr' => \$basefrom", $controller);
        self::assertStringContainsString("'basedateto' => \$baseto", $controller);
    }

    public function test_history_requests_and_deletes_include_the_active_coverage(): void
    {
        $script = $this->source('public/js/transaction/daily_time_record/dtr_record.js');

        self::assertStringContainsString('base_from: f.base_from', $script);
        self::assertStringContainsString('base_to: f.base_to', $script);
        self::assertStringContainsString('function deleteLatePosted(dtrid, recmon, recyr, rtype, crtype, baseFrom, baseTo, batchFingerprint)', $script);
        self::assertStringContainsString('base_from: baseFrom', $script);
        self::assertStringContainsString('base_to: baseTo', $script);
        self::assertStringContainsString('batch_fingerprint: batchFingerprint ||', $script);
        self::assertStringContainsString('deleteForSalaryPost', $this->source('app/Services/DTR/DtrMinuteAllocationService.php'));
        self::assertStringContainsString('deleteForLeaveSourcePosts', $this->source('app/Services/DTR/DtrMinuteAllocationService.php'));
        self::assertStringNotContainsString('<th width="110">Status</th>', $script);
        self::assertStringNotContainsString("escapeHtml(r.status ?? 'active')", $script);
    }

    public function test_migration_preserves_existing_salary_posts_and_backfills_their_coverage(): void
    {
        $migration = $this->source('database/migrations/2026_08_19_000010_add_coverage_dates_to_late_record_posts.php');

        self::assertStringContainsString("\$table->date('basedatefr')->nullable()", $migration);
        self::assertStringContainsString("\$table->date('basedateto')->nullable()", $migration);
        self::assertStringContainsString("DB::table('emlatededuc')", $migration);
        self::assertStringContainsString("DB::table('laterecordpost')->where('id', \$post->id)->update", $migration);
    }

    public function test_live_leave_post_paths_keep_the_legacy_leave_balance_boundary(): void
    {
        foreach ([
            'app/Http/Controllers/Pages/Transactions/DailyTimeRecord/DtrRecordController.php' => 'resolveLegacyLeaveBalancesForDtrRecord',
            'app/Http/Controllers/Pages/Transactions/DailyTimeRecord/DtrLateRecordController.php' => 'resolveLegacyLeaveBalances',
        ] as $path => $legacyResolver) {
            $controller = $this->source($path);
            self::assertStringContainsString($legacyResolver, $controller);
            self::assertStringContainsString("'sl_remaining'", $controller);
            self::assertStringContainsString("'vl_remaining'", $controller);
            self::assertStringContainsString('postLeaveCreditMode', $controller);
            self::assertStringContainsString('DtrLeaveCreditConversionService', $controller);
        }
    }

    public function test_dtr_record_leave_post_transaction_uses_variables_captured_by_its_closure(): void
    {
        $controller = $this->source('app/Http/Controllers/Pages/Transactions/DailyTimeRecord/DtrRecordController.php');

        self::assertStringContainsString("'emid' => (string) \$employee->dtrid", $controller);
        self::assertStringContainsString("'emdtrid' => (string) \$employee->dtrid", $controller);
        self::assertStringContainsString("'postdate' => \$validated['post_date']", $controller);
        self::assertStringNotContainsString("'emid' => (string) \$lockedEmployee->dtrid", $controller);
        self::assertStringNotContainsString("'postdate' => \$postDate->toDateString()", $controller);
    }

    public function test_leave_credit_late_post_modal_presents_sil_only_for_sil_aware_years(): void
    {
        $controller = $this->source('app/Http/Controllers/Pages/Transactions/DailyTimeRecord/DtrLateRecordController.php');
        $view = $this->source('resources/views/pages/transaction/daily_time_record/late_record.blade.php');
        $script = $this->source('public/js/transaction/daily_time_record/late_record.js');

        foreach (["'remaining_vl'", "'remaining_sl'", "'remaining_sil'", "'available_vl'", "'available_sl'", "'available_sil'"] as $field) {
            self::assertStringContainsString($field, $controller);
        }
        foreach (['lateLeaveCreditBalances', 'lateLeaveCreditVlRemaining', 'lateLeaveCreditVlAvailable', 'lateLeaveCreditSlRemaining', 'lateLeaveCreditSlAvailable', 'lateLeaveCreditSilBalance', 'lateLeaveCreditSilRemaining', 'lateLeaveCreditSilAvailable'] as $id) {
            self::assertStringNotContainsString('id="'.$id.'"', $view);
        }
        self::assertStringContainsString('Total Available Leave Credit', $view);
        self::assertStringNotContainsString('Available VL', $view);
        self::assertStringNotContainsString('Available SL', $view);
        self::assertStringNotContainsString('Available SIL', $view);
        self::assertStringContainsString("optionBucket === 'sil'", $script);
        self::assertStringContainsString('eligibleBuckets.includes(optionBucket)', $script);
    }

    public function test_leave_credit_modal_uses_schedule_and_frozen_snapshot_policy_context(): void
    {
        $controller = $this->source('app/Http/Controllers/Pages/Transactions/DailyTimeRecord/DtrLateRecordController.php');
        $view = $this->source('resources/views/pages/transaction/daily_time_record/late_record.blade.php');
        $script = $this->source('public/js/transaction/daily_time_record/late_record.js');

        foreach ([
            "'scheduled_workday_minutes'",
            "'preview_leave_units'",
            "'dtr_leave_credit_conversion_bucket'",
            "'dtr_leave_credit_conversion_enabled'",
        ] as $field) {
            self::assertStringContainsString($field, $controller);
        }
        foreach ([
            'Posting Method',
            'Leave Credit',
            'Automatic source order',
            'Scheduled workday minutes',
            'Leave Credit units',
            'Total Available Leave Credit',
            'lateLeavePolicySummary',
        ] as $label) {
            self::assertStringContainsString($label, $view);
        }
        self::assertStringContainsString('updateLateLeaveCreditPreview', $script);
        self::assertStringContainsString('eligibleBuckets', $controller);
        self::assertStringContainsString('eligibleBuckets', $script);
        self::assertStringNotContainsString('lateLeaveCreditBalances', $view);
        self::assertStringContainsString("bucket: ''", $script);
        self::assertStringContainsString("bucket: trim((string) (\$validated['bucket'] ?? '')) !== ''", $controller);
        $allocator = $this->source('app/Services/DTR/DtrMinuteAllocationService.php');
        self::assertStringContainsString('?string $bucket', $allocator);
        self::assertStringContainsString('pooledBucketOrder($balance, $eligibleBuckets)', $allocator);
        self::assertStringNotContainsString('lateLeaveLegacyConversionTable', $view);
        self::assertStringNotContainsString('SL Post', $view);
        self::assertStringNotContainsString('VL Post', $view);
        self::assertStringNotContainsString('lateLeaveLegacyConversionTable', $script);
        self::assertStringContainsString('$this->leaveCreditConversions->scheduledWorkdayMinutes', $controller);
        self::assertStringContainsString('minutesToUnits(max(0, $leaveSourceMinutes), $scheduledWorkdayMinutes)', $controller);
        self::assertStringContainsString('DtrLeaveCreditSourceService', $controller);
        self::assertStringContainsString("'dtr_record_id'", $controller);
        self::assertStringNotContainsString("Carbon::today()->toDateString()", $controller);
    }

    public function test_dtr_record_view_contract_supplies_period_values_used_by_the_leave_credit_footer(): void
    {
        $controller = $this->source('app/Http/Controllers/Pages/Transactions/DailyTimeRecord/DtrRecordController.php');
        $view = $this->source('resources/views/pages/transaction/daily_time_record/dtr_record.blade.php');

        self::assertStringContainsString("'months'", $controller);
        self::assertStringContainsString("'curM'", $controller);
        self::assertStringContainsString("'curY'", $controller);
        self::assertStringContainsString("compact('months', 'curM', 'curY')", $controller);
        self::assertStringContainsString('@foreach($months as $k => $v)', $view);
        self::assertStringContainsString('@for($y = $curY; $y >= 2015; $y--)', $view);
        self::assertStringContainsString('id="lateLeavePostMonth"', $view);
        self::assertStringContainsString('id="lateLeavePostYear"', $view);
        self::assertStringContainsString('id="lateLeavePostCoverageType"', $view);
        self::assertStringContainsString('id="lateLeavePostCutoff"', $view);
        self::assertStringContainsString('<option value="weekly">Weekly</option>', $view);
        self::assertStringContainsString('Payroll Posting Period', $view);
        self::assertStringContainsString('Payroll month', $view);
        self::assertStringContainsString('Payroll year', $view);
        self::assertStringContainsString('Payroll period', $view);
        self::assertStringNotContainsString('id="lateLeavePostPeriodSummary"', $view);
        self::assertStringContainsString('syncLateLeavePostCoverageType', $this->source('public/js/transaction/daily_time_record/dtr_record.js'));
        self::assertStringContainsString("window.bootstrap.Tab.getOrCreateInstance(salaryTab).show()", $this->source('public/js/transaction/daily_time_record/dtr_record.js'));
    }

    public function test_active_dtr_record_leave_credit_tab_renders_and_refreshes_the_server_preview_summary(): void
    {
        $controller = $this->source('app/Http/Controllers/Pages/Transactions/DailyTimeRecord/DtrRecordController.php');
        $view = $this->source('resources/views/pages/transaction/daily_time_record/dtr_record.blade.php');
        $script = $this->source('public/js/transaction/daily_time_record/dtr_record.js');

        foreach ([
            'Total Available Leave Credit',
            'Minutes to Convert',
            'Leave Credit to Use',
            'Remaining After Posting',
            'Uncovered Minutes',
        ] as $label) {
            self::assertStringContainsString($label, $view);
        }
        foreach ([
            'lateLeaveAvailableBefore',
            'lateLeaveMinutesPreview',
            'lateLeaveCreditToUse',
            'lateLeaveRemainingAfter',
            'lateLeaveUncoveredMinutes',
        ] as $id) {
            self::assertStringContainsString('id="'.$id.'"', $view);
            self::assertStringContainsString('#'.$id, $script);
        }
        self::assertStringContainsString("'preview' => \$leaveCreditPreview", $controller);
        self::assertStringContainsString('preview_minutes: requested', $script);
        self::assertStringContainsString('renderLateLeavePreview', $script);
        self::assertStringContainsString('total_available_leave_credit', $this->source('app/Services/DTR/DtrMinuteAllocationService.php'));
        self::assertStringContainsString('leave_credit_to_use', $this->source('app/Services/DTR/DtrMinuteAllocationService.php'));
        self::assertStringContainsString('remaining_after_posting', $this->source('app/Services/DTR/DtrMinuteAllocationService.php'));
        self::assertStringContainsString("Boolean(data.can_post)", $script);
    }

    public function test_leave_credit_source_date_is_display_only_and_exact_source_identity_drives_posting(): void
    {
        $dtrView = $this->source('resources/views/pages/transaction/daily_time_record/dtr_record.blade.php');
        $lateView = $this->source('resources/views/pages/transaction/daily_time_record/late_record.blade.php');
        $dtrScript = $this->source('public/js/transaction/daily_time_record/dtr_record.js');
        $lateScript = $this->source('public/js/transaction/daily_time_record/late_record.js');

        self::assertStringNotContainsString('id="lateLeaveSourceDate"', $dtrView);
        self::assertStringContainsString('id="lateLeaveSourceDate"', $lateView);

        foreach ([$lateView] as $view) {
            self::assertStringContainsString('aria-readonly="true"', $view);
            self::assertStringNotContainsString('name="source_date"', $view);
        }

        foreach ([$dtrScript, $lateScript] as $script) {
            self::assertStringContainsString('dtr_record_id', $script);
            self::assertTrue(
                str_contains($script, 'openLateSourcePicker') || str_contains($script, 'openDtrSourcePicker')
            );
            self::assertStringNotContainsString('source_date:', $script);
        }
    }

    public function test_no_schedule_state_is_explained_and_cannot_be_posted_from_the_ui(): void
    {
        $dtrScript = $this->source('public/js/transaction/daily_time_record/dtr_record.js');
        $lateScript = $this->source('public/js/transaction/daily_time_record/late_record.js');

        self::assertStringContainsString(
            'no authoritative scheduled workday exists for this DTR source date',
            $lateScript
        );
        self::assertStringContainsString('scheduled <= 0 || units <= 0', $lateScript);

        self::assertStringContainsString('Leave Credit conversion is not enabled for this employee policy.', $dtrScript);
        self::assertStringContainsString('The preview uses server-verified balances. Posting checks the balance again before saving.', $dtrScript);
        self::assertStringContainsString("'uncovered_minutes' =>", $this->source('app/Services/DTR/DtrMinuteAllocationService.php'));
    }

    public function test_minute_allocation_status_and_grouped_history_contract_are_shared_by_both_pages(): void
    {
        $service = $this->source('app/Services/DTR/DtrMinuteAllocationService.php');
        $dtrController = $this->source('app/Http/Controllers/Pages/Transactions/DailyTimeRecord/DtrRecordController.php');
        $lateController = $this->source('app/Http/Controllers/Pages/Transactions/DailyTimeRecord/DtrLateRecordController.php');
        $dtrScript = $this->source('public/js/transaction/daily_time_record/dtr_record.js');
        $lateScript = $this->source('public/js/transaction/daily_time_record/late_record.js');

        foreach ([$service, $dtrController, $lateController] as $source) {
            self::assertStringContainsString('allocation_status', $source);
            self::assertStringContainsString('remaining_unallocated_minutes', $source);
        }

        self::assertStringContainsString("'fully_allocated'", $service);
        self::assertStringContainsString("'partially_posted'", $service);
        self::assertStringContainsString('allocationHistory', $service);
        self::assertStringContainsString('whereNotIn', $dtrController);
        self::assertStringContainsString('whereNotIn', $lateController);
        self::assertStringContainsString("'latePostHistory',", $dtrController);
        self::assertStringContainsString("if (\$dtrid === '')", $dtrController);
        self::assertStringContainsString('Allocated Minutes', $dtrScript);
        self::assertStringContainsString('allocated_minutes', $lateScript);
        self::assertStringContainsString('source_breakdown', $dtrScript);
        self::assertStringContainsString('source_breakdown', $lateScript);
        self::assertStringContainsString('batch_fingerprint', $dtrScript);
        self::assertStringContainsString('batch_fingerprint', $lateScript);
        self::assertStringContainsString('leave_allocation_breakdown', $dtrController);
        self::assertStringContainsString('allocation_status', $dtrScript);
        self::assertStringNotContainsString('Post this DTR incident to Leave Credit', $dtrScript);
        self::assertStringContainsString('function openLatePostedList(dtrid, name)', $dtrScript);
        self::assertStringContainsString('if (!PERMISSIONS.view)', $dtrScript);
        self::assertStringContainsString('selected base-date frame', $dtrScript);
    }

    public function test_main_rows_use_ot_style_late_posting_actions(): void
    {
        $script = $this->source('public/js/transaction/daily_time_record/dtr_record.js');
        $view = $this->source('resources/views/pages/transaction/daily_time_record/dtr_record.blade.php');
        $lateScript = $this->source('public/js/transaction/daily_time_record/late_record.js');

        self::assertStringContainsString('postedLateCount > 0', $script);
        self::assertStringContainsString('openLatePostedList', $script);
        self::assertStringContainsString('Post late as salary', $script);
        self::assertStringContainsString('remainingLateMinutes > 0', $script);
        self::assertStringContainsString('partially-posted', $view);
        self::assertStringContainsString('allocation-posted-partial', $lateScript);
        self::assertStringContainsString('remaining_unallocated_minutes', $lateScript);
    }

    public function test_dtr_leave_credit_report_keeps_legacy_sil_zero_and_renders_normalized_sil(): void
    {
        $controller = $this->source('app/Http/Controllers/Pages/Report/DtrPost/DtrPostLeaveCreditController.php');
        $view = $this->source('resources/views/pages/report/DTRPost/LeaveCredit.blade.php');
        $script = $this->source('public/js/report/DTRPost/LeaveCredit.js');

        self::assertStringContainsString("'sil_leave'      => 0.0", $controller);
        self::assertStringContainsString("conversion.bucket = 'sil'", $controller);
        self::assertStringContainsString("fputcsv(\$file, ['Employee Name', 'Sick Leave', 'Vacation Leave', 'SIL'])", $controller);
        self::assertStringContainsString('Service Incentive Leave', $view);
        self::assertStringContainsString('targets: [2, 3, 4]', $script);
        self::assertStringContainsString('row.sil_leave', $script);
        self::assertStringContainsString('const sumSIL = sumCol(4);', $script);
    }

    public function test_salary_history_exposes_mode_and_does_not_render_null_bucket_as_mixed(): void
    {
        $service = $this->source('app/Services/DTR/DtrMinuteAllocationService.php');
        $dtrController = $this->source('app/Http/Controllers/Pages/Transactions/DailyTimeRecord/DtrRecordController.php');
        $lateController = $this->source('app/Http/Controllers/Pages/Transactions/DailyTimeRecord/DtrLateRecordController.php');
        $dtrScript = $this->source('public/js/transaction/daily_time_record/dtr_record.js');
        $lateScript = $this->source('public/js/transaction/daily_time_record/late_record.js');
        $lateView = $this->source('resources/views/pages/transaction/daily_time_record/late_record.blade.php');

        self::assertStringContainsString("\$allocationMode === 'salary'", $service);
        self::assertStringContainsString("'allocation_mode' => \$row['allocation_mode']", $dtrController);
        self::assertStringContainsString("'allocation_mode' => \$row['allocation_mode']", $lateController);
        foreach ([$dtrScript, $lateScript] as $script) {
            self::assertStringContainsString('const allocationMode', $script);
            self::assertStringContainsString("allocationMode === 'Salary'", $script);
            self::assertStringContainsString("const bucket = r.bucket ? String(r.bucket).toUpperCase() : '—'", $script);
            self::assertStringContainsString("const leaveUnits = allocationMode === 'Salary'", $script);
            self::assertStringContainsString('Mode', $script);
        }
        self::assertStringContainsString('<th width="120">Mode</th>', $lateView);
    }

    public function test_aggregate_salary_passes_the_posting_period_to_the_minute_ledger(): void
    {
        foreach ([
            'app/Http/Controllers/Pages/Transactions/DailyTimeRecord/DtrRecordController.php',
            'app/Http/Controllers/Pages/Transactions/DailyTimeRecord/DtrLateRecordController.php',
        ] as $path) {
            $source = $this->source($path);
            self::assertStringContainsString('creditYear: (int) $postYear', $source);
            self::assertStringContainsString('creditMonth: (int) $postMonth', $source);
            self::assertStringContainsString('creditCutoff: $postCutoff', $source);
        }
    }

    public function test_legacy_dtr_posting_accepts_weekly_post_periods(): void
    {
        $lateController = $this->source('app/Http/Controllers/Pages/Transactions/DailyTimeRecord/DtrLateRecordController.php');
        $overtimeController = $this->source('app/Http/Controllers/Pages/Transactions/DailyTimeRecord/DtrOvertimeController.php');
        $lateView = $this->source('resources/views/pages/transaction/daily_time_record/late_record.blade.php');
        $overtimeView = $this->source('resources/views/pages/transaction/daily_time_record/overtime_record.blade.php');

        foreach (['1st Week', '2nd Week', '3rd Week', '4th Week', '5th Week'] as $label) {
            self::assertStringContainsString($label, $lateView);
            self::assertStringContainsString($label, $overtimeView);
        }

        self::assertStringContainsString("'post_cutoff' => ['required', 'string', 'in:1,2,3,4,5,6,7,8,15,30,1530']", $lateController);
        self::assertStringContainsString("'post_cutoff'  => ['required', 'string', 'in:15,30,1530,1,2,3,4,5,6,7,8']", $overtimeController);
    }

    private function source(string $relativePath): string
    {
        $source = file_get_contents(dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relativePath));

        self::assertIsString($source);

        return $source;
    }
}
