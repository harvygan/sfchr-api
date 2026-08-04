-- Read-only verification for the Cash Advance database deployment.
-- MariaDB 10.5.x. Review @expected_database before running.

SET @expected_database = 'hrmispayroll';

SELECT CASE WHEN DATABASE() = @expected_database THEN 'PASS' ELSE 'FAIL' END AS result,
       'expected database' AS check_name, DATABASE() AS actual_value,
       @expected_database AS expected_value;

SELECT CASE WHEN COUNT(*) = 0 THEN 'PASS' ELSE 'FAIL' END AS result,
       'required baseline tables' AS check_name,
       GROUP_CONCAT(required_table ORDER BY required_table SEPARATOR ', ') AS missing_tables
FROM (
    SELECT 'cash_advances' required_table UNION ALL
    SELECT 'employee_account_charges' UNION ALL
    SELECT 'employee_account_charge_schedules' UNION ALL
    SELECT 'employee_account_charge_deductions' UNION ALL
    SELECT 'employee_account_charge_histories' UNION ALL
    SELECT 'cash_advance_additional_deduction_requests' UNION ALL
    SELECT 'payrelease' UNION ALL SELECT 'payreleasenet' UNION ALL
    SELECT 'cash_advance_print_settings' UNION ALL SELECT 'deduction' UNION ALL
    SELECT 'permissions' UNION ALL SELECT 'roles' UNION ALL
    SELECT 'role_has_permissions' UNION ALL SELECT 'migrations'
) required
LEFT JOIN information_schema.tables t
  ON t.table_schema = DATABASE() AND t.table_name = required.required_table
WHERE t.table_name IS NULL;

SELECT CASE WHEN COUNT(*) = 0 THEN 'PASS' ELSE 'FAIL' END AS result,
       'required columns' AS check_name,
       GROUP_CONCAT(CONCAT(required.table_name, '.', required.column_name) ORDER BY required.table_name, required.column_name SEPARATOR ', ') AS missing_columns
FROM (
    SELECT 'employee_account_charges' table_name, 'start_deduction_date' column_name UNION ALL
    SELECT 'employee_account_charges','deduction_frequency' UNION ALL
    SELECT 'employee_account_charges','deduction_interval_days' UNION ALL
    SELECT 'employee_account_charges','schedule_mode' UNION ALL
    SELECT 'employee_account_charges','additional_recurring_deduction' UNION ALL
    SELECT 'employee_account_charges','carryover_amount' UNION ALL
    SELECT 'employee_account_charge_schedules','installment_sequence' UNION ALL
    SELECT 'employee_account_charge_schedules','scheduled_deduction_date' UNION ALL
    SELECT 'employee_account_charge_schedules','projected_additional_amount' UNION ALL
    SELECT 'employee_account_charge_schedules','projected_total_amount' UNION ALL
    SELECT 'employee_account_charge_deductions','payroll_run_key' UNION ALL
    SELECT 'employee_account_charge_deductions','base_due_amount' UNION ALL
    SELECT 'employee_account_charge_deductions','additional_due_amount' UNION ALL
    SELECT 'employee_account_charge_deductions','carryover_amount' UNION ALL
    SELECT 'employee_account_charge_deductions','attempted_amount' UNION ALL
    SELECT 'payrelease','payroll_run_key' UNION ALL
    SELECT 'cash_advance_additional_deduction_requests','approved_effective_date' UNION ALL
    SELECT 'cash_advance_additional_deduction_requests','reviewer_remarks'
) required
LEFT JOIN information_schema.columns c
  ON c.table_schema = DATABASE() AND c.table_name = required.table_name AND c.column_name = required.column_name
WHERE c.column_name IS NULL;

SELECT CASE WHEN DATA_TYPE = 'tinyint' AND IS_NULLABLE = 'YES' THEN 'PASS' ELSE 'FAIL' END AS result,
       'schedules.payroll_period nullable' AS check_name, DATA_TYPE, IS_NULLABLE
FROM information_schema.columns
WHERE table_schema = DATABASE() AND table_name = 'employee_account_charge_schedules' AND column_name = 'payroll_period';

SELECT table_name, index_name, non_unique,
       GROUP_CONCAT(column_name ORDER BY seq_in_index SEPARATOR ',') AS ordered_columns
FROM information_schema.statistics
WHERE table_schema = DATABASE()
  AND table_name IN ('employee_account_charges','employee_account_charge_schedules',
                     'employee_account_charge_deductions',
                     'cash_advance_additional_deduction_requests','payrelease')
GROUP BY table_name, index_name, non_unique
ORDER BY table_name, index_name;

SELECT CASE WHEN COUNT(*) > 0 THEN 'PASS' ELSE 'FAIL' END AS result,
       'schedule installment uniqueness' AS check_name,
       COUNT(*) AS matching_indexes
FROM (
    SELECT index_name
    FROM information_schema.statistics
    WHERE table_schema = DATABASE() AND table_name = 'employee_account_charge_schedules'
    GROUP BY index_name
    HAVING MAX(non_unique) = 0
       AND GROUP_CONCAT(column_name ORDER BY seq_in_index SEPARATOR ',') = 'employee_account_charge_id,installment_sequence'
) i;

SELECT CASE WHEN COUNT(*) = 0 THEN 'PASS' ELSE 'FAIL' END AS result,
       'invalid cash-advance frequency values' AS check_name, COUNT(*) AS invalid_rows
FROM employee_account_charges
WHERE source_type = 'cash_advance'
  AND deduction_frequency NOT IN ('semi_monthly','monthly_month_end');

SELECT deduction_frequency, COUNT(*) AS charge_count
FROM employee_account_charges
WHERE source_type = 'cash_advance'
GROUP BY deduction_frequency
ORDER BY deduction_frequency;

SELECT CASE WHEN COUNT(*) > 0 THEN 'PASS' ELSE 'FAIL' END AS result,
       'deduction payroll-run uniqueness' AS check_name,
       COUNT(*) AS matching_indexes
FROM (
    SELECT index_name
    FROM information_schema.statistics
    WHERE table_schema = DATABASE() AND table_name = 'employee_account_charge_deductions'
    GROUP BY index_name
    HAVING MAX(non_unique) = 0
       AND GROUP_CONCAT(column_name ORDER BY seq_in_index SEPARATOR ',') = 'employee_account_charge_id,employee_account_charge_schedule_id,payroll_run_key'
) i;

SELECT CASE WHEN COUNT(*) = 0 THEN 'PASS' ELSE 'FAIL' END AS result,
       'obsolete cutoff unique indexes absent' AS check_name, COUNT(*) AS obsolete_indexes
FROM (
    SELECT table_name, index_name
    FROM information_schema.statistics
    WHERE table_schema = DATABASE()
      AND table_name IN ('employee_account_charge_schedules','employee_account_charge_deductions')
    GROUP BY table_name, index_name
    HAVING MAX(non_unique) = 0
       AND GROUP_CONCAT(column_name ORDER BY seq_in_index SEPARATOR ',') = 'employee_account_charge_id,payroll_month,payroll_year,payroll_period'
) old_indexes;

SELECT CASE WHEN COUNT(*) > 0 THEN 'PASS' ELSE 'FAIL' END AS result,
       'additional request account-charge foreign key' AS check_name,
       COUNT(*) AS matching_foreign_keys
FROM information_schema.key_column_usage k
JOIN information_schema.table_constraints t
  ON t.constraint_schema=k.constraint_schema AND t.table_name=k.table_name AND t.constraint_name=k.constraint_name
WHERE k.constraint_schema=DATABASE() AND k.table_name='cash_advance_additional_deduction_requests'
  AND k.column_name='employee_account_charge_id' AND k.referenced_table_name='employee_account_charges'
  AND k.referenced_column_name='id' AND t.constraint_type='FOREIGN KEY';

SELECT CASE WHEN COUNT(*) = 3 THEN 'PASS' ELSE 'FAIL' END AS result,
       'feature permissions' AS check_name, COUNT(*) AS found_permissions
FROM permissions
WHERE guard_name='web' AND name IN (
    'employee cash advance additional deduction request',
    'transaction cash advance additional deduction approve',
    'transaction cash advance additional deduction reject'
);

SELECT name, guard_name, id FROM permissions
WHERE name IN ('employee cash advance additional deduction request',
               'transaction cash advance additional deduction approve',
               'transaction cash advance additional deduction reject')
ORDER BY name;

SELECT r.name AS role_name, r.guard_name, p.name AS permission_name,
       CASE WHEN rhp.role_id IS NULL THEN 'MISSING' ELSE 'PRESENT' END AS assignment
FROM roles r
CROSS JOIN permissions p
LEFT JOIN role_has_permissions rhp ON rhp.role_id=r.id AND rhp.permission_id=p.id
WHERE r.guard_name='web'
  AND r.name IN ('employee','admin')
  AND p.name IN ('employee cash advance additional deduction request',
                 'transaction cash advance additional deduction approve',
                 'transaction cash advance additional deduction reject')
ORDER BY r.name, p.name;

SELECT expected.migration, MAX(m.batch) AS batch,
       CASE WHEN COUNT(m.migration) > 0 THEN 'PRESENT' ELSE 'MISSING' END AS state
FROM (
    SELECT '2026_08_01_000001_add_flexible_cash_advance_amortization' migration UNION ALL
    SELECT '2026_08_01_000002_add_cash_advance_attempt_breakdown' UNION ALL
    SELECT '2026_08_01_000003_add_payroll_run_key_to_payrelease' UNION ALL
    SELECT '2026_08_01_000004_add_additional_deduction_review_fields' UNION ALL
    SELECT '2026_08_01_000005_add_projected_additional_schedule_amounts'
    UNION ALL SELECT '2026_08_02_000006_correct_cash_advance_payroll_frequency'
) expected
LEFT JOIN migrations m ON m.migration=expected.migration
GROUP BY migration, batch
ORDER BY migration;

SELECT CASE WHEN COUNT(*)=0 THEN 'PASS' ELSE 'FAIL' END AS result,
       'duplicate schedule sequence keys' AS check_name, COUNT(*) AS duplicate_groups
FROM (
    SELECT employee_account_charge_id, installment_sequence
    FROM employee_account_charge_schedules
    WHERE installment_sequence IS NOT NULL
    GROUP BY employee_account_charge_id, installment_sequence
    HAVING COUNT(*) > 1
) d;

SELECT CASE WHEN COUNT(*)=0 THEN 'PASS' ELSE 'FAIL' END AS result,
       'duplicate deduction payroll-run keys' AS check_name, COUNT(*) AS duplicate_groups
FROM (
    SELECT employee_account_charge_id, employee_account_charge_schedule_id, payroll_run_key
    FROM employee_account_charge_deductions
    WHERE payroll_run_key IS NOT NULL
    GROUP BY employee_account_charge_id, employee_account_charge_schedule_id, payroll_run_key
    HAVING COUNT(*) > 1
) d;

SELECT CASE WHEN COUNT(*)=0 THEN 'PASS' ELSE 'FAIL' END AS result,
       'invalid zero schedule dates' AS check_name, COUNT(*) AS invalid_rows
FROM employee_account_charge_schedules
WHERE scheduled_deduction_date IS NOT NULL AND YEAR(scheduled_deduction_date)=0;

SELECT CASE WHEN COUNT(*)=0 THEN 'PASS' ELSE 'FAIL' END AS result,
       'orphan additional requests' AS check_name, COUNT(*) AS orphan_rows
FROM cash_advance_additional_deduction_requests r
LEFT JOIN employee_account_charges c ON c.id=r.employee_account_charge_id
WHERE c.id IS NULL;

SELECT 'INFO' AS result, 'existing-row preservation counts' AS check_name,
       (SELECT COUNT(*) FROM cash_advances) AS cash_advances,
       (SELECT COUNT(*) FROM employee_account_charges) AS account_charges,
       (SELECT COUNT(*) FROM payrelease) AS payrelease_rows;
