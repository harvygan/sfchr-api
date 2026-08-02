-- GUARDED ROLLBACK PLAN. Review the backup and production data first.
-- This file is intentionally non-destructive by default.
SET @expected_database='hrmispayroll';
SELECT IF(DATABASE()=@expected_database,'PASS','FAIL') result,DATABASE() database_name;

-- Safe only when the permissions are unused and administrators approve it:
-- DELETE FROM role_has_permissions WHERE permission_id IN (SELECT id FROM permissions WHERE name IN (...));
-- DELETE FROM permissions WHERE name IN (...) AND NOT EXISTS (SELECT 1 FROM role_has_permissions rhp WHERE rhp.permission_id=permissions.id);
-- DROP INDEX `eac_start_date_idx` ON employee_account_charges;
-- DROP INDEX `eac_schedule_mode_idx` ON employee_account_charges;
-- DROP INDEX `eac_deduction_frequency_idx` ON employee_account_charges;
-- DROP INDEX `cadreq_charge_idx` ON cash_advance_additional_deduction_requests;
-- (Other feature indexes may be removed only after schema review.)

-- Remove migration rows only after code rollback and only if no later migration
-- depends on them; do not execute automatically:
-- DELETE FROM migrations WHERE migration IN (...combined migration names...);

-- MANUAL REVIEW REQUIRED — DATA LOSS RISK:
-- Never automatically DROP cash_advance_additional_deduction_requests or
-- employee_retention_stop_requests after they contain production records.
-- Never drop populated traceability, frequency, schedule, attempt, or stop
-- columns. Never rewrite posted deductions, Retention transactions or payrelease.
-- The safest rollback after use is restore the pre-deployment backup, roll back
-- application code, then reconcile payroll transactions created afterward.
