<?php

declare(strict_types=1);

namespace App\Services\Leave;

use App\Support\Leave\LeavePrintTemplateCatalog;
use Illuminate\Validation\ValidationException;

/** Validates immutable leave-type rules used by filing and approval. */
final class LeaveTypeRules
{
    public const BUCKETS = ['vl', 'sl', 'sil', 'birthday', 'benefit', 'none'];
    public const PROFILES = ['vacation', 'sick', 'birthday', 'general'];
    public const APPROVALS = ['timekeeper_head_hr', 'head_hr'];
    public const PRINT_CATEGORIES = ['vacation', 'maternity', 'emergency', 'paternity', 'health_shield', 'death_kin', 'birthday', 'others'];
    public const PRINT_SUBOPTIONS = ['normal', 'caesarian', 'abortion_miscarriage', 'other'];

    public function defaults(string $profile = 'general'): array
    {
        $filing = match ($profile) {
            'vacation' => ['filing_notice_workdays' => 3, 'approval_notice_workdays' => 3, 'late_filing' => 'reject', 'delayed_approval' => 'review', 'reason_required' => true, 'emergency_allowed' => true, 'head_notice_same_day' => true, 'emergency_file_on_return' => true],
            'sick' => ['file_on_return' => true, 'certificate_over_days' => '2.000', 'confinement_documents' => true, 'operation_documents' => true, 'fitness_document_when_applicable' => true, 'reason_required' => true],
            'birthday' => ['filing_notice_workdays' => 3, 'approval_notice_workdays' => 3, 'late_filing' => 'reject', 'provisional_before_grant' => true, 'revalidate_actual_funding' => true, 'deferred_final_funding' => true],
            'general' => [],
            default => throw ValidationException::withMessages(['filing_profile' => 'Select a supported filing profile.']),
        };

        return [
            'primary_bucket' => $profile === 'birthday' ? 'birthday' : 'none',
            'fallback_enabled' => false,
            'fallback_sources' => [],
            'insufficient_credit' => 'follow_policy',
            'no_credit_treatment' => $profile === 'general' ? 'unpaid' : null,
            'filing_profile' => $profile,
            'filing' => $filing,
            'approval_profile' => 'timekeeper_head_hr',
            'print_template' => $profile === 'birthday' ? 'birthday' : 'general',
            'print_template_revision' => 1,
            'print_category' => $profile === 'birthday' ? 'birthday' : 'others',
            'subtypes' => [],
            'duration_policy' => ['max_days' => null, 'max_paid_days' => null, 'excess' => 'reject'],
            'benefit_policy' => null,
            'filing_ready' => true,
            'eligibility' => ['sex_ids'=>[], 'civil_status_ids'=>[], 'min_service_months'=>0],
            'required_documents' => [],
        ];
    }

    public function validate(array $input): array
    {
        $profile = (string) ($input['filing_profile'] ?? '');
        if (! in_array($profile, self::PROFILES, true)) $this->fail('filing_profile', 'Select a supported filing profile.');
        $defaults = $this->defaults($profile);
        $allowed = array_keys($defaults);
        foreach (array_keys($input) as $key) if (! in_array($key, $allowed, true)) $this->fail($key, 'This setting is not supported.');

        $bucket = (string) ($input['primary_bucket'] ?? '');
        if (! in_array($bucket, self::BUCKETS, true)) $this->fail('primary_bucket', 'Select a valid credit source.');
        $fallback = filter_var($input['fallback_enabled'] ?? false, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
        if ($fallback === null) $this->fail('fallback_enabled', 'Choose whether other credits may be used.');
        $sources = $input['fallback_sources'] ?? [];
        if (! is_array($sources) || array_values($sources) !== $sources || count($sources) !== count(array_unique($sources))) $this->fail('fallback_sources', 'Choose a clear, non-repeating fallback order.');
        foreach ($sources as $source) if (! in_array($source, ['vl', 'sl', 'sil'], true) || $source === $bucket) $this->fail('fallback_sources', 'Select other eligible credit sources only.');
        if ($fallback && (!$sources || in_array($bucket, ['birthday', 'benefit', 'none'], true))) $this->fail('fallback_sources', 'Fallback requires an ordinary credit source and at least one other source.');
        if (! $fallback && $sources) $this->fail('fallback_sources', 'Clear the fallback list when fallback is off.');
        if ($profile === 'birthday' && $bucket !== 'birthday') $this->fail('primary_bucket', 'Birthday filing must use the Birthday credit.');
        if ($bucket === 'birthday' && $profile !== 'birthday') $this->fail('filing_profile', 'Birthday credit requires Birthday filing rules.');
        if ($bucket === 'benefit' && $profile === 'birthday') $this->fail('primary_bucket', 'Independent benefits cannot use Birthday filing rules.');
        if ($bucket === 'none' && $profile === 'birthday') $this->fail('primary_bucket', 'Birthday filing requires Birthday credit.');
        if ($bucket === 'none' && ($input['no_credit_treatment'] ?? null) !== 'unpaid') $this->fail('no_credit_treatment', 'Choose Unpaid for a new category without credit deduction.');
        if ($bucket !== 'none' && ! empty($input['no_credit_treatment'])) $this->fail('no_credit_treatment', 'Unpaid-only treatment applies only when no credit is deducted.');
        $insufficient = (string) ($input['insufficient_credit'] ?? '');
        if (! in_array($insufficient, ['follow_policy', 'reject', 'unpaid_if_policy'], true)) $this->fail('insufficient_credit', 'Choose a supported insufficient-credit treatment.');
        if ($bucket === 'birthday' && $insufficient === 'unpaid_if_policy') $this->fail('insufficient_credit', 'Birthday restrictions cannot be bypassed with unpaid remainder.');
        $approval = (string) ($input['approval_profile'] ?? '');
        if (! in_array($approval, self::APPROVALS, true)) $this->fail('approval_profile', 'Select a supported approval path.');
        if ($profile !== 'general' && $approval !== 'timekeeper_head_hr') $this->fail('approval_profile', 'These filing rules require Timekeeper, Head and HR review.');
        $template = (string) ($input['print_template'] ?? '');
        if (! LeavePrintTemplateCatalog::supports($template, $profile)) $this->fail('print_template', 'Select a form compatible with these filing rules.');
        if (isset($input['print_template_revision']) && (int) $input['print_template_revision'] !== (LeavePrintTemplateCatalog::all()[$template]['revision'] ?? null)) $this->fail('print_template_revision', 'Select the registered form revision.');
        $printCategory = (string) ($input['print_category'] ?? $defaults['print_category']);
        if (!in_array($printCategory, self::PRINT_CATEGORIES, true)
            && !preg_match('/^[a-z][a-z0-9_]{2,63}$/', $printCategory))
            $this->fail('print_category', 'Select a supported printed leave option.');
        if ($profile === 'birthday' && $printCategory !== 'birthday') $this->fail('print_category', 'Birthday Leave must print as Birthday Leave.');
        if ($profile !== 'birthday' && $printCategory === 'birthday') $this->fail('print_category', 'Birthday printing requires Birthday filing rules.');
        $subtypes = $input['subtypes'] ?? [];
        if (!is_array($subtypes) || array_values($subtypes) !== $subtypes || count($subtypes) > 12) $this->fail('subtypes', 'Enter at most 12 ordered sub-types.');
        $seenCodes = [];
        foreach ($subtypes as $subtype) {
            if (!is_array($subtype) || array_diff(array_keys($subtype), ['code', 'name', 'print_option', 'is_active', 'overrides'])
                || !preg_match('/^[a-z][a-z0-9_]{1,63}$/', (string)($subtype['code'] ?? ''))
                || trim((string)($subtype['name'] ?? '')) === '' || mb_strlen((string)($subtype['name'] ?? '')) > 100
                || !in_array($subtype['print_option'] ?? 'other', self::PRINT_SUBOPTIONS, true)
                || in_array($subtype['code'], $seenCodes, true)) $this->fail('subtypes', 'Each sub-type needs a unique stable code, name and valid print option.');
            $seenCodes[] = $subtype['code'];
        }
        $subtypes = array_map(function ($item) use ($input): array {
            $overrides = $item['overrides'] ?? [];
            $permitted = ['primary_bucket','fallback_enabled','fallback_sources','insufficient_credit','no_credit_treatment',
                'benefit_policy','duration_policy','eligibility','required_documents'];
            if (!is_array($overrides) || array_diff(array_keys($overrides), $permitted))
                $this->fail('subtypes', 'Sub-type overrides may change only approved funding, duration, eligibility or documents.');
            if ($overrides) {
                $inherited = array_replace($this->defaults((string)$input['filing_profile']), $input);
                $inherited['subtypes'] = [];
                $inherited = array_replace($inherited, $overrides);
                $this->validate($inherited);
            }
            return ['code'=>$item['code'], 'name'=>trim($item['name']),
                'print_option'=>$item['print_option'] ?? 'other', 'is_active'=>(bool)($item['is_active'] ?? true),
                'overrides'=>$overrides];
        }, $subtypes);
        $durationPolicy = $input['duration_policy'] ?? $defaults['duration_policy'];
        if (!is_array($durationPolicy) || array_diff(array_keys($durationPolicy), ['max_days', 'max_paid_days', 'excess']))
            $this->fail('duration_policy', 'Review the duration limits.');
        $max = $this->optionalDays($durationPolicy['max_days'] ?? null, 'duration_policy');
        $paidMax = $this->optionalDays($durationPolicy['max_paid_days'] ?? null, 'duration_policy');
        $excess = $durationPolicy['excess'] ?? 'reject';
        if (!in_array($excess, ['reject', 'unpaid'], true)) $this->fail('duration_policy', 'Choose Reject or Unpaid for days beyond the paid limit.');
        if ($max !== null && $paidMax !== null && (float)$paidMax > (float)$max)
            $this->fail('duration_policy', 'The paid limit cannot exceed the total duration limit.');
        if ($paidMax !== null && $bucket === 'none') $this->fail('duration_policy', 'A category without paid credit cannot set a paid-day limit.');
        if ($bucket === 'birthday' && $paidMax !== null && $excess === 'unpaid')
            $this->fail('duration_policy', 'Birthday Leave cannot turn excess days into unpaid leave.');

        $benefit = $input['benefit_policy'] ?? null;
        if ($bucket === 'benefit') {
            if (!is_array($benefit) || array_diff(array_keys($benefit), ['paid_days', 'period', 'excess', 'qualifying_relationships', 'document_required']))
                $this->fail('benefit_policy', 'Configure the independent paid benefit and its limit period.');
            $paidDays = $this->optionalDays($benefit['paid_days'] ?? null, 'benefit_policy');
            $period = (string)($benefit['period'] ?? '');
            if ($paidDays === null || !in_array($period, ['per_application', 'calendar_year', 'qualifying_event'], true))
                $this->fail('benefit_policy', 'Enter paid days and select an approved limit period.');
            $benefitExcess = (string)($benefit['excess'] ?? 'reject');
            if (!in_array($benefitExcess, ['reject', 'unpaid'], true)) $this->fail('benefit_policy', 'Choose Reject or authorized Unpaid excess.');
            $relationships = $benefit['qualifying_relationships'] ?? [];
            if (!is_array($relationships) || count($relationships) > 30 || collect($relationships)->contains(fn($item) => !is_string($item) || trim($item) === '' || mb_strlen($item) > 80))
                $this->fail('benefit_policy', 'Review the qualifying relationships.');
            $benefit = ['paid_days' => $paidDays, 'period' => $period, 'excess' => $benefitExcess,
                'qualifying_relationships' => array_values(array_unique(array_map('trim', $relationships))),
                'document_required' => (bool)($benefit['document_required'] ?? false)];
            if ($period === 'qualifying_event' && ($input['filing_ready'] ?? true)
                && (!$benefit['qualifying_relationships'] || !$benefit['document_required']))
                $this->fail('benefit_policy', 'Approve qualifying relationships and require event evidence before enabling employee filing.');
        } elseif ($benefit !== null) $this->fail('benefit_policy', 'Independent benefit settings require Independent Paid Benefit funding.');

        $filing = $input['filing'] ?? [];
        if (!is_bool($input['filing_ready'] ?? true)) $this->fail('filing_ready', 'Choose whether this category is ready for employee filing.');
        $eligibility = $input['eligibility'] ?? $defaults['eligibility'];
        if (!is_array($eligibility) || array_diff(array_keys($eligibility), ['sex_ids','civil_status_ids','min_service_months']))
            $this->fail('eligibility', 'Review the employee eligibility conditions.');
        foreach (['sex_ids','civil_status_ids'] as $key) {
            if (!is_array($eligibility[$key] ?? []) || count($eligibility[$key] ?? []) > 20
                || collect($eligibility[$key] ?? [])->contains(fn($id) => !is_numeric($id) || (int)$id < 1))
                $this->fail('eligibility', 'Select valid employee eligibility values.');
            $eligibility[$key] = array_values(array_unique(array_map('intval', $eligibility[$key] ?? [])));
        }
        $months = $eligibility['min_service_months'] ?? 0;
        if (!is_numeric($months) || (int)$months != $months || $months < 0 || $months > 600)
            $this->fail('eligibility', 'Service months must be a whole number from 0 to 600.');
        $eligibility['min_service_months'] = (int)$months;
        $requiredDocuments = $input['required_documents'] ?? [];
        if (!is_array($requiredDocuments) || count($requiredDocuments) > 8
            || array_diff($requiredDocuments, ['supporting_document','benefit_event_document','medical_certificate']))
            $this->fail('required_documents', 'Choose supported private document requirements.');
        $requiredDocuments = array_values(array_unique($requiredDocuments));
        if (! is_array($filing)) $this->fail('filing', 'Review the filing requirements.');
        foreach (array_keys($filing) as $key) if (! array_key_exists($key, $defaults['filing'])) $this->fail('filing', 'A setting does not apply to this filing profile.');
        $filing = array_replace($defaults['filing'], $filing);
        foreach (['filing_notice_workdays', 'approval_notice_workdays'] as $key) if (isset($filing[$key]) && (! is_numeric($filing[$key]) || (int) $filing[$key] != $filing[$key] || $filing[$key] < 0 || $filing[$key] > 365)) $this->fail('filing', 'Notice must be a whole number of working days from 0 to 365.');
        if (isset($filing['late_filing']) && ! in_array($filing['late_filing'], ['reject', 'review'], true)) $this->fail('filing', 'Choose a supported late-filing outcome.');
        if (isset($filing['delayed_approval']) && $filing['delayed_approval'] !== 'review') $this->fail('filing', 'A timely filing delayed by an approver requires review.');
        if (isset($filing['certificate_over_days']) && (! is_numeric($filing['certificate_over_days']) || $filing['certificate_over_days'] < 0 || preg_match('/^\d+(?:\.\d{1,3})?$/', (string) $filing['certificate_over_days']) !== 1)) $this->fail('filing', 'The certificate threshold must use up to three decimal places.');
        foreach ($filing as $key => $value) if (is_bool($defaults['filing'][$key]) && ! is_bool($value)) $this->fail('filing', 'Choose Yes or No for each requirement.');

        return [
            'primary_bucket' => $bucket,
            'fallback_enabled' => $fallback,
            'fallback_sources' => $sources,
            'insufficient_credit' => $insufficient,
            'no_credit_treatment' => $bucket === 'none' ? 'unpaid' : null,
            'filing_profile' => $profile,
            'filing' => $filing,
            'approval_profile' => $approval,
            'print_template' => $template,
            'print_template_revision' => LeavePrintTemplateCatalog::all()[$template]['revision'],
            'print_category' => $printCategory,
            'subtypes' => $subtypes,
            'duration_policy' => ['max_days' => $max, 'max_paid_days' => $paidMax, 'excess' => $excess],
            'benefit_policy' => $benefit,
            'filing_ready' => $input['filing_ready'] ?? true,
            'eligibility' => $eligibility,
            'required_documents' => $requiredDocuments,
        ];
    }

    private function optionalDays(mixed $value, string $field): ?string
    {
        if ($value === null || $value === '') return null;
        if (!is_scalar($value) || !preg_match('/^\d+(?:\.\d{1,3})?$/', (string)$value)
            || (float)$value <= 0 || (float)$value > 3650) $this->fail($field, 'Enter a positive number of days with up to three decimals.');
        return number_format((float)$value, 3, '.', '');
    }

    private function fail(string $key, string $message): never
    {
        throw ValidationException::withMessages([$key => $message]);
    }
}
