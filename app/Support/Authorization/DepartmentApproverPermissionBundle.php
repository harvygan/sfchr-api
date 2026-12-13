<?php

namespace App\Support\Authorization;

final class DepartmentApproverPermissionBundle
{
    public const WORKFLOWS = [
        'leave' => ['employee approval leave', 'view approval leave'],
        'official_business' => ['employee approval official business', 'view approval official business'],
        'locator_slip' => ['employee approval locator slip', 'view approval locator slip'],
        'travel_pass' => ['employee travel pass approvals approve', 'employee travel pass approvals view'],
        'travel_order' => ['employee approval travel order', 'view approval travel order'],
        'overtime_request' => ['employee approval overtime request', 'view approval overtime request'],
        'retention' => ['operations manager retention approvals approve', 'operations manager retention approvals view'],
        'retention_withdrawal' => ['operations manager retention withdrawal approvals approve', 'operations manager retention withdrawal approvals view'],
        'cash_advance' => ['operations manager cash advance approvals approve', 'operations manager cash advance approvals view'],
        'company_loan' => ['employee company loan approvals approve', 'employee company loan approvals view'],
        'government_loan' => ['employee government loan approvals approve', 'employee government loan approvals view'],
        'service_charge' => ['employee service charge approval approve', 'employee service charge approval view'],
        'general_charge' => ['employee general charge approvals approve', 'employee general charge approvals view'],
    ];

    /**
     * Legacy Department-stage actions whose route permissions are separate from
     * the approved 18-permission assignment bundle.
     */
    public const DERIVED_ACTION_ABILITIES = [
        'employee approval overtime claim',
        'employee travel pass approvals reject',
        'employee locator slip approvals approve',
        'employee locator slip approvals reject',
        'operations manager retention approvals reject',
        'operations manager retention withdrawal approvals reject',
        'operations manager retention stop approvals view',
        'operations manager retention stop approvals approve',
        'operations manager retention stop approvals reject',
        'operations manager cash advance approvals reject',
        'employee government loan approvals reject',
        'employee service charge approval disapprove',
        'employee general charge approvals reject',
    ];

    /** @return array<int, string> */
    public static function names(): array
    {
        return array_values(array_unique(array_merge(...array_values(self::WORKFLOWS))));
    }

    public static function contains(string $permission): bool
    {
        return in_array($permission, self::names(), true);
    }

    public static function isDerivedActionAbility(string $ability): bool
    {
        return in_array($ability, self::DERIVED_ACTION_ABILITIES, true);
    }
}
