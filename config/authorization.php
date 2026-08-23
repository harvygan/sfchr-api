<?php

return [
    /*
     * This name selects the role assigned when an Employee Pages account is first
     * provisioned. Runtime context checks use roles.is_employee_role instead.
     */
    'default_employee_role' => 'employee',

    /* Cache only successful Stage 1 infrastructure checks. Failures are never cached. */
    'runtime_readiness_cache_seconds' => 300,
];
