<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\BenefitAdvancePrintSetting;
use Illuminate\Support\Facades\Auth;

final class BenefitAdvancePrintService
{
    public function settings(): BenefitAdvancePrintSetting
    {
        return BenefitAdvancePrintSetting::query()->orderBy('id')->first()
            ?? (new BenefitAdvancePrintSetting())->forceFill($this->defaults());
    }

    /** @param array<string, mixed> $data */
    public function saveSettings(array $data, ?int $actorUserId = null): BenefitAdvancePrintSetting
    {
        $actorUserId ??= Auth::id();
        $settings = $this->settings();

        $settings->fill([
            'paper_size' => in_array($data['paper_size'] ?? 'letter', ['letter', 'legal', 'a4'], true)
                ? ($data['paper_size'] ?? 'letter')
                : 'letter',
            'auto_print' => (bool) ($data['auto_print'] ?? false),
            'footer_notes' => $this->nullableText($data['footer_notes'] ?? null),
            'certified_correct_label' => $this->nullableText($data['certified_correct_label'] ?? null),
            'certified_correct_name' => $this->nullableText($data['certified_correct_name'] ?? null),
            'certified_correct_title' => $this->nullableText($data['certified_correct_title'] ?? null),
            'funds_available_label' => $this->nullableText($data['funds_available_label'] ?? null),
            'funds_available_name' => $this->nullableText($data['funds_available_name'] ?? null),
            'funds_available_title' => $this->nullableText($data['funds_available_title'] ?? null),
            'approved_label' => $this->nullableText($data['approved_label'] ?? null),
            'approved_name' => $this->nullableText($data['approved_name'] ?? null),
            'approved_title' => $this->nullableText($data['approved_title'] ?? null),
            'updated_by' => $actorUserId,
        ]);

        $settings->created_by ??= $actorUserId;
        $settings->save();

        return $settings->fresh();
    }

    /** @return array<string, mixed> */
    private function defaults(): array
    {
        return [
            'paper_size' => 'letter',
            'auto_print' => false,
            'certified_correct_label' => 'Certified Correct:',
            'certified_correct_name' => 'ERWIN A. BAYUCAN',
            'certified_correct_title' => 'Payroll Officer',
            'funds_available_label' => 'Funds Available:',
            'funds_available_name' => 'JULIEVEN M. GERARDO',
            'funds_available_title' => 'Treasurer',
            'approved_label' => 'Approved:',
            'approved_name' => 'DOMINGO C. PRINCIPE',
            'approved_title' => 'Chairperson',
            'created_by' => Auth::id(),
            'updated_by' => Auth::id(),
        ];
    }

    private function nullableText(mixed $value): ?string
    {
        $value = trim((string) ($value ?? ''));

        return $value !== '' ? $value : null;
    }
}
