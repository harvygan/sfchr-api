<?php

declare(strict_types=1);

return [
    // Retained for a future, deliberate reactivation of custom face checks.
    'enabled' => (bool) env('MOBILE_FACE_BIOMETRICS_ENABLED', false),
];
