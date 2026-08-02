-- Read-only verification for the combined Cash Advance / Retention patch.
-- MariaDB 10.5. Review every FAIL and every non-zero warning.
SET @expected_database = 'hrmispayroll';
SELECT IF(DATABASE()=@expected_database,'PASS','FAIL') AS result, DATABASE() AS database_name, VERSION() AS version;

SELECT required_table, IF(COUNT(t.table_name)=1,'PASS','FAIL') AS result
FROM (SELECT 'cash_advances' required_table UNION ALL SELECT 'employee_account_charges' UNION ALL SELECT 'employee_account_charge_schedules' UNION ALL SELECT 'employee_account_charge_deductions' UNION ALL SELECT 'employee_account_charge_histories' UNION ALL SELECT 'cash_advance_additional_deduction_requests' UNION ALL SELECT 'employee_retention_requests' UNION ALL SELECT 'employee_retention_request_histories' UNION ALL SELECT 'employee_retention_settings' UNION ALL SELECT 'employee_retention_transactions' UNION ALL SELECT 'employee_retention_withdrawal_requests' UNION ALL SELECT 'employee_retention_stop_requests' UNION ALL SELECT 'payrelease' UNION ALL SELECT 'permissions' UNION ALL SELECT 'roles' UNION ALL SELECT 'role_has_permissions' UNION ALL SELECT 'migrations') required
LEFT JOIN information_schema.tables t ON t.table_schema=DATABASE() AND t.table_name=required.required_table
GROUP BY required_table ORDER BY required_table;

SELECT table_name,column_name,column_type,is_nullable,column_default
FROM information_schema.columns
WHERE table_schema=DATABASE() AND table_name IN ('employee_account_charges','employee_account_charge_schedules','employee_account_charge_deductions','cash_advance_additional_deduction_requests','employee_retention_requests','employee_retention_settings','employee_retention_transactions','employee_retention_stop_requests','payrelease')
AND column_name IN ('deduction_frequency','amortization_basis','start_deduction_date','installment_sequence','scheduled_deduction_date','payroll_run_key','base_due_amount','additional_due_amount','carryover_amount','attempted_amount','approved_effective_date','reviewer_remarks','retention_setting_id','stopped_at','stop_request_id','employee_account_charge_id','employee_account_charge_schedule_id','charge_source_type','employee_retention_transaction_id','retention_source_type')
ORDER BY table_name,ordinal_position;

SELECT table_name,index_name,non_unique,GROUP_CONCAT(column_name ORDER BY seq_in_index SEPARATOR ',') ordered_columns
FROM information_schema.statistics
WHERE table_schema=DATABASE() AND table_name IN ('employee_account_charges','employee_account_charge_schedules','employee_account_charge_deductions','cash_advance_additional_deduction_requests','employee_retention_settings','employee_retention_transactions','employee_retention_stop_requests','payrelease')
GROUP BY table_name,index_name,non_unique ORDER BY table_name,index_name;

SELECT 'PASS' result,'legacy-to-frequency mapping' check_name,COUNT(*) rows_found FROM employee_account_charges WHERE deduction_frequency IS NULL OR deduction_frequency IN ('semi_monthly','monthly_month_end');
SELECT IF(COUNT(*)=0,'PASS','FAIL') result,'unknown Cash Advance frequency' check_name,COUNT(*) rows_found FROM employee_account_charges WHERE source_type='cash_advance' AND deduction_frequency IS NOT NULL AND deduction_frequency NOT IN ('semi_monthly','monthly_month_end');
SELECT IF(COUNT(*)=0,'PASS','FAIL') result,'duplicate projected schedule identity' check_name,COUNT(*) duplicate_groups FROM (SELECT employee_account_charge_id,installment_sequence FROM employee_account_charge_schedules WHERE installment_sequence IS NOT NULL GROUP BY employee_account_charge_id,installment_sequence HAVING COUNT(*)>1) x;
SELECT IF(COUNT(*)=0,'PASS','FAIL') result,'duplicate payroll attempt identity' check_name,COUNT(*) duplicate_groups FROM (SELECT employee_account_charge_id,employee_account_charge_schedule_id,payroll_run_key FROM employee_account_charge_deductions WHERE payroll_run_key IS NOT NULL GROUP BY employee_account_charge_id,employee_account_charge_schedule_id,payroll_run_key HAVING COUNT(*)>1) x;
SELECT IF(COUNT(*)=0,'PASS','FAIL') result,'invalid zero dates' check_name,COUNT(*) rows_found FROM employee_account_charge_schedules WHERE scheduled_deduction_date='0000-00-00' OR due_date='0000-00-00';
SELECT IF(COUNT(*)=0,'PASS','FAIL') result,'Retention withdrawal payrelease linkage' check_name,COUNT(*) rows_found FROM payrelease WHERE retention_source_type='retention_withdrawal' OR employee_retention_transaction_id IN (SELECT id FROM employee_retention_transactions WHERE transaction_type='withdrawal');

SELECT p.name,p.guard_name,IF(p.id IS NULL,'FAIL','PASS') result FROM (SELECT 'employee cash advance additional deduction request' name UNION ALL SELECT 'transaction cash advance additional deduction approve' UNION ALL SELECT 'transaction cash advance additional deduction reject' UNION ALL SELECT 'employee retention stop filing' UNION ALL SELECT 'employee retention stop view' UNION ALL SELECT 'operations manager retention stop approvals view' UNION ALL SELECT 'operations manager retention stop approvals approve' UNION ALL SELECT 'operations manager retention stop approvals reject' UNION ALL SELECT 'transaction retention stop requests view' UNION ALL SELECT 'transaction retention stop requests approve' UNION ALL SELECT 'transaction retention stop requests reject') expected LEFT JOIN permissions p ON p.name=expected.name AND p.guard_name='web';

SELECT migration,IF(COUNT(*)=1,'PASS','FAIL') result FROM (SELECT '2026_08_01_000001_add_flexible_cash_advance_amortization' migration UNION ALL SELECT '2026_08_01_000002_add_cash_advance_attempt_breakdown' UNION ALL SELECT '2026_08_01_000003_add_payroll_run_key_to_payrelease' UNION ALL SELECT '2026_08_01_000004_add_additional_deduction_review_fields' UNION ALL SELECT '2026_08_01_000005_add_projected_additional_schedule_amounts' UNION ALL SELECT '2026_08_02_000006_correct_cash_advance_payroll_frequency' UNION ALL SELECT '2026_08_02_000007_add_retention_frequency_and_approval_stages' UNION ALL SELECT '2026_08_02_000008_remove_manager_permissions_from_employee_role' UNION ALL SELECT '2026_08_02_000009_add_retention_concurrency_and_stop_requests') expected LEFT JOIN migrations m ON m.migration=expected.migration GROUP BY migration ORDER BY migration;

SELECT 'INFO' result,'existing row counts' check_name,table_name,table_rows FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name IN ('cash_advances','employee_account_charges','payrelease');
