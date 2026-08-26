# Rollback guidance

Do not delete or rewrite Department assignments or filing snapshots as an
automatic rollback action. Existing legacy `headid` data is outside this feature.

If the additive migration must be reverted before any new assignments or filings
exist, use the matching Laravel migration rollback under change control. Otherwise
leave the nullable columns in place and disable only the new filing workflow until
the issue is resolved.

Migration `000014` makes `travel_passes.operations_manager_employee_id` nullable
for new Department-approver filings. Do not restore its legacy `NOT NULL`
constraint while any new Travel Pass row contains NULL; the migration deliberately
blocks that unsafe rollback. Historical non-NULL Operations Manager values are not
changed by the nullability correction.
