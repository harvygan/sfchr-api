<?php

declare(strict_types=1);

namespace App\Services\Leave;

use App\Models\EmployeeModel;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

/** Manual, idempotent processor. New authorities have no production activation path in Package 2. */
final class LeaveCreditEntitlementProcessor
{
    public function __construct(private readonly LeaveCreditEntitlementCalculator $calculator)
    {
    }

    public function preview(int $employeeId, int $year, string $through, array $buckets = ['vl', 'sl', 'sil', 'birthday']): array
    {
        $asOf = $this->strictDate($through);
        $employee = EmployeeModel::query()->with('eminfo')->findOrFail($employeeId);
        $authority = $this->authority($employeeId, $year);
        if (!$authority) return ['status' => 'blocked', 'blocking_codes' => ['new_entitlement_authority_unavailable'], 'awards' => []];
        if (!$this->readableAuthority($authority)) {
            return ['status' => 'blocked', 'blocking_codes' => ['new_entitlement_processing_not_activated'], 'awards' => []];
        }
        $currentAuthority = app(LeaveCreditReconciliationService::class)->current($employeeId, $year);
        if (!$currentAuthority || (int) $currentAuthority->id !== (int) $authority->authority_revision_id) {
            return ['status' => 'blocked', 'blocking_codes' => ['frozen_employee_year_authority_changed'], 'awards' => []];
        }
        $rules = json_decode((string) $authority->frozen_rules, true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($rules) || !isset($rules['buckets'])) throw new RuntimeException('Frozen entitlement rules are invalid.');
        if (!hash_equals((string) $authority->rule_fingerprint, hash('sha256', json_encode($rules, JSON_THROW_ON_ERROR)))) {
            throw new RuntimeException('Frozen entitlement fingerprint is invalid.');
        }
        $existing = DB::table('leave_credit_entitlement_events')->where('employee_id', $employeeId)->get()->keyBy('entitlement_key');
        $awards = [];
        $blocking = [];
        $nextDates = [];
        $silMilestone = null;
        $birthdayExpiry = null;
        $notEligible = false;
        $facts = ['hire_date' => $employee->entrydate ? substr((string) $employee->entrydate, 0, 10) : null,
            'eligible_from' => $rules['facts']['eligible_from'] ?? null, 'eligible_until' => $rules['facts']['eligible_until'] ?? null,
            'eligible_intervals' => $rules['facts']['eligible_intervals'] ?? null];
        $commencement = $rules['facts']['effective_from'] ?? null;
        if (is_string($commencement) && $commencement !== ''
            && (!isset($facts['eligible_from']) || $facts['eligible_from'] < $commencement)) $facts['eligible_from'] = $commencement;
        if (!array_key_exists('hire_date_snapshot', $rules['facts'] ?? [])
            || $facts['hire_date'] !== ($rules['facts']['hire_date_snapshot'] ?? null)) {
            return ['status' => 'requires_review', 'blocking_codes' => ['hire_date_changed_or_unfrozen'], 'awards' => []];
        }
        if (($rules['birthday']['enabled'] ?? false) && (!array_key_exists('birth_date_snapshot', $rules['facts'] ?? [])
            || ($employee->eminfo?->bdate ? substr((string) $employee->eminfo->bdate, 0, 10) : null) !== ($rules['facts']['birth_date_snapshot'] ?? null))) {
            return ['status' => 'requires_review', 'blocking_codes' => ['birth_date_changed_or_unfrozen'], 'awards' => []];
        }
        if (($rules['facts']['coverage_verified'] ?? false) !== true) {
            return ['status' => 'blocked', 'blocking_codes' => ['historical_eligibility_unverified'], 'awards' => []];
        }
        if (($rules['facts']['legacy_transition_reviewed'] ?? false) !== true) {
            return ['status' => 'blocked', 'blocking_codes' => ['legacy_entitlement_overlap_unreviewed'], 'awards' => []];
        }
        $priorAuthority = $this->authority($employeeId, $year - 1);
        $carryBuckets = array_values(array_intersect(['vl', 'sl', 'sil'], $buckets));
        if ($priorAuthority && $this->readableAuthority($priorAuthority) && $carryBuckets !== []) {
            $priorPreview = $this->preview($employeeId, $year - 1, ($year - 1).'-12-31', $carryBuckets);
            if ($priorPreview['status'] === 'blocked' || ($priorPreview['awards'] ?? []) !== [] || ($priorPreview['blocking_codes'] ?? []) !== []) {
                $blocking['carryover'] = ['prior_year_requires_processing_or_review'];
            } else {
                $priorRules = json_decode((string) $priorAuthority->frozen_rules, true, 512, JSON_THROW_ON_ERROR);
                $priorBalance = app(LeaveCreditBalanceService::class)->calculate($employee, $year - 1, ($year - 1).'-12-31');
                foreach ($carryBuckets as $bucket) {
                    $key = "$bucket:carryover:$year";
                    $sourceHash = hash('sha256', implode('|', [(string) $priorAuthority->rule_fingerprint,
                        (string) ($priorBalance['remaining_'.$bucket.'_units'] ?? ''),
                        (string) ($priorBalance['reserved_'.$bucket.'_units'] ?? '')]));
                    if ($existing->has($key)) {
                        if ((string) $existing->get($key)->reason !== $sourceHash) $blocking[$bucket] = ['closing_balance_changed_after_rollover'];
                        continue;
                    }
                    if (($priorBalance['reserved_'.$bucket.'_units'] ?? 0) > 0) {
                        $blocking[$bucket] = ['prior_year_reservations_require_review'];
                        continue;
                    }
                    if ($this->units($rules['opening'][$bucket] ?? 0) !== 0) {
                        $blocking[$bucket] = ['opening_already_contains_carryover'];
                        continue;
                    }
                    $remaining = (int) ($priorBalance['remaining_'.$bucket.'_units'] ?? 0);
                    $mode = $priorRules['buckets'][$bucket]['carryover_mode'] ?? 'disabled';
                    if ($mode === 'pending_limit') { $blocking[$bucket] = ['closing_carryover_rule_unresolved']; continue; }
                    $amount = match ($mode) {
                        'disabled' => min(0, $remaining),
                        'unlimited' => $remaining,
                        'capped' => min(0, $remaining) + min(max(0, $remaining), $this->units($priorRules['buckets'][$bucket]['carryover_limit'] ?? 0)),
                        default => 0,
                    };
                    if ($amount !== 0) {
                        $carryover = $this->award($bucket, 'carryover', $key, (string) $year, null, "$year-01-01", $amount);
                        $carryover['source_hash'] = $sourceHash;
                        $awards[] = $carryover;
                    }
                }
            }
        }
        $enrollmentReplaced = app(AcademicEnrollmentCreditService::class)->replacedBuckets($employee, $year);
        foreach (['vl', 'sl', 'sil'] as $bucket) {
            if (!in_array($bucket, $buckets, true)) continue;
            if (isset($blocking[$bucket]) || isset($blocking['carryover'])) continue;
            if (in_array($bucket, $enrollmentReplaced, true)) continue;
            $rule = $rules['buckets'][$bucket] ?? null;
            if (!is_array($rule)) { $blocking[$bucket] = ['rule_missing']; continue; }
            if ($bucket === 'sil' && ($rule['amount_basis'] ?? '') === 'service_cumulative') {
                $baseline = DB::table('leave_credit_sil_baselines')->where('employee_id', $employeeId)
                    ->where('verification_state', 'verified')->where('verified_as_of', '<=', $through)
                    ->orderByDesc('verified_as_of')->first();
                $prior = $baseline ? $this->units($baseline->awarded_amount) : null;
                if ($prior !== null) {
                    $fixedPrior = DB::table('leave_credit_entitlement_events')->where('employee_id', $employeeId)
                        ->where('bucket', 'sil')->whereIn('event_type', ['monthly', 'annual_upfront'])
                        ->where('effective_date', '>', $baseline->verified_as_of)->exists();
                    if ($fixedPrior) { $blocking[$bucket] = ['fixed_to_cumulative_transition_requires_review']; continue; }
                    $prior += (int) DB::table('leave_credit_entitlement_events')->where('employee_id', $employeeId)
                        ->where('bucket', 'sil')->where('event_type', 'service_cumulative')
                        ->where('effective_date', '>', $baseline->verified_as_of)->get(['amount'])->sum(fn ($row) => $this->units($row->amount));
                }
                $result = $this->calculator->cumulativeSil($rules['sil_bands'] ?? [], $facts['hire_date'], $asOf, $prior, $rule['feb29_anniversary'] ?? null);
                $silMilestone = ['status' => $result['milestone_status'] ?? null,
                    'target' => isset($result['target_units']) ? $this->decimal((int) $result['target_units']) : null,
                    'previously_awarded' => isset($result['verified_awarded_units']) ? $this->decimal((int) $result['verified_awarded_units']) : null];
                if ($result['blocking_codes']) { $blocking[$bucket] = $result['blocking_codes']; continue; }
                if (isset($result['next_earning_date'])) $nextDates[$bucket] = $result['next_earning_date'];
                if (($result['eligible'] ?? true) === false) $notEligible = true;
                $units = (int) $result['proposed_additional_units'];
                if ($units > 0) {
                    $key = 'sil:cumulative:'.(int) $result['target_units'];
                    $effective = max((string) ($result['milestone_date'] ?? "$year-01-01"),
                        (string) ($rules['facts']['effective_from'] ?? "$year-01-01"), "$year-01-01");
                    if ($effective > $through) { $blocking[$bucket] = ['sil_milestone_not_yet_due']; continue; }
                    if (!$existing->has($key)) $awards[] = $this->award($bucket, 'service_cumulative', $key, (string) $year, null, $effective, $units);
                }
                continue;
            }
            $result = $this->calculator->fixed($bucket, $rule, $facts, $year, $asOf, $existing->keys()->all());
            if ($result['blocking_codes']) { $blocking[$bucket] = $result['blocking_codes']; continue; }
            if (isset($result['next_earning_date'])) $nextDates[$bucket] = $result['next_earning_date'];
            if (($result['eligible'] ?? true) === false || $result['periods'] === []) $notEligible = true;
            foreach ($result['periods'] as $period) {
                if (!$period['due'] || $period['already_awarded'] || $period['amount_units'] <= 0) continue;
                $awardType = $rule['earning_method'] === 'monthly' ? 'monthly' : 'annual_upfront';
                $other = DB::table('leave_credit_entitlement_events')->where('employee_id', $employeeId)->where('bucket', $bucket)
                    ->where('accounting_year', $year)->whereIn('event_type', ['monthly', 'annual_upfront'])
                    ->where('event_type', '!=', $awardType)->exists();
                if ($other) { $blocking[$bucket] = ['earning_method_transition_requires_review']; break; }
                $awards[] = $this->award($bucket, $awardType, $period['identity'], (string) $year, $period['period'], $period['due_date'], $period['amount_units']);
            }
        }
        if (in_array('birthday', $buckets, true) && ($rules['birthday']['enabled'] ?? false)) {
            $birth = $employee->eminfo?->bdate;
            $birthday = $this->calculator->birthday($rules['birthday'], $birth ? substr((string) $birth, 0, 10) : null,
                $year, $asOf, $rules['birthday']['feb29_observance'] ?? null, $facts['hire_date'], $commencement);
            $birthdayExpiry = $birthday['expiry_date'] ?? null;
            $birthdayBeforeCommencement = is_string($commencement) && ($birthday['permitted_end'] ?? '') < $commencement;
            if ($birthday['blocking_codes']) $blocking['birthday'] = $birthday['blocking_codes'];
            elseif ($birthdayBeforeCommencement) {
                $notEligible = true;
            }
            else {
                if (isset($birthday['next_earning_date'])) $nextDates['birthday'] = $birthday['next_earning_date'];
                if (($birthday['eligible'] ?? true) === false) $notEligible = true;
                $priorBirthdayAuthority = $this->authority($employeeId, $year - 1);
                $cycleStart = $this->strictDate($birthday['benefit_start']);
                if ($priorBirthdayAuthority && $this->readableAuthority($priorBirthdayAuthority) && $asOf->gte($cycleStart)) {
                    $priorRules = json_decode((string) $priorBirthdayAuthority->frozen_rules, true, 512, JSON_THROW_ON_ERROR);
                    $priorBirthday = $this->calculator->birthday($priorRules['birthday'] ?? [],
                        $priorRules['facts']['birth_date_snapshot'] ?? null,
                        $year - 1, $cycleStart->subDay(), $priorRules['birthday']['feb29_observance'] ?? null, $facts['hire_date']);
                    if (($priorRules['birthday']['enabled'] ?? false) && !$priorBirthday['blocking_codes']
                        && $priorBirthday['benefit_end'] === $cycleStart->subDay()->toDateString()) {
                        $priorPreview = $this->preview($employeeId, $year - 1, $cycleStart->subDay()->toDateString(), ['birthday']);
                        $priorKey = 'birthday:'.($year - 1);
                        $pending = DB::table('leave_credit_birthday_reservations')->where('employee_id', $employeeId)
                            ->where('grant_key', $priorKey)->where('state', 'pending')->exists();
                        if ($priorPreview['status'] === 'blocked' || ($priorPreview['awards'] ?? []) !== []
                            || ($priorPreview['blocking_codes'] ?? []) !== [] || $pending) {
                            $blocking['birthday'] = ['prior_birthday_cycle_requires_review'];
                        } else {
                            $priorEvents = DB::table('leave_credit_entitlement_events')->where('employee_id', $employeeId)
                                ->where('bucket', 'birthday')->where('benefit_period', (string) ($year - 1))
                                ->whereDate('effective_date', '<=', $cycleStart->subDay()->toDateString())->get();
                            $priorConsumed = DB::table('leave_credit_birthday_reservations')->where('employee_id', $employeeId)
                                ->where('grant_key', $priorKey)->where('state', 'approved')->get(['amount'])
                                ->sum(fn ($row): int => $this->units($row->amount));
                            $priorRemaining = (int) $priorEvents->sum(fn ($row): int => $this->units($row->amount)) - (int) $priorConsumed;
                            $mode = $priorRules['birthday']['carryover_mode'] ?? 'disabled';
                            if ($mode === 'pending_limit') $blocking['birthday'] = ['closing_carryover_rule_unresolved'];
                            else {
                                $amount = match ($mode) {
                                    'unlimited' => $priorRemaining,
                                    'capped' => min(0, $priorRemaining) + min(max(0, $priorRemaining), $this->units($priorRules['birthday']['carryover_limit'] ?? 0)),
                                    default => min(0, $priorRemaining),
                                };
                                $carryKey = 'birthday:carryover:'.$year;
                                $sourceHash = hash('sha256', json_encode([$priorBirthdayAuthority->rule_fingerprint,
                                    $priorEvents->pluck('id')->all(), $priorRemaining, $mode], JSON_THROW_ON_ERROR));
                                if ($existing->has($carryKey)) {
                                    if ((string) $existing->get($carryKey)->reason !== $sourceHash)
                                        $blocking['birthday'] = ['closing_balance_changed_after_rollover'];
                                } elseif ($amount !== 0) {
                                    $carry = $this->award('birthday', 'carryover', $carryKey, (string) $year, null,
                                        $cycleStart->toDateString(), $amount);
                                    $carry['source_hash'] = $sourceHash;
                                    $awards[] = $carry;
                                }
                            }
                        }
                    } elseif (($priorRules['birthday']['enabled'] ?? false)) $blocking['birthday'] = ['prior_birthday_cycle_requires_review'];
                }
                if (!$existing->has($birthday['identity']) && $birthday['due_units'] > 0 && !isset($blocking['birthday'])) {
                    $awards[] = $this->award('birthday', 'birthday_grant', $birthday['identity'], (string) $year, null,
                        $birthday['grant_date'], (int) $birthday['due_units']);
                }
            }
            if (!$birthdayBeforeCommencement && !$birthday['blocking_codes'] && !isset($blocking['birthday']) && $birthday['expiry_date'] && $asOf->gt($this->strictDate($birthday['expiry_date']))) {
                $expiryKey = 'birthday:expiry:'.$year;
                $grant = $existing->get($birthday['identity']);
                $grantUnits = $grant ? $this->units($grant->amount) : (int) ($birthday['due_units'] ?? 0);
                $carry = $existing->get('birthday:carryover:'.$year);
                $grantUnits += $carry ? $this->units($carry->amount) : (int) collect($awards)
                    ->where('identity', 'birthday:carryover:'.$year)->sum('amount_units');
                if ($grantUnits > 0 && !$existing->has($expiryKey)) {
                    $protected = Schema::hasTable('leave_credit_birthday_reservations')
                        ? $this->units(DB::table('leave_credit_birthday_reservations')->where('employee_id', $employeeId)
                            ->where('grant_key', $birthday['identity'])->whereIn('state', ['pending', 'approved'])->sum('amount')) : 0;
                    // A reservation cancelled after expiry may already have its own
                    // compensating expiry event. Do not expire those same days twice.
                    $releasedExpired = $existing->filter(fn ($event, $key) => str_starts_with((string) $key, 'birthday:expiry_release:')
                        && (string) $event->benefit_period === (string) $year)
                        ->sum(fn ($event) => -min(0, $this->units($event->amount)));
                    $unreserved = max(0, $grantUnits - $protected - $releasedExpired);
                    if ($unreserved > 0) $awards[] = $this->award('birthday', 'expiry', $expiryKey, (string) $year, null,
                        $this->strictDate($birthday['expiry_date'])->addDay()->toDateString(), -$unreserved);
                }
                if (Schema::hasTable('leave_credit_birthday_reservations')) {
                    $released = DB::table('leave_credit_birthday_reservations')->where('employee_id', $employeeId)
                        ->where('grant_key', $birthday['identity'])->whereIn('state', ['rejected', 'cancelled', 'reversed'])->get();
                    foreach ($released as $reservation) {
                        if (!$reservation->resolved_at || CarbonImmutable::parse($reservation->resolved_at)->lte($this->strictDate($birthday['expiry_date'])->endOfDay())) continue;
                        $key = 'birthday:expiry_release:'.$reservation->id;
                        if (!$existing->has($key)) $awards[] = $this->award('birthday', 'expiry', $key, (string) $year, null,
                            CarbonImmutable::parse($reservation->resolved_at)->toDateString(), -$this->units($reservation->amount));
                    }
                }
            }
        }
        $balance = app(LeaveCreditBalanceService::class)->calculate($employee, $year, $through);
        $balanceSnapshot = [];
        foreach (['vl', 'sl', 'sil', 'birthday'] as $bucket) {
            foreach (['remaining', 'reserved', 'consumed', 'available'] as $measure)
                $balanceSnapshot[$measure.'_'.$bucket] = $balance[$measure.'_'.$bucket.'_units'] ?? $balance[$measure.'_'.$bucket] ?? null;
        }
        $material = ['employee_id' => $employeeId, 'year' => $year, 'through' => $through,
            'authority_id' => (int) $authority->id, 'fingerprint' => $authority->rule_fingerprint,
            'awards' => $awards, 'blocking_codes' => $blocking, 'existing_ids' => $existing->keys()->sort()->values()->all(),
            'balance_snapshot' => $balanceSnapshot];
        $futureThisYear = collect($nextDates)->contains(fn (string $date): bool => $date <= "$year-12-31");
        $summary = ['policy' => $balance['policy_name_snapshot'] ?? null, 'sil_milestone' => $silMilestone,
            'birthday_expiry_date' => $birthdayExpiry];
        foreach (['vl', 'sl', 'sil', 'birthday'] as $bucket) {
            $carryover = $balance['posted_carryover_'.$bucket] ?? null;
            $postedEarnings = $bucket === 'birthday' ? ($balance['earned_birthday'] ?? null)
                : (isset($balance['accrued_'.$bucket]) ? round((float) $balance['accrued_'.$bucket] - (float) ($carryover ?? 0), 3) : null);
            $summary[$bucket] = [
                'opening' => $balance['opening_'.$bucket] ?? null,
                'posted_earnings' => $postedEarnings,
                'earned' => $balance['earned_'.$bucket] ?? null,
                'carryover' => $carryover,
                'adjustments' => $balance['adjustment_'.$bucket] ?? null,
                'monetized' => $balance['monetized_'.$bucket] ?? null,
                'consumed' => $balance['consumed_'.$bucket] ?? null,
                'reserved' => $balance['reserved_'.$bucket] ?? null,
                'expired' => $balance['expired_'.$bucket] ?? null,
                'remaining' => $balance['remaining_'.$bucket] ?? null,
                'available' => $balance['available_'.$bucket] ?? null,
                'proposed_units' => (int) collect($awards)->where('bucket', $bucket)
                    ->filter(fn (array $row): bool => $row['amount_units'] > 0)->sum('amount_units'),
            ];
        }
        return ['status' => $blocking ? 'requires_review' : ($awards ? 'due'
            : ($futureThisYear ? 'not_yet_due' : ($notEligible ? 'not_eligible' : 'already_processed'))),
            'awards' => $awards, 'blocking_codes' => $blocking, 'fingerprint' => hash('sha256', json_encode($material, JSON_THROW_ON_ERROR)),
            'material' => $material, 'summary' => $summary, 'context' => $this->previewContext($employee, $authority, $currentAuthority, $rules, $asOf),
            'proposed_details' => array_map(fn (array $award): array => $this->proposedDetail($award, $rules), $awards),
            'next_earning_dates' => $nextDates];
    }

    private function proposedDetail(array $award, array $rules): array
    {
        $type = $award['event_type'];
        $bucket = $award['bucket'];
        $rule = $rules['buckets'][$bucket] ?? null;
        $method = match ($type) {
            'monthly' => 'Monthly earning', 'annual_upfront' => 'Annual Upfront',
            'service_cumulative' => 'Cumulative service award', 'birthday_grant' => 'Birthday grant',
            'carryover' => 'Prior-period carryover', 'expiry' => 'Credit expiry', default => 'Recorded entitlement',
        };
        $reason = match ($type) {
            'service_cumulative' => 'Additional cumulative SIL due after verified previous awards.',
            'birthday_grant' => 'Birthday Leave credit due in the approved benefit period.',
            'annual_upfront' => ($rule['annual_proration_method'] ?? null) === 'remaining_months'
                ? 'Annual grant prorated for remaining eligible months.' : 'Full annual grant under the approved policy.',
            'monthly' => 'Credit due for an eligible earning month.',
            'carryover' => 'Eligible unused balance from the previous period.',
            'expiry' => 'Unused Birthday credit expires under the approved rule.',
            default => 'Credit due under the frozen employee-year rules.',
        };
        return ['bucket' => $bucket, 'amount' => $this->decimal((int) $award['amount_units']),
            'effective_date' => $award['effective_date'], 'earning_method' => $method,
            'reason' => $reason, 'event_type' => $type];
    }

    private function previewContext(EmployeeModel $employee, object $authority, object $currentAuthority, array $rules, CarbonImmutable $asOf): array
    {
        $adoption = isset($authority->adoption_id) && Schema::hasTable('leave_credit_policy_adoptions')
            ? DB::table('leave_credit_policy_adoptions')->where('id', $authority->adoption_id)->first() : null;
        $approved = $adoption ? json_decode((string) $adoption->payload, true) : null;
        $certificate = isset($authority->fresh_start_certificate_id) && Schema::hasTable('leave_credit_fresh_start_certificates')
            ? DB::table('leave_credit_fresh_start_certificates')->where('id', $authority->fresh_start_certificate_id)->first() : null;
        $legacyPayload = json_decode((string) $currentAuthority->payload, true);
        $hire = $rules['facts']['hire_date_snapshot'] ?? null;
        $service = null;
        if (is_string($hire)) {
            try {
                $start = $this->strictDate($hire);
                if ($start->lte($asOf)) {
                    $difference = $start->diff($asOf);
                    $service = ['years' => $difference->y, 'months' => $difference->m, 'days' => $difference->d];
                }
            } catch (\Throwable) { /* The calculator reports invalid hire dates separately. */ }
        }
        return ['employee_name' => trim(implode(' ', array_filter([$employee->lname.',', $employee->fname, $employee->mname]))),
            'employee_number' => $employee->ecode ?? null, 'date_hired' => $hire, 'calendar_service' => $service,
            'policy_name' => $approved['parent']['name'] ?? $legacyPayload['policy_name_snapshot'] ?? null,
            'approved_revision' => $adoption?->revision_no, 'approved_at' => $adoption?->approved_at,
            'approved_by' => $adoption?->approved_by ? DB::table('muser')->where('id', $adoption->approved_by)->value('username') : null,
            'policy_source' => $rules['policy_source'] ?? null, 'credit_year' => (int) $authority->credit_year,
            'approved_commencement' => $adoption?->commencement_date,
            'fresh_start_commencement' => $certificate?->commencement_date,
            'effective_commencement' => $rules['facts']['effective_from'] ?? null,
            'assessment_date' => $asOf->toDateString(), 'initialization_status' => $authority->state];
    }

    public function process(int $employeeId, int $year, string $through, array $buckets, string $fingerprint, int $actorId): array
    {
        $connection = DB::connection();
        $database = (string) $connection->getDatabaseName();
        $isolatedSqlite = $connection->getDriverName() === 'sqlite' && $database === ':memory:';
        $isolatedMariaDb = $connection->getDriverName() === 'mariadb' && $database === 'sfchr_package2_test'
            && (string) $connection->getConfig('database') === $database
            && (string) DB::selectOne('SELECT DATABASE() AS database_name')->database_name === $database;
        $isolatedTest = app()->environment('testing') && ($isolatedSqlite || $isolatedMariaDb);
        $manualDevelopment = app()->environment('local') && config('leave_credit.operational_processing_enabled', false) === true;
        if (!$isolatedTest && !$manualDevelopment)
            throw new RuntimeException('Manual entitlement processing is disabled in this environment.');
        if (!$isolatedTest && ($actorId < 1 || !\App\Models\UserManagement\UserModel::query()->find($actorId)?->can('process leave credit earnings')))
            throw new RuntimeException('The administrator is not authorized to process leave credits.');
        if ($this->strictDate($through)->gt(CarbonImmutable::today())) throw new RuntimeException('Future entitlements cannot be posted.');
        return DB::transaction(function () use ($employeeId, $year, $through, $buckets, $fingerprint, $actorId): array {
            EmployeeModel::query()->whereKey($employeeId)->lockForUpdate()->firstOrFail();
            $authority = DB::table('leave_credit_entitlement_authorities')->where('employee_id', $employeeId)
                ->where('credit_year', $year)->lockForUpdate()->first();
            if (!$authority || !$this->readableAuthority($authority)) throw new RuntimeException('An approved employee-year entitlement authority is required.');
            if ($authority->state === 'operational' && !$this->operationalAuthorityValid($authority))
                throw new RuntimeException('The approved entitlement authority changed. Review initialization before processing.');
            DB::table('leave_credit_entitlement_events')->where('employee_id', $employeeId)->lockForUpdate()->get();
            $preview = $this->preview($employeeId, $year, $through, $buckets);
            if (!isset($preview['fingerprint'])) throw new RuntimeException('Entitlement processing is blocked. Review the current authority first.');
            if (!hash_equals($preview['fingerprint'], $fingerprint)) throw new RuntimeException('Entitlement preview changed. Review again before processing.');
            $posted = [];
            $postedAwards = [];
            foreach ($preview['awards'] as $award) {
                $id = DB::table('leave_credit_entitlement_events')->insertGetId([
                    'employee_id' => $employeeId, 'bucket' => $award['bucket'], 'event_type' => $award['event_type'],
                    'benefit_period' => $award['benefit_period'], 'earning_period' => $award['earning_period'],
                    'accounting_year' => $year, 'effective_date' => $award['effective_date'], 'posted_at' => now(),
                    'amount' => $this->decimal($award['amount_units']), 'authority_id' => $authority->id,
                    'rule_fingerprint' => $authority->rule_fingerprint, 'entitlement_key' => $award['identity'],
                    'reason' => $award['source_hash'] ?? null, 'actor_id' => $actorId, 'created_at' => now(), 'updated_at' => now(),
                ]);
                $posted[] = $id;
                $postedAwards[] = ['id' => $id, 'bucket' => $award['bucket'],
                    'amount' => $this->decimal((int) $award['amount_units']),
                    'effective_date' => $award['effective_date'], 'event_type' => $award['event_type']];
            }
            return ['status' => $posted ? 'posted' : 'no_additional_credit', 'posted_ids' => $posted,
                'posted_awards' => $postedAwards,
                'blocking_codes' => $preview['blocking_codes']];
        }, 3);
    }

    /** Per-employee transactions allow a batch to report failures without hiding successful employees. */
    public function processMany(array $employeeFingerprints, int $year, string $through, array $buckets, int $actorId): array
    {
        $results = [];
        foreach ($employeeFingerprints as $employeeId => $fingerprint) {
            try {
                $results[(int) $employeeId] = $this->process((int) $employeeId, $year, $through, $buckets, (string) $fingerprint, $actorId);
            } catch (\Throwable $exception) {
                $results[(int) $employeeId] = ['status' => 'failed', 'message' => $exception->getMessage()];
            }
        }
        return $results;
    }

    public function previewMany(array $employeeIds, int $year, string $through, array $buckets = ['vl', 'sl', 'sil', 'birthday']): array
    {
        $results = [];
        foreach (array_unique(array_map('intval', $employeeIds)) as $employeeId) {
            try { $results[$employeeId] = $this->preview($employeeId, $year, $through, $buckets); }
            catch (\Throwable $exception) { $results[$employeeId] = ['status' => 'failed', 'message' => $exception->getMessage(), 'awards' => []]; }
        }
        return $results;
    }

    private function authority(int $employeeId, int $year): ?object
    {
        if (!Schema::hasTable('leave_credit_entitlement_authorities')) return null;
        return DB::table('leave_credit_entitlement_authorities')->where('employee_id', $employeeId)->where('credit_year', $year)->first();
    }

    private function readableAuthority(object $authority): bool
    {
        if ($authority->state === 'testing') return app()->environment('testing');
        return $authority->state === 'operational' && $this->operationalAuthorityValid($authority);
    }

    private function operationalAuthorityValid(object $authority): bool
    {
        if (empty($authority->adoption_id) || empty($authority->fresh_start_certificate_id)) return false;
        $adoption = DB::table('leave_credit_policy_adoptions')->where('id', $authority->adoption_id)->first();
        if (!$adoption) return false;
        $rules = json_decode((string) $authority->frozen_rules, true);
        return is_array($rules) && (int) ($rules['adoption_id'] ?? 0) === (int) $adoption->id
            && (int) ($rules['policy_id'] ?? 0) === (int) $adoption->policy_id
            && DB::table('leave_credit_fresh_start_members')->where('employee_id', $authority->employee_id)
                ->where('certificate_id', $authority->fresh_start_certificate_id)->exists();
    }

    private function award(string $bucket, string $type, string $key, string $benefit, ?string $earning, string $date, int $units): array
    {
        return ['bucket' => $bucket, 'event_type' => $type, 'identity' => $key, 'benefit_period' => $benefit,
            'earning_period' => $earning, 'effective_date' => $date, 'amount_units' => $units];
    }

    private function strictDate(string $value): CarbonImmutable
    {
        $date = CarbonImmutable::createFromFormat('!Y-m-d', $value);
        if (!$date || $date->format('Y-m-d') !== $value) throw new RuntimeException('A valid date is required.');
        return $date;
    }

    private function units(mixed $value): int
    {
        $value = (string) $value;
        $negative = str_starts_with($value, '-');
        [$whole, $fraction] = array_pad(explode('.', ltrim($value, '-'), 2), 2, '');
        $units = (int) $whole * 1000 + (int) str_pad(substr($fraction, 0, 3), 3, '0');
        return $negative ? -$units : $units;
    }

    private function decimal(int $units): string
    {
        return ($units < 0 ? '-' : '').intdiv(abs($units), 1000).'.'.sprintf('%03d', abs($units) % 1000);
    }
}
