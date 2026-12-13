<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\UserManagement\UserModel;
use App\Models\UserPrintSignatoryPreference;
use InvalidArgumentException;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

class PersonalPrintSignatoryPreferenceService
{
    public const PAYSLIP_ADMIN_MODULE = 'payslip_admin';
    public const GENERATED_BY_ROLE = 'generated_by';
    public const RETENTION_SUMMARY_MODULE = 'retention_summary';
    public const PAYROLL_UB_REPLENISHMENT_MODULE = 'payroll_ub_replenishment';
    public const PAYROLL_UB_PREPARED_BY_ROLE = 'prepared_by';
    public const PAYROLL_UB_VERIFIED_BY_ROLE = 'verified_by';
    public const PAYROLL_UB_CHECKED_BY_ROLE = 'checked_by';
    public const PAYROLL_UB_APPROVED_BY_ROLE = 'approved_by';
    public const PAYROLL_UB_FORMAL_SIGNATORIES_PERMISSION = 'report payroll ub replenishment personal signatories manage';
    public const PAYROLL_APPROVAL_LETTER_MODULE = 'payroll_approval_letter';
    public const PAYROLL_LETTER_PREPARED_BY_ROLE = 'prepared_by';
    public const PAYROLL_LETTER_REVIEWED_BY_ROLE = 'reviewed_by';
    public const PAYROLL_LETTER_APPROVED_BY_ROLE = 'approved_by';
    public const PAYROLL_LETTER_FORMAL_SIGNATORIES_PERMISSION = 'report payroll letter personal signatories manage';
    public const PAYROLL_COMPLIANCE_DETAILED_MODULE = 'payroll_compliance_detailed';
    public const PAYROLL_COMPLIANCE_PREPARED_BY_ROLE = 'prepared_by';
    public const PAYROLL_COMPLIANCE_VERIFIED_BY_ROLE = 'verified_by';
    public const PAYROLL_COMPLIANCE_APPROVED_BY_ROLE = 'approved_by';
    public const PAYROLL_COMPLIANCE_FORMAL_SIGNATORIES_PERMISSION = 'report payroll compliance personal signatories manage';
    public const RETENTION_PREPARED_BY_ROLE = 'prepared_by';
    public const RETENTION_CHECKED_BY_ROLE = 'checked_by';
    public const RETENTION_REVIEWED_BY_ROLE = 'reviewed_by';
    public const RETENTION_APPROVED_BY_ROLE = 'approved_by';
    public const RETENTION_FORMAL_SIGNATORIES_PERMISSION = 'report retention summary personal signatories manage';
    public const DISPLAY_NAME_FIELD = 'display_name';
    public const DISPLAY_POSITION_FIELD = 'display_position';
    public const LEAVE_APPLICATION_MODULE = 'leave_application';

    private const ALLOWED_PREFERENCES = [
        self::LEAVE_APPLICATION_MODULE => [
            'institution_header' => [self::DISPLAY_NAME_FIELD, self::DISPLAY_POSITION_FIELD],
            'print_options' => [self::DISPLAY_NAME_FIELD, self::DISPLAY_POSITION_FIELD],
            'prepared' => [self::DISPLAY_NAME_FIELD, self::DISPLAY_POSITION_FIELD],
            'checked' => [self::DISPLAY_NAME_FIELD, self::DISPLAY_POSITION_FIELD],
            'recommending' => [self::DISPLAY_NAME_FIELD, self::DISPLAY_POSITION_FIELD],
            'official_approved' => [self::DISPLAY_NAME_FIELD, self::DISPLAY_POSITION_FIELD],
        ],
        self::PAYSLIP_ADMIN_MODULE => [
            self::GENERATED_BY_ROLE => [
                self::DISPLAY_NAME_FIELD,
                self::DISPLAY_POSITION_FIELD,
            ],
        ],
        self::RETENTION_SUMMARY_MODULE => [
            self::RETENTION_PREPARED_BY_ROLE => [
                self::DISPLAY_NAME_FIELD,
                self::DISPLAY_POSITION_FIELD,
            ],
            self::RETENTION_CHECKED_BY_ROLE => [
                self::DISPLAY_NAME_FIELD,
                self::DISPLAY_POSITION_FIELD,
            ],
            self::RETENTION_REVIEWED_BY_ROLE => [
                self::DISPLAY_NAME_FIELD,
                self::DISPLAY_POSITION_FIELD,
            ],
            self::RETENTION_APPROVED_BY_ROLE => [
                self::DISPLAY_NAME_FIELD,
                self::DISPLAY_POSITION_FIELD,
            ],
        ],
        self::PAYROLL_UB_REPLENISHMENT_MODULE => [
            self::PAYROLL_UB_PREPARED_BY_ROLE => [
                self::DISPLAY_NAME_FIELD,
                self::DISPLAY_POSITION_FIELD,
            ],
            self::PAYROLL_UB_VERIFIED_BY_ROLE => [
                self::DISPLAY_NAME_FIELD,
                self::DISPLAY_POSITION_FIELD,
            ],
            self::PAYROLL_UB_CHECKED_BY_ROLE => [
                self::DISPLAY_NAME_FIELD,
                self::DISPLAY_POSITION_FIELD,
            ],
            self::PAYROLL_UB_APPROVED_BY_ROLE => [
                self::DISPLAY_NAME_FIELD,
                self::DISPLAY_POSITION_FIELD,
            ],
        ],
        self::PAYROLL_APPROVAL_LETTER_MODULE => [
            self::PAYROLL_LETTER_PREPARED_BY_ROLE => [
                self::DISPLAY_NAME_FIELD,
                self::DISPLAY_POSITION_FIELD,
            ],
            self::PAYROLL_LETTER_REVIEWED_BY_ROLE => [
                self::DISPLAY_NAME_FIELD,
                self::DISPLAY_POSITION_FIELD,
            ],
            self::PAYROLL_LETTER_APPROVED_BY_ROLE => [
                self::DISPLAY_NAME_FIELD,
                self::DISPLAY_POSITION_FIELD,
            ],
        ],
        self::PAYROLL_COMPLIANCE_DETAILED_MODULE => [
            self::PAYROLL_COMPLIANCE_PREPARED_BY_ROLE => [
                self::DISPLAY_NAME_FIELD,
                self::DISPLAY_POSITION_FIELD,
            ],
            self::PAYROLL_COMPLIANCE_VERIFIED_BY_ROLE => [
                self::DISPLAY_NAME_FIELD,
                self::DISPLAY_POSITION_FIELD,
            ],
            self::PAYROLL_COMPLIANCE_APPROVED_BY_ROLE => [
                self::DISPLAY_NAME_FIELD,
                self::DISPLAY_POSITION_FIELD,
            ],
        ],
    ];

    public function storageReady(): bool
    {
        return Schema::hasTable('user_print_signatory_preferences')
            && Schema::hasColumn('user_print_signatory_preferences', self::DISPLAY_POSITION_FIELD);
    }

    /** @return array{display_name: string, display_position: string} */
    public function get(UserModel $user, string $moduleKey, string $roleKey): array
    {
        $this->assertAllowed($moduleKey, $roleKey);

        if (!Schema::hasTable('user_print_signatory_preferences')) {
            return [self::DISPLAY_NAME_FIELD => '', self::DISPLAY_POSITION_FIELD => ''];
        }

        $columns = [self::DISPLAY_NAME_FIELD];
        $hasPositionColumn = Schema::hasColumn('user_print_signatory_preferences', self::DISPLAY_POSITION_FIELD);
        if ($hasPositionColumn) {
            $columns[] = self::DISPLAY_POSITION_FIELD;
        }

        $preference = UserPrintSignatoryPreference::query()
            ->select($columns)
            ->where('user_id', (int) $user->getAuthIdentifier())
            ->where('module_key', $moduleKey)
            ->where('role_key', $roleKey)
            ->first();

        return [
            self::DISPLAY_NAME_FIELD => trim((string) ($preference?->display_name ?? '')),
            self::DISPLAY_POSITION_FIELD => $hasPositionColumn
                ? trim((string) ($preference?->display_position ?? ''))
                : '',
        ];
    }

    public function resolve(UserModel $user, string $moduleKey, string $roleKey, string $field): string
    {
        $this->assertAllowedField($moduleKey, $roleKey, $field);

        return $this->get($user, $moduleKey, $roleKey)[$field];
    }

    public function save(
        UserModel $user,
        string $moduleKey,
        string $roleKey,
        ?string $displayName,
        ?string $displayPosition
    ): void {
        $this->assertAllowed($moduleKey, $roleKey);

        $displayName = trim((string) ($displayName ?? ''));
        $displayPosition = trim((string) ($displayPosition ?? ''));
        $this->assertValidValue($displayName);
        $this->assertValidValue($displayPosition);

        if (!$this->storageReady()) {
            throw new RuntimeException('The approved personal signatory migration must be applied before saving these settings.');
        }

        $displayName = $displayName !== '' ? $displayName : null;
        $displayPosition = $displayPosition !== '' ? $displayPosition : null;

        if ($displayName === null && $displayPosition === null) {
            $this->clear($user, $moduleKey, $roleKey);

            return;
        }

        UserPrintSignatoryPreference::query()->updateOrCreate(
            [
                'user_id' => (int) $user->getAuthIdentifier(),
                'module_key' => $moduleKey,
                'role_key' => $roleKey,
            ],
            [
                self::DISPLAY_NAME_FIELD => $displayName,
                self::DISPLAY_POSITION_FIELD => $displayPosition,
            ]
        );
    }

    /**
     * Save only the submitted fields, preserving omitted fields on this preference.
     * An explicitly submitted blank value clears only that field.
     *
     * @param array<string, string|null> $fields
     */
    public function saveFields(UserModel $user, string $moduleKey, string $roleKey, array $fields): void
    {
        $this->assertAllowed($moduleKey, $roleKey);

        if ($fields === []) {
            throw new InvalidArgumentException('At least one personal signatory field must be submitted.');
        }

        $normalized = [];
        foreach ($fields as $field => $value) {
            $this->assertAllowedField($moduleKey, $roleKey, $field);
            if ($value !== null && !is_string($value)) {
                throw new InvalidArgumentException('Personal signatory values must be text.');
            }

            $value = trim((string) ($value ?? ''));
            $this->assertValidValue($value);
            $normalized[$field] = $value === '' ? null : $value;
        }

        if (!$this->storageReady()) {
            throw new RuntimeException('The approved personal signatory migration must be applied before saving these settings.');
        }

        $key = [
            'user_id' => (int) $user->getAuthIdentifier(),
            'module_key' => $moduleKey,
            'role_key' => $roleKey,
        ];

        $preference = UserPrintSignatoryPreference::query()->where($key)->first();
        if ($preference) {
            foreach ($normalized as $field => $value) {
                $preference->{$field} = $value;
            }

            if (blank($preference->display_name) && blank($preference->display_position)) {
                $preference->delete();
                return;
            }

            $preference->save();
            return;
        }

        $values = [
            self::DISPLAY_NAME_FIELD => null,
            self::DISPLAY_POSITION_FIELD => null,
        ];
        foreach ($normalized as $field => $value) {
            $values[$field] = $value;
        }

        if (blank($values[self::DISPLAY_NAME_FIELD]) && blank($values[self::DISPLAY_POSITION_FIELD])) {
            return;
        }

        UserPrintSignatoryPreference::query()->create($key + $values);
    }

    public function clear(UserModel $user, string $moduleKey, string $roleKey): void
    {
        $this->assertAllowed($moduleKey, $roleKey);

        if (!Schema::hasTable('user_print_signatory_preferences')) {
            return;
        }

        UserPrintSignatoryPreference::query()
            ->where('user_id', (int) $user->getAuthIdentifier())
            ->where('module_key', $moduleKey)
            ->where('role_key', $roleKey)
            ->delete();
    }

    private function assertAllowed(string $moduleKey, string $roleKey): void
    {
        if (!isset(self::ALLOWED_PREFERENCES[$moduleKey][$roleKey])) {
            throw new InvalidArgumentException('This print signatory preference is not available.');
        }
    }

    private function assertAllowedField(string $moduleKey, string $roleKey, string $field): void
    {
        $this->assertAllowed($moduleKey, $roleKey);

        if (!in_array($field, self::ALLOWED_PREFERENCES[$moduleKey][$roleKey], true)) {
            throw new InvalidArgumentException('This print signatory preference field is not available.');
        }
    }

    private function assertValidValue(string $value): void
    {
        if ($value !== '' && (!mb_check_encoding($value, 'UTF-8')
            || mb_strlen($value, 'UTF-8') > 255
            || preg_match('/[\x00-\x1F\x7F-\x9F<>]/u', $value) === 1)) {
            throw new InvalidArgumentException('The printed signatory value contains unsupported characters or is too long.');
        }
    }
}
