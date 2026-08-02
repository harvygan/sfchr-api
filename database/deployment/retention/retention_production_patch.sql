-- Retention forward patch for MariaDB 10.5.x.
-- This package supersedes the earlier single-authorization Retention patch.
-- Review @expected_database and take a backup before execution.
-- This script does not connect to or modify production by itself.
SET @expected_database = 'hrmispayroll';
DELIMITER $$
DROP PROCEDURE IF EXISTS retention_preflight$$
CREATE PROCEDURE retention_preflight()
BEGIN
  IF DATABASE() <> @expected_database THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Wrong database: review @expected_database before running the Retention patch';
  END IF;
  IF NOT EXISTS (SELECT 1 FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name='employee_retention_requests')
     OR NOT EXISTS (SELECT 1 FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name='employee_retention_settings')
     OR NOT EXISTS (SELECT 1 FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name='employee_retention_transactions')
     OR NOT EXISTS (SELECT 1 FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name='payrelease')
     OR NOT EXISTS (SELECT 1 FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name='permissions')
     OR NOT EXISTS (SELECT 1 FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name='migrations') THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Required Retention baseline table is missing';
  END IF;
END$$
CALL retention_preflight()$$
DROP PROCEDURE retention_preflight$$

DROP PROCEDURE IF EXISTS retention_add_column$$
CREATE PROCEDURE retention_add_column(IN p_table VARCHAR(64), IN p_column VARCHAR(64), IN p_definition TEXT)
BEGIN
  IF NOT EXISTS (SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name=p_table AND column_name=p_column) THEN
    SET @retention_sql = CONCAT('ALTER TABLE `', p_table, '` ADD COLUMN `', p_column, '` ', p_definition);
    PREPARE retention_stmt FROM @retention_sql; EXECUTE retention_stmt; DEALLOCATE PREPARE retention_stmt;
  END IF;
END$$
CALL retention_add_column('employee_retention_requests','deduction_frequency','varchar(30) NULL')$$
CALL retention_add_column('employee_retention_requests','operations_manager_status','varchar(30) NULL')$$
CALL retention_add_column('employee_retention_requests','employee_acknowledgment_status','varchar(30) NULL')$$
CALL retention_add_column('employee_retention_requests','employee_acknowledged_at','datetime NULL')$$
CALL retention_add_column('employee_retention_requests','employee_acknowledgment_user_id','int unsigned NULL')$$
CALL retention_add_column('employee_retention_requests','activation_at','datetime NULL')$$
CALL retention_add_column('employee_retention_settings','deduction_frequency','varchar(30) NULL')$$
CALL retention_add_column('employee_retention_settings','deduction_start_date','date NULL')$$
CALL retention_add_column('employee_retention_transactions','payroll_run_key','varchar(180) NULL')$$
CALL retention_add_column('employee_retention_transactions','payroll_coverage_type','varchar(30) NULL')$$
CALL retention_add_column('employee_retention_transactions','payroll_coverage_from','date NULL')$$
CALL retention_add_column('employee_retention_transactions','payroll_coverage_to','date NULL')$$
DROP PROCEDURE retention_add_column$$

DROP PROCEDURE IF EXISTS retention_add_index$$
CREATE PROCEDURE retention_add_index(IN p_table VARCHAR(64), IN p_name VARCHAR(64), IN p_columns VARCHAR(255))
BEGIN
  SET @retention_index_exists = (SELECT COUNT(*) FROM information_schema.statistics WHERE table_schema=DATABASE() AND table_name=p_table AND index_name=p_name);
  IF @retention_index_exists = 0 THEN
    SET @retention_sql = CONCAT('ALTER TABLE `', p_table, '` ADD INDEX `', p_name, '` (', p_columns, ')');
    PREPARE retention_stmt FROM @retention_sql; EXECUTE retention_stmt; DEALLOCATE PREPARE retention_stmt;
  END IF;
END$$
CALL retention_add_index('employee_retention_requests','ret_req_manager_stage_idx','operations_manager_employee_id, operations_manager_status, status')$$
CALL retention_add_index('employee_retention_settings','ers_frequency_idx','deduction_frequency, status')$$
CALL retention_add_index('employee_retention_transactions','ert_payroll_run_key_idx','payroll_run_key')$$
CALL retention_add_index('employee_retention_transactions','ert_coverage_idx','payroll_coverage_type, payroll_coverage_from, payroll_coverage_to')$$
DROP PROCEDURE retention_add_index$$
DELIMITER ;

-- Add per-setting transaction and stop metadata only when absent.
SET @has_col = (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='employee_retention_transactions' AND column_name='retention_setting_id');
SET @sql = IF(@has_col=0,'ALTER TABLE employee_retention_transactions ADD COLUMN retention_setting_id BIGINT UNSIGNED NULL AFTER employee_id','SELECT 1'); PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;
SET @has_idx = (SELECT COUNT(*) FROM information_schema.statistics WHERE table_schema=DATABASE() AND table_name='employee_retention_transactions' AND index_name='ert_setting_idx');
SET @sql = IF(@has_idx=0,'ALTER TABLE employee_retention_transactions ADD INDEX ert_setting_idx (retention_setting_id)','SELECT 1'); PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;
SET @has_col = (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='employee_retention_settings' AND column_name='stopped_at');
SET @sql = IF(@has_col=0,'ALTER TABLE employee_retention_settings ADD COLUMN stopped_at DATETIME NULL AFTER ended_at','SELECT 1'); PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;
SET @has_col = (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='employee_retention_settings' AND column_name='stopped_by');
SET @sql = IF(@has_col=0,'ALTER TABLE employee_retention_settings ADD COLUMN stopped_by INT UNSIGNED NULL AFTER stopped_at','SELECT 1'); PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;
SET @has_col = (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='employee_retention_settings' AND column_name='stop_request_id');
SET @sql = IF(@has_col=0,'ALTER TABLE employee_retention_settings ADD COLUMN stop_request_id BIGINT UNSIGNED NULL AFTER stopped_by','SELECT 1'); PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;
SET @has_idx = (SELECT COUNT(*) FROM information_schema.statistics WHERE table_schema=DATABASE() AND table_name='employee_retention_settings' AND index_name='ers_stop_status_idx');
SET @sql = IF(@has_idx=0,'ALTER TABLE employee_retention_settings ADD INDEX ers_stop_status_idx (status, stop_request_id)','SELECT 1'); PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;
CREATE TABLE IF NOT EXISTS employee_retention_stop_requests (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
 retention_request_id BIGINT UNSIGNED NOT NULL, retention_setting_id BIGINT UNSIGNED NOT NULL, employee_id INT UNSIGNED NOT NULL,
 operations_manager_employee_id BIGINT UNSIGNED NULL, reference_no VARCHAR(50) NOT NULL, stop_reason TEXT NOT NULL,
 status VARCHAR(30) NOT NULL DEFAULT 'pending_manager', manager_status VARCHAR(20) NULL, manager_action_user_id INT UNSIGNED NULL,
 manager_decided_at DATETIME NULL, manager_rejection_reason TEXT NULL, hr_status VARCHAR(20) NULL, hr_action_user_id INT UNSIGNED NULL,
 hr_decided_at DATETIME NULL, hr_rejection_reason TEXT NULL, approved_at DATETIME NULL, effective_at DATETIME NULL,
 employee_snapshot VARCHAR(255) NULL, operations_manager_snapshot VARCHAR(255) NULL, created_at TIMESTAMP NULL, updated_at TIMESTAMP NULL,
 UNIQUE KEY ersr_reference_unique (reference_no), KEY ersr_setting_status_idx (retention_setting_id,status), KEY ersr_employee_status_idx (employee_id,status), KEY ersr_manager_status_idx (operations_manager_employee_id,manager_status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

UPDATE employee_retention_requests SET deduction_frequency='semi_monthly' WHERE deduction_frequency IS NULL;
UPDATE employee_retention_settings SET deduction_frequency='semi_monthly' WHERE deduction_frequency IS NULL;
UPDATE employee_retention_settings rs JOIN employee_retention_requests rr ON rr.approved_setting_id=rs.id
  SET rs.deduction_frequency=COALESCE(rr.deduction_frequency,'semi_monthly'), rs.deduction_start_date=rr.deduction_start_date
  WHERE rs.deduction_start_date IS NULL OR rs.deduction_frequency IS NULL;
UPDATE employee_retention_transactions SET payroll_run_key=CONCAT('retention:',employee_id,':',payroll_year,'-',LPAD(payroll_month,2,'0'),'-',payroll_period)
  WHERE transaction_type='payroll_deduction' AND payroll_run_key IS NULL AND payroll_year IS NOT NULL AND payroll_month IS NOT NULL AND payroll_period IS NOT NULL;

INSERT INTO permissions (name, fname, sub_name, `group`, sub_group, guard_name, created_at, updated_at)
SELECT x.name, x.fname, x.sub_name, x.grp, x.sub_grp, 'web', NOW(), NOW()
FROM (SELECT 'employee retention filing' name,'Retention Filing' fname,'Retention Filing' sub_name,'retention' grp,'Page' sub_grp
      UNION ALL SELECT 'employee retention filing print','Print Employee Retention Request','Retention Filing','retention','Permission'
      UNION ALL SELECT 'operations manager retention approvals view','Employee Retention Requests','Employee Retention Requests','retention','Page'
      UNION ALL SELECT 'operations manager retention approvals approve','Approve Employee Retention Request','Employee Retention Requests','retention','Permission'
      UNION ALL SELECT 'operations manager retention approvals reject','Reject Employee Retention Request','Employee Retention Requests','retention','Permission'
      UNION ALL SELECT 'report retention print','Print Retention Report','Retention Savings','reports','Permission'
      UNION ALL SELECT 'report retention print settings manage','Manage Retention Print Settings','Retention Savings','reports','Permission'
      UNION ALL SELECT 'employee retention stop filing','File Stop Retention Request','Retention Stop Requests','retention','Permission'
      UNION ALL SELECT 'employee retention stop view','View Own Stop Retention Requests','Retention Stop Requests','retention','Page'
      UNION ALL SELECT 'operations manager retention stop approvals view','Retention Stop Requests','Retention Stop Requests','retention','Page'
      UNION ALL SELECT 'operations manager retention stop approvals approve','Approve Retention Stop Request','Retention Stop Requests','retention','Permission'
      UNION ALL SELECT 'operations manager retention stop approvals reject','Reject Retention Stop Request','Retention Stop Requests','retention','Permission'
      UNION ALL SELECT 'transaction retention stop requests view','Retention Stop Requests','Retention Stop Requests','transaction','Page'
      UNION ALL SELECT 'transaction retention stop requests approve','Approve Retention Stop Request','Retention Stop Requests','transaction','Permission'
      UNION ALL SELECT 'transaction retention stop requests reject','Reject Retention Stop Request','Retention Stop Requests','transaction','Permission') x
WHERE NOT EXISTS (SELECT 1 FROM permissions p WHERE p.name=x.name AND p.guard_name='web');

-- Do not leave Operations Manager approval privileges on the ordinary employee role.
DELETE rhp FROM role_has_permissions rhp
JOIN roles r ON r.id=rhp.role_id
JOIN permissions p ON p.id=rhp.permission_id
WHERE r.name='employee' AND r.guard_name='web'
  AND p.guard_name='web'
  AND p.name IN ('operations manager retention approvals view','operations manager retention approvals approve','operations manager retention approvals reject');

-- Migration bookkeeping is deliberately last because MariaDB DDL auto-commits.
INSERT INTO migrations (migration, batch)
SELECT '2026_08_02_000007_add_retention_frequency_and_approval_stages', COALESCE((SELECT MAX(batch)+1 FROM migrations m),1)
WHERE NOT EXISTS (SELECT 1 FROM migrations WHERE migration='2026_08_02_000007_add_retention_frequency_and_approval_stages');
INSERT INTO migrations (migration, batch)
SELECT '2026_08_02_000008_remove_manager_permissions_from_employee_role', COALESCE((SELECT MAX(batch)+1 FROM migrations m),1)
WHERE NOT EXISTS (SELECT 1 FROM migrations WHERE migration='2026_08_02_000008_remove_manager_permissions_from_employee_role');
INSERT INTO migrations (migration, batch)
SELECT '2026_08_02_000009_add_retention_concurrency_and_stop_requests', COALESCE((SELECT MAX(batch)+1 FROM migrations m),1)
WHERE NOT EXISTS (SELECT 1 FROM migrations WHERE migration='2026_08_02_000009_add_retention_concurrency_and_stop_requests');

SELECT 'Retention patch completed; run retention_verify.sql next.' AS deployment_summary;
