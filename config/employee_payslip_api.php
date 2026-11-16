<?php

declare(strict_types=1);

return [
    // Both switches default off. Production requires a separate explicit gate.
    'enabled' => filter_var(env('EMPLOYEE_PAYSLIP_API_ENABLED', false), FILTER_VALIDATE_BOOLEAN),
    'production_enabled' => filter_var(env('EMPLOYEE_PAYSLIP_API_PRODUCTION_ENABLED', false), FILTER_VALIDATE_BOOLEAN),
];