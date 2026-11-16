<?php

declare(strict_types=1);

$mobileFilingWrites = env('EMPLOYEE_MOBILE_FILING_WRITES_ENABLED', false);

return [
    // Only a trusted boolean true or the exact string "true" enables writes.
    // Missing, false, numeric, and malformed values all fail closed.
    'writes_enabled' => $mobileFilingWrites === true || $mobileFilingWrites === 'true',
];
