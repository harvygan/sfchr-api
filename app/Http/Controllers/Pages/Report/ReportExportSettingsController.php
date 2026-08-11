<?php

declare(strict_types=1);

namespace App\Http\Controllers\Pages\Report;

use App\Services\Report\ReportExportSettingsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

class ReportExportSettingsController
{
    public function __construct(private readonly ReportExportSettingsService $settings) {}

    public function show(Request $request, string $reportKey): JsonResponse
    {
        $this->assertKey($reportKey);
        return response()->json(['success' => true, 'data' => $this->settings->resolve($reportKey, $request->integer('branch_id') ?: null)]);
    }

    public function save(Request $request, string $reportKey): JsonResponse
    {
        $this->assertKey($reportKey);
        $validated = $request->validate(['settings_scope' => ['required', 'in:global,branch'], 'branch_id' => ['nullable', 'integer', 'exists:combranch,id'], 'company_name' => ['nullable', 'string', 'max:255'], 'report_title' => ['nullable', 'string', 'max:255'], 'subtitle' => ['nullable', 'string', 'max:1000'], 'footer_notes' => ['nullable', 'string', 'max:2000'], 'address' => ['nullable', 'string', 'max:500'], 'email' => ['nullable', 'email', 'max:255'], 'contact_number' => ['nullable', 'string', 'max:100'], 'show_logo' => ['nullable', 'boolean'], 'prepared_label' => ['nullable', 'string', 'max:100'], 'prepared_name' => ['nullable', 'string', 'max:255'], 'prepared_position' => ['nullable', 'string', 'max:255'], 'checked_label' => ['nullable', 'string', 'max:100'], 'checked_name' => ['nullable', 'string', 'max:255'], 'checked_position' => ['nullable', 'string', 'max:255'], 'reviewed_label' => ['nullable', 'string', 'max:100'], 'reviewed_name' => ['nullable', 'string', 'max:255'], 'reviewed_position' => ['nullable', 'string', 'max:255'], 'approved_label' => ['nullable', 'string', 'max:100'], 'approved_name' => ['nullable', 'string', 'max:255'], 'approved_position' => ['nullable', 'string', 'max:255'], 'show_address' => ['nullable', 'boolean'], 'show_email' => ['nullable', 'boolean'], 'show_contact_number' => ['nullable', 'boolean'], 'recipient' => ['nullable', 'string', 'max:255'], 'subject' => ['nullable', 'string', 'max:1000'], 'body' => ['nullable', 'string', 'max:5000'], 'closing' => ['nullable', 'string', 'max:2000'], 'bank_payment_label' => ['nullable', 'string', 'max:100'], 'payment_channel' => ['nullable', 'string', 'max:255'], 'prepared_by_label' => ['nullable', 'string', 'max:100'], 'prepared_by_name' => ['nullable', 'string', 'max:255'], 'prepared_by_position' => ['nullable', 'string', 'max:255'], 'reviewed_by_label' => ['nullable', 'string', 'max:100'], 'reviewed_by_name' => ['nullable', 'string', 'max:255'], 'reviewed_by_position' => ['nullable', 'string', 'max:255'], 'approved_by_label' => ['nullable', 'string', 'max:100'], 'approved_by_name' => ['nullable', 'string', 'max:255'], 'approved_by_position' => ['nullable', 'string', 'max:255'], 'logo' => ['nullable', 'image', 'mimes:png,jpg,jpeg,gif', 'max:2048']]);
        if ($validated['settings_scope'] === 'branch' && empty($validated['branch_id'])) {
            throw \Illuminate\Validation\ValidationException::withMessages(['branch_id' => 'Select a branch for branch-specific settings.']);
        }
        $branch = !empty($validated['branch_id']) ? (int) $validated['branch_id'] : null;
        unset($validated['branch_id'], $validated['settings_scope']);
        $logo = $request->file('logo');
        unset($validated['logo']);
        return response()->json(['success' => true, 'data' => $this->settings->save($reportKey, $validated, $branch, Auth::id(), $logo)]);
    }

    private function assertKey(string $key): void
    {
        abort_unless(in_array($key, [ReportExportSettingsService::LEAVE, ReportExportSettingsService::PAYROLL_LETTER, ReportExportSettingsService::RETENTION_SUMMARY], true), 404);
    }
}
