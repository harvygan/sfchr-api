-- Guarded rollback plan for the Cash Advance database patch.
-- This file performs no destructive rollback by default.
-- MariaDB 10.5.x. Review @expected_database before any execution.

SET @expected_database = 'hrmispayroll';
SET @confirm_safe_rollback = 0;

SELECT CASE WHEN DATABASE()=@expected_database THEN 'PASS' ELSE 'STOP' END AS result,
       'rollback database preflight' AS check_name, DATABASE() AS actual_database;

-- Preferred production rollback: restore the pre-deployment backup, roll back
-- application code, and reconcile payroll transactions created after the patch.
-- DDL auto-commit means a later SQL failure cannot be treated as atomic.

-- The following optional operation removes only the three newly introduced
-- role assignments. It is disabled unless explicitly enabled and reviewed.
DELIMITER //
DROP PROCEDURE IF EXISTS ca_safe_role_rollback//
CREATE PROCEDURE ca_safe_role_rollback()
BEGIN
    IF DATABASE() <> @expected_database THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Wrong database for rollback.';
    END IF;
    IF @confirm_safe_rollback = 1 THEN
        DELETE rhp FROM role_has_permissions rhp
        JOIN roles r ON r.id=rhp.role_id AND r.guard_name='web'
        JOIN permissions p ON p.id=rhp.permission_id AND p.guard_name='web'
        WHERE (r.name='employee' AND p.name='employee cash advance additional deduction request')
           OR (r.name='admin' AND p.name IN ('transaction cash advance additional deduction approve','transaction cash advance additional deduction reject'));
        DELETE p FROM permissions p
        WHERE p.guard_name='web'
          AND p.name IN ('employee cash advance additional deduction request',
                         'transaction cash advance additional deduction approve',
                         'transaction cash advance additional deduction reject')
          AND NOT EXISTS (SELECT 1 FROM role_has_permissions rhp WHERE rhp.permission_id=p.id)
          AND NOT EXISTS (SELECT 1 FROM model_has_permissions mhp WHERE mhp.permission_id=p.id);
        DELETE FROM migrations
        WHERE migration IN ('2026_08_01_000001_add_flexible_cash_advance_amortization',
                            '2026_08_01_000002_add_cash_advance_attempt_breakdown',
                            '2026_08_01_000003_add_payroll_run_key_to_payrelease',
                            '2026_08_01_000004_add_additional_deduction_review_fields',
                            '2026_08_01_000005_add_projected_additional_schedule_amounts',
                            '2026_08_02_000006_correct_cash_advance_payroll_frequency');
    END IF;
END//
DELIMITER ;
CALL ca_safe_role_rollback();
DROP PROCEDURE IF EXISTS ca_safe_role_rollback;

-- MANUAL REVIEW REQUIRED — DATA LOSS RISK.
-- Do not uncomment after feature data exists. These statements are examples
-- only and are intentionally inactive:
-- ALTER TABLE employee_account_charge_schedules DROP INDEX eac_schedule_installment_unique;
-- ALTER TABLE employee_account_charge_schedules DROP INDEX eac_sched_coverage_idx;
-- ALTER TABLE employee_account_charge_deductions DROP INDEX eac_deduction_schedule_run_unique;
-- ALTER TABLE payrelease DROP INDEX payrelease_run_key_idx;
-- ALTER TABLE employee_account_charges DROP INDEX eac_deduction_frequency_idx;
-- ALTER TABLE employee_account_charges DROP COLUMN deduction_frequency;
-- ALTER TABLE employee_account_charges DROP COLUMN start_deduction_date;
-- ALTER TABLE employee_account_charge_schedules DROP COLUMN scheduled_deduction_date;
-- DROP TABLE cash_advance_additional_deduction_requests;
-- These can destroy traceability, projected plans, or request history.

SELECT 'INFO' AS result,
       'No destructive schema rollback was executed; restore the backup for full rollback.' AS message;
