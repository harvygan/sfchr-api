# Deployment guide

1. Back up the target database.
2. Run `02_preflight_read_only.sql`.
3. Review NULL, inactive, invalid-account, and same-person findings.
4. Apply Laravel migrations `000013` and `000014`, or the reviewed additive
   schema patch that includes the Travel Pass Operations Manager nullability
   correction.
5. Configure Heads/Substitutes explicitly through Department Setup.
6. Verify the application resolver and filing queues.

Do not populate the new columns from `headid`, `superid`, role names, titles, or
legacy account IDs. Existing filings retain their stored approvers.

For new Travel Pass filings, `department_approver_employee_id` is authoritative
and the legacy `operations_manager_employee_id` may be NULL. Existing historical
Operations Manager assignments remain unchanged.
