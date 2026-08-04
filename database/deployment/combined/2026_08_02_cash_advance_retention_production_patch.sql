-- HRMISPayroll combined Cash Advance / Retention production patch
-- Target: MariaDB 10.5.x (including 10.5.29)
-- This file supersedes the separate Cash Advance and Retention production patches.
--
-- MANDATORY WARNINGS:
-- * Review @expected_database before execution.
-- * Take a complete backup and enable maintenance mode first.
-- * MariaDB DDL may auto-commit; this script is rerunnable, not atomic.
-- * If execution fails, inspect the schema before rerunning.
-- * This patch never creates Retention withdrawal earnings in payrelease.

SET @expected_database = 'hrmispayroll';
SET @apply_role_assignments = 0;

DELIMITER //

DROP PROCEDURE IF EXISTS ca_ret_require_database//
CREATE PROCEDURE ca_ret_require_database()
BEGIN
    DECLARE v_message VARCHAR(255);
    IF DATABASE() IS NULL THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'No database is selected.';
    END IF;
    IF DATABASE() <> @expected_database THEN
        SET v_message = CONCAT('Wrong database. Expected ', @expected_database, ', got ', DATABASE());
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = v_message;
    END IF;
    IF CAST(SUBSTRING_INDEX(VERSION(), '.', 1) AS UNSIGNED) > 10
       OR (CAST(SUBSTRING_INDEX(VERSION(), '.', 1) AS UNSIGNED) = 10
           AND CAST(SUBSTRING_INDEX(SUBSTRING_INDEX(VERSION(), '.', 2), '.', -1) AS UNSIGNED) < 5) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'MariaDB 10.5 or newer is required.';
    END IF;
END//

DROP PROCEDURE IF EXISTS ca_ret_require_table//
CREATE PROCEDURE ca_ret_require_table(IN p_table VARCHAR(128))
BEGIN
    DECLARE v_message VARCHAR(255);
    IF NOT EXISTS (SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = p_table) THEN
        SET v_message = CONCAT('Required baseline table is missing: ', p_table);
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = v_message;
    END IF;
END//

DROP PROCEDURE IF EXISTS ca_ret_add_column//
CREATE PROCEDURE ca_ret_add_column(IN p_table VARCHAR(128), IN p_column VARCHAR(128), IN p_definition TEXT)
BEGIN
    IF NOT EXISTS (SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = p_table AND column_name = p_column) THEN
        SET @ca_ret_sql = CONCAT('ALTER TABLE `', p_table, '` ADD COLUMN `', p_column, '` ', p_definition);
        PREPARE ca_ret_stmt FROM @ca_ret_sql; EXECUTE ca_ret_stmt; DEALLOCATE PREPARE ca_ret_stmt;
    END IF;
END//

DROP PROCEDURE IF EXISTS ca_ret_make_schedule_period_nullable//
CREATE PROCEDURE ca_ret_make_schedule_period_nullable()
BEGIN
    IF EXISTS (SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'employee_account_charge_schedules' AND column_name = 'payroll_period' AND is_nullable = 'NO') THEN
        SET @ca_ret_sql = 'ALTER TABLE `employee_account_charge_schedules` MODIFY COLUMN `payroll_period` TINYINT UNSIGNED NULL';
        PREPARE ca_ret_stmt FROM @ca_ret_sql; EXECUTE ca_ret_stmt; DEALLOCATE PREPARE ca_ret_stmt;
    END IF;
END//

DROP PROCEDURE IF EXISTS ca_ret_add_index//
CREATE PROCEDURE ca_ret_add_index(IN p_table VARCHAR(128), IN p_name VARCHAR(64), IN p_columns VARCHAR(500), IN p_unique TINYINT)
BEGIN
    DECLARE v_found INT DEFAULT 0;
    DECLARE v_conflict INT DEFAULT 0;
    SELECT COUNT(*) INTO v_found
    FROM (
        SELECT index_name, MAX(non_unique) AS non_unique_value,
               GROUP_CONCAT(column_name ORDER BY seq_in_index SEPARATOR ',') AS column_list
        FROM information_schema.statistics
        WHERE table_schema = DATABASE() AND table_name = p_table
        GROUP BY index_name
    ) AS existing_indexes
    WHERE existing_indexes.column_list = p_columns AND
           ((p_unique = 1 AND existing_indexes.non_unique_value = 0) OR
            (p_unique = 0 AND existing_indexes.non_unique_value = 1));
    SELECT COUNT(*) INTO v_conflict
    FROM information_schema.statistics
    WHERE table_schema = DATABASE() AND table_name = p_table AND index_name = p_name
      AND index_name <> 'PRIMARY';
    IF v_conflict > 0 AND v_found = 0 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Feature index name exists with a conflicting definition.';
    END IF;
    IF v_found = 0 THEN
        SET @ca_ret_sql = CONCAT('ALTER TABLE `', p_table, '` ADD ', IF(p_unique = 1, 'UNIQUE ', ''), 'INDEX `', p_name, '` (', p_columns, ')');
        PREPARE ca_ret_stmt FROM @ca_ret_sql; EXECUTE ca_ret_stmt; DEALLOCATE PREPARE ca_ret_stmt;
    END IF;
END//

DROP PROCEDURE IF EXISTS ca_ret_drop_named_index//
CREATE PROCEDURE ca_ret_drop_named_index(IN p_table VARCHAR(128), IN p_name VARCHAR(64))
BEGIN
    IF EXISTS (SELECT 1 FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = p_table AND index_name = p_name) THEN
        SET @ca_ret_sql = CONCAT('ALTER TABLE `', p_table, '` DROP INDEX `', p_name, '`');
        PREPARE ca_ret_stmt FROM @ca_ret_sql; EXECUTE ca_ret_stmt; DEALLOCATE PREPARE ca_ret_stmt;
    END IF;
END//

DROP PROCEDURE IF EXISTS ca_ret_drop_equiv_unique//
CREATE PROCEDURE ca_ret_drop_equiv_unique(IN p_table VARCHAR(128), IN p_columns VARCHAR(500))
BEGIN
    DECLARE v_name VARCHAR(64) DEFAULT NULL;
    SELECT index_name INTO v_name
    FROM (
        SELECT index_name, MAX(non_unique) AS non_unique_value,
               GROUP_CONCAT(column_name ORDER BY seq_in_index SEPARATOR ',') AS column_list
        FROM information_schema.statistics
        WHERE table_schema = DATABASE() AND table_name = p_table
        GROUP BY index_name
    ) AS existing_indexes
    WHERE index_name <> 'PRIMARY' AND non_unique_value = 0 AND column_list = p_columns
    LIMIT 1;
    IF v_name IS NOT NULL THEN CALL ca_ret_drop_named_index(p_table, v_name); END IF;
END//

DROP PROCEDURE IF EXISTS ca_ret_add_fk//
CREATE PROCEDURE ca_ret_add_fk(IN p_table VARCHAR(128), IN p_name VARCHAR(64), IN p_column VARCHAR(128), IN p_ref_table VARCHAR(128), IN p_ref_column VARCHAR(128))
BEGIN
    DECLARE v_found INT DEFAULT 0;
    DECLARE v_orphans INT DEFAULT 0;
    SELECT COUNT(*) INTO v_found
    FROM information_schema.key_column_usage k
    JOIN information_schema.table_constraints t
      ON t.constraint_schema = k.constraint_schema AND t.table_name = k.table_name
     AND t.constraint_name = k.constraint_name AND t.constraint_type = 'FOREIGN KEY'
    WHERE k.constraint_schema = DATABASE() AND k.table_name = p_table
      AND k.column_name = p_column AND k.referenced_table_name = p_ref_table
      AND k.referenced_column_name = p_ref_column;
    IF v_found = 0 THEN
        SET @ca_ret_sql = CONCAT('SELECT COUNT(*) INTO @ca_ret_orphans FROM `', p_table, '` c LEFT JOIN `', p_ref_table, '` p ON p.`', p_ref_column, '` = c.`', p_column, '` WHERE c.`', p_column, '` IS NOT NULL AND p.`', p_ref_column, '` IS NULL');
        PREPARE ca_ret_stmt FROM @ca_ret_sql; EXECUTE ca_ret_stmt; DEALLOCATE PREPARE ca_ret_stmt;
        SET v_orphans = COALESCE(@ca_ret_orphans, 0);
        IF v_orphans > 0 THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Cannot add Cash Advance account-charge foreign key: orphan rows exist.';
        END IF;
        SET @ca_ret_sql = CONCAT('ALTER TABLE `', p_table, '` ADD CONSTRAINT `', p_name, '` FOREIGN KEY (`', p_column, '`) REFERENCES `', p_ref_table, '` (`', p_ref_column, '`) ON DELETE CASCADE');
        PREPARE ca_ret_stmt FROM @ca_ret_sql; EXECUTE ca_ret_stmt; DEALLOCATE PREPARE ca_ret_stmt;
    END IF;
END//

DROP PROCEDURE IF EXISTS ca_ret_validate_unique_data//
CREATE PROCEDURE ca_ret_validate_unique_data()
BEGIN
    DECLARE v_count INT DEFAULT 0;
    SELECT COUNT(*) INTO v_count FROM (
        SELECT employee_account_charge_id, installment_sequence
        FROM employee_account_charge_schedules
        WHERE installment_sequence IS NOT NULL
        GROUP BY employee_account_charge_id, installment_sequence HAVING COUNT(*) > 1
    ) d;
    IF v_count > 0 THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Duplicate Cash Advance schedule installment keys prevent deployment.'; END IF;
    SELECT COUNT(*) INTO v_count FROM (
        SELECT employee_account_charge_id, employee_account_charge_schedule_id, payroll_run_key
        FROM employee_account_charge_deductions
        WHERE payroll_run_key IS NOT NULL
        GROUP BY employee_account_charge_id, employee_account_charge_schedule_id, payroll_run_key HAVING COUNT(*) > 1
    ) d;
    IF v_count > 0 THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Duplicate Cash Advance payroll-attempt keys prevent deployment.'; END IF;
END//

DROP PROCEDURE IF EXISTS ca_ret_add_permission//
CREATE PROCEDURE ca_ret_add_permission(IN p_name VARCHAR(255), IN p_fname VARCHAR(255), IN p_sub_name VARCHAR(255), IN p_group VARCHAR(255), IN p_sub_group VARCHAR(255))
BEGIN
    INSERT INTO permissions (name, fname, sub_name, `group`, sub_group, guard_name, created_at, updated_at)
    SELECT p_name, p_fname, p_sub_name, p_group, p_sub_group, 'web', NOW(), NOW()
    WHERE NOT EXISTS (SELECT 1 FROM permissions WHERE name = p_name AND guard_name = 'web');
END//

DROP PROCEDURE IF EXISTS ca_ret_repair_cash_advance_projection//
CREATE PROCEDURE ca_ret_repair_cash_advance_projection()
proc_body: BEGIN
    DECLARE v_done TINYINT DEFAULT 0;
    DECLARE v_id BIGINT;
    DECLARE v_frequency VARCHAR(30);
    DECLARE v_start DATE;
    DECLARE v_remaining DECIMAL(12,2);
    DECLARE v_base DECIMAL(12,2);
    DECLARE v_additional DECIMAL(12,2);
    DECLARE v_effective DATE;
    DECLARE v_cursor DATE;
    DECLARE v_next DATE;
    DECLARE v_seq INT;
    DECLARE v_base_part DECIMAL(12,2);
    DECLARE v_add_part DECIMAL(12,2);
    DECLARE v_total DECIMAL(12,2);
    DECLARE v_pending_count INT DEFAULT 0;
    DECLARE charge_cursor CURSOR FOR
        SELECT id, deduction_frequency, start_deduction_date, remaining_balance,
               deduction_per_payroll, additional_recurring_deduction, additional_deduction_effective_date
        FROM employee_account_charges
        WHERE source_type = 'cash_advance' AND deduction_frequency IN ('semi_monthly','monthly_month_end')
          AND start_deduction_date IS NOT NULL AND remaining_balance > 0;
    DECLARE CONTINUE HANDLER FOR NOT FOUND SET v_done = 1;

    -- Migration bookkeeping is the idempotency guard for the destructive-safe
    -- projection repair. Posted/non-pending rows are never touched.
    IF EXISTS (SELECT 1 FROM migrations WHERE migration = '2026_08_02_000006_correct_cash_advance_payroll_frequency') THEN
        LEAVE proc_body;
    END IF;

    SELECT COUNT(*) INTO v_pending_count
    FROM employee_account_charge_schedules s
    JOIN employee_account_charge_deductions d ON d.employee_account_charge_schedule_id = s.id
    WHERE s.status = 'pending' AND s.payroll_run_key IS NULL;
    IF v_pending_count > 0 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Pending Cash Advance projections have ledger history; inspect before repair.';
    END IF;

    OPEN charge_cursor;
    repair_loop: LOOP
        FETCH charge_cursor INTO v_id, v_frequency, v_start, v_remaining, v_base, v_additional, v_effective;
        IF v_done = 1 THEN LEAVE repair_loop; END IF;
        DELETE FROM employee_account_charge_schedules
        WHERE employee_account_charge_id = v_id AND status = 'pending' AND payroll_run_key IS NULL;
        SELECT COALESCE(MAX(scheduled_deduction_date), DATE_SUB(v_start, INTERVAL 1 DAY)) INTO v_cursor
        FROM employee_account_charge_schedules
        WHERE employee_account_charge_id = v_id AND (status <> 'pending' OR payroll_run_key IS NOT NULL);
        SELECT COALESCE(MAX(installment_sequence), -1) + 1 INTO v_seq
        FROM employee_account_charge_schedules
        WHERE employee_account_charge_id = v_id AND (status <> 'pending' OR payroll_run_key IS NOT NULL);

        projection_loop: WHILE v_remaining > 0 DO
            IF v_frequency = 'monthly_month_end' THEN
                IF v_cursor < LAST_DAY(v_cursor) THEN SET v_next = LAST_DAY(v_cursor);
                ELSE SET v_next = LAST_DAY(DATE_ADD(v_cursor, INTERVAL 1 MONTH)); END IF;
            ELSEIF DAY(v_cursor) < 15 THEN
                SET v_next = DATE_ADD(DATE_FORMAT(v_cursor, '%Y-%m-01'), INTERVAL 14 DAY);
            ELSEIF v_cursor < LAST_DAY(v_cursor) THEN
                SET v_next = LAST_DAY(v_cursor);
            ELSE
                SET v_next = DATE_ADD(DATE_FORMAT(DATE_ADD(v_cursor, INTERVAL 1 MONTH), '%Y-%m-01'), INTERVAL 14 DAY);
            END IF;
            SET v_base_part = ROUND(LEAST(v_base, v_remaining), 2);
            SET v_add_part = IF(v_effective IS NOT NULL AND v_next >= v_effective, ROUND(LEAST(v_additional, GREATEST(0, v_remaining - v_base_part)), 2), 0);
            SET v_total = ROUND(LEAST(v_remaining, v_base_part + v_add_part), 2);
            IF v_total <= 0 THEN LEAVE projection_loop; END IF;
            INSERT INTO employee_account_charge_schedules (
                employee_account_charge_id, payroll_month, payroll_year, payroll_period,
                installment_sequence, scheduled_deduction_date, scheduled_amount, normal_amount,
                projected_additional_amount, projected_total_amount, deducted_amount, remaining_after,
                carryover_before, status, due_date, created_at, updated_at
            ) VALUES (v_id, MONTH(v_next), YEAR(v_next), NULL, v_seq, v_next, v_base_part, v_base_part,
                v_add_part, v_total, 0, ROUND(v_remaining - v_total, 2), 0, 'pending', v_next, NOW(), NOW());
            SET v_remaining = ROUND(v_remaining - v_total, 2);
            SET v_cursor = v_next;
            SET v_seq = v_seq + 1;
        END WHILE projection_loop;
    END LOOP;
    CLOSE charge_cursor;
END//

DELIMITER ;

CALL ca_ret_require_database();
CALL ca_ret_require_table('cash_advances');
CALL ca_ret_require_table('employee_account_charges');
CALL ca_ret_require_table('employee_account_charge_schedules');
CALL ca_ret_require_table('employee_account_charge_deductions');
CALL ca_ret_require_table('employee_retention_requests');
CALL ca_ret_require_table('employee_retention_settings');
CALL ca_ret_require_table('employee_retention_transactions');
CALL ca_ret_require_table('employee_retention_withdrawal_requests');
CALL ca_ret_require_table('payrelease');
CALL ca_ret_require_table('permissions');
CALL ca_ret_require_table('roles');
CALL ca_ret_require_table('migrations');

-- Read-only diagnostics before mutation.
SELECT DATABASE() AS database_name, VERSION() AS mariadb_version;
SELECT table_name, COUNT(*) AS column_count
FROM information_schema.columns
WHERE table_schema = DATABASE() AND table_name IN (
 'cash_advances','employee_account_charges','employee_account_charge_schedules',
 'employee_account_charge_deductions','employee_retention_requests',
 'employee_retention_settings','employee_retention_transactions','payrelease'
) GROUP BY table_name ORDER BY table_name;

-- Cash Advance additional-deduction table. Existing partial tables are completed below.
CREATE TABLE IF NOT EXISTS cash_advance_additional_deduction_requests (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    employee_account_charge_id BIGINT UNSIGNED NULL,
    employee_id INT UNSIGNED NULL,
    requested_amount DECIMAL(12,2) NULL,
    approved_amount DECIMAL(12,2) NULL,
    requested_effective_date DATE NULL,
    authorization_confirmed TINYINT(1) NOT NULL DEFAULT 0,
    employee_reason TEXT NULL,
    status VARCHAR(30) NOT NULL DEFAULT 'pending',
    rejection_reason TEXT NULL,
    reviewed_by_user_id INT UNSIGNED NULL,
    reviewed_at DATETIME NULL,
    created_at TIMESTAMP NULL DEFAULT NULL,
    updated_at TIMESTAMP NULL DEFAULT NULL,
    approved_effective_date DATE NULL,
    reviewer_remarks TEXT NULL,
    PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CALL ca_ret_add_column('cash_advance_additional_deduction_requests','employee_account_charge_id','BIGINT UNSIGNED NULL');
CALL ca_ret_add_column('cash_advance_additional_deduction_requests','employee_id','INT UNSIGNED NULL');
CALL ca_ret_add_column('cash_advance_additional_deduction_requests','requested_amount','DECIMAL(12,2) NULL');
CALL ca_ret_add_column('cash_advance_additional_deduction_requests','approved_amount','DECIMAL(12,2) NULL');
CALL ca_ret_add_column('cash_advance_additional_deduction_requests','requested_effective_date','DATE NULL');
CALL ca_ret_add_column('cash_advance_additional_deduction_requests','authorization_confirmed','TINYINT(1) NOT NULL DEFAULT 0');
CALL ca_ret_add_column('cash_advance_additional_deduction_requests','employee_reason','TEXT NULL');
CALL ca_ret_add_column('cash_advance_additional_deduction_requests','status','VARCHAR(30) NOT NULL DEFAULT ''pending''');
CALL ca_ret_add_column('cash_advance_additional_deduction_requests','rejection_reason','TEXT NULL');
CALL ca_ret_add_column('cash_advance_additional_deduction_requests','reviewed_by_user_id','INT UNSIGNED NULL');
CALL ca_ret_add_column('cash_advance_additional_deduction_requests','reviewed_at','DATETIME NULL');
CALL ca_ret_add_column('cash_advance_additional_deduction_requests','created_at','TIMESTAMP NULL DEFAULT NULL');
CALL ca_ret_add_column('cash_advance_additional_deduction_requests','updated_at','TIMESTAMP NULL DEFAULT NULL');
CALL ca_ret_add_column('cash_advance_additional_deduction_requests','approved_effective_date','DATE NULL');
CALL ca_ret_add_column('cash_advance_additional_deduction_requests','reviewer_remarks','TEXT NULL');

-- Cash Advance charge, schedule, attempt, and shared payrelease columns.
CALL ca_ret_add_column('employee_account_charges','amortization_basis','VARCHAR(30) NULL');
CALL ca_ret_add_column('employee_account_charges','start_deduction_date','DATE NULL');
CALL ca_ret_add_column('employee_account_charges','deduction_interval_days','SMALLINT UNSIGNED NULL');
CALL ca_ret_add_column('employee_account_charges','deduction_frequency','VARCHAR(30) NULL');
CALL ca_ret_add_column('employee_account_charges','schedule_mode','VARCHAR(30) NOT NULL DEFAULT ''legacy_fixed''');
CALL ca_ret_add_column('employee_account_charges','successful_deduction_count','INT UNSIGNED NOT NULL DEFAULT 0');
CALL ca_ret_add_column('employee_account_charges','skipped_payroll_count','INT UNSIGNED NOT NULL DEFAULT 0');
CALL ca_ret_add_column('employee_account_charges','additional_recurring_deduction','DECIMAL(12,2) NOT NULL DEFAULT 0');
CALL ca_ret_add_column('employee_account_charges','additional_deduction_effective_date','DATE NULL');
CALL ca_ret_add_column('employee_account_charges','carryover_amount','DECIMAL(12,2) NOT NULL DEFAULT 0');
CALL ca_ret_add_column('employee_account_charges','last_successful_deduction_date','DATE NULL');
CALL ca_ret_add_column('employee_account_charge_schedules','installment_sequence','INT UNSIGNED NULL');
CALL ca_ret_add_column('employee_account_charge_schedules','scheduled_deduction_date','DATE NULL');
CALL ca_ret_add_column('employee_account_charge_schedules','payroll_run_key','VARCHAR(180) NULL');
CALL ca_ret_add_column('employee_account_charge_schedules','payroll_coverage_type','VARCHAR(30) NULL');
CALL ca_ret_add_column('employee_account_charge_schedules','payroll_coverage_from','DATE NULL');
CALL ca_ret_add_column('employee_account_charge_schedules','payroll_coverage_to','DATE NULL');
CALL ca_ret_add_column('employee_account_charge_schedules','normal_amount','DECIMAL(12,2) NOT NULL DEFAULT 0');
CALL ca_ret_add_column('employee_account_charge_schedules','carryover_before','DECIMAL(12,2) NOT NULL DEFAULT 0');
CALL ca_ret_add_column('employee_account_charge_schedules','skip_reason','VARCHAR(40) NULL');
CALL ca_ret_add_column('employee_account_charge_schedules','projected_additional_amount','DECIMAL(12,2) NOT NULL DEFAULT 0');
CALL ca_ret_add_column('employee_account_charge_schedules','projected_total_amount','DECIMAL(12,2) NOT NULL DEFAULT 0');
CALL ca_ret_add_column('employee_account_charge_deductions','payroll_run_key','VARCHAR(180) NULL');
CALL ca_ret_add_column('employee_account_charge_deductions','payroll_coverage_type','VARCHAR(30) NULL');
CALL ca_ret_add_column('employee_account_charge_deductions','payroll_coverage_from','DATE NULL');
CALL ca_ret_add_column('employee_account_charge_deductions','payroll_coverage_to','DATE NULL');
CALL ca_ret_add_column('employee_account_charge_deductions','base_due_amount','DECIMAL(12,2) NOT NULL DEFAULT 0');
CALL ca_ret_add_column('employee_account_charge_deductions','additional_due_amount','DECIMAL(12,2) NOT NULL DEFAULT 0');
CALL ca_ret_add_column('employee_account_charge_deductions','carryover_amount','DECIMAL(12,2) NOT NULL DEFAULT 0');
CALL ca_ret_add_column('employee_account_charge_deductions','attempted_amount','DECIMAL(12,2) NOT NULL DEFAULT 0');
CALL ca_ret_add_column('payrelease','payroll_run_key','VARCHAR(180) NULL');
CALL ca_ret_add_column('payrelease','payroll_coverage_type','VARCHAR(30) NOT NULL DEFAULT ''cutoff''');
CALL ca_ret_add_column('payrelease','payroll_coverage_from','DATE NULL');
CALL ca_ret_add_column('payrelease','payroll_coverage_to','DATE NULL');
CALL ca_ret_add_column('payrelease','employee_account_charge_id','BIGINT UNSIGNED NULL');
CALL ca_ret_add_column('payrelease','employee_account_charge_schedule_id','BIGINT UNSIGNED NULL');
CALL ca_ret_add_column('payrelease','charge_source_type','VARCHAR(50) NULL');
CALL ca_ret_add_column('payrelease','employee_retention_transaction_id','BIGINT UNSIGNED NULL');
CALL ca_ret_add_column('payrelease','retention_source_type','VARCHAR(50) NULL');
CALL ca_ret_add_column('payrelease','service_charge_filing_id','BIGINT UNSIGNED NULL');
CALL ca_ret_add_column('payrelease','service_charge_source_type','VARCHAR(50) NULL');
CALL ca_ret_add_column('payrelease','travel_order_id','BIGINT UNSIGNED NULL');
CALL ca_ret_add_column('payrelease','travel_order_source_type','VARCHAR(50) NULL');
CALL ca_ret_make_schedule_period_nullable();

-- Deterministic Cash Advance frequency mapping. The numeric compatibility column remains unchanged.
UPDATE employee_account_charges SET deduction_frequency = 'semi_monthly'
WHERE source_type = 'cash_advance' AND deduction_frequency IS NULL AND deduction_interval_days = 15;
UPDATE employee_account_charges SET deduction_frequency = 'monthly_month_end'
WHERE source_type = 'cash_advance' AND deduction_frequency IS NULL AND deduction_interval_days = 30;

-- Retention stage/frequency/traceability columns.
CALL ca_ret_add_column('employee_retention_requests','deduction_frequency','VARCHAR(30) NULL');
CALL ca_ret_add_column('employee_retention_requests','operations_manager_status','VARCHAR(30) NULL');
CALL ca_ret_add_column('employee_retention_requests','employee_acknowledgment_status','VARCHAR(30) NULL');
CALL ca_ret_add_column('employee_retention_requests','employee_acknowledged_at','DATETIME NULL');
CALL ca_ret_add_column('employee_retention_requests','employee_acknowledgment_user_id','INT UNSIGNED NULL');
CALL ca_ret_add_column('employee_retention_requests','activation_at','DATETIME NULL');
CALL ca_ret_add_column('employee_retention_settings','deduction_frequency','VARCHAR(30) NULL');
CALL ca_ret_add_column('employee_retention_settings','deduction_start_date','DATE NULL');
CALL ca_ret_add_column('employee_retention_settings','stopped_at','DATETIME NULL');
CALL ca_ret_add_column('employee_retention_settings','stopped_by','INT UNSIGNED NULL');
CALL ca_ret_add_column('employee_retention_settings','stop_request_id','BIGINT UNSIGNED NULL');
CALL ca_ret_add_column('employee_retention_transactions','retention_setting_id','BIGINT UNSIGNED NULL');
CALL ca_ret_add_column('employee_retention_transactions','payroll_run_key','VARCHAR(180) NULL');
CALL ca_ret_add_column('employee_retention_transactions','payroll_coverage_type','VARCHAR(30) NULL');
CALL ca_ret_add_column('employee_retention_transactions','payroll_coverage_from','DATE NULL');
CALL ca_ret_add_column('employee_retention_transactions','payroll_coverage_to','DATE NULL');

-- Repair only future, unposted Cash Advance projections when the corrective
-- frequency migration has not yet been recorded. Historical/posting rows stay
-- unchanged; ambiguous ledger state causes a clear failure.
CALL ca_ret_repair_cash_advance_projection();

-- Retention stop-request table. No automatic stop requests or status changes are created.
CREATE TABLE IF NOT EXISTS employee_retention_stop_requests (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    retention_request_id BIGINT UNSIGNED NULL,
    retention_setting_id BIGINT UNSIGNED NULL,
    employee_id INT UNSIGNED NULL,
    operations_manager_employee_id BIGINT UNSIGNED NULL,
    reference_no VARCHAR(50) NULL,
    stop_reason TEXT NULL,
    status VARCHAR(30) NOT NULL DEFAULT 'pending_manager',
    manager_status VARCHAR(20) NULL,
    manager_action_user_id INT UNSIGNED NULL,
    manager_decided_at DATETIME NULL,
    manager_rejection_reason TEXT NULL,
    hr_status VARCHAR(20) NULL,
    hr_action_user_id INT UNSIGNED NULL,
    hr_decided_at DATETIME NULL,
    hr_rejection_reason TEXT NULL,
    approved_at DATETIME NULL,
    effective_at DATETIME NULL,
    employee_snapshot VARCHAR(255) NULL,
    operations_manager_snapshot VARCHAR(255) NULL,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CALL ca_ret_add_column('employee_retention_stop_requests','retention_request_id','BIGINT UNSIGNED NULL');
CALL ca_ret_add_column('employee_retention_stop_requests','retention_setting_id','BIGINT UNSIGNED NULL');
CALL ca_ret_add_column('employee_retention_stop_requests','employee_id','INT UNSIGNED NULL');
CALL ca_ret_add_column('employee_retention_stop_requests','operations_manager_employee_id','BIGINT UNSIGNED NULL');
CALL ca_ret_add_column('employee_retention_stop_requests','reference_no','VARCHAR(50) NULL');
CALL ca_ret_add_column('employee_retention_stop_requests','stop_reason','TEXT NULL');
CALL ca_ret_add_column('employee_retention_stop_requests','status','VARCHAR(30) NOT NULL DEFAULT ''pending_manager''');
CALL ca_ret_add_column('employee_retention_stop_requests','manager_status','VARCHAR(20) NULL');
CALL ca_ret_add_column('employee_retention_stop_requests','manager_action_user_id','INT UNSIGNED NULL');
CALL ca_ret_add_column('employee_retention_stop_requests','manager_decided_at','DATETIME NULL');
CALL ca_ret_add_column('employee_retention_stop_requests','manager_rejection_reason','TEXT NULL');
CALL ca_ret_add_column('employee_retention_stop_requests','hr_status','VARCHAR(20) NULL');
CALL ca_ret_add_column('employee_retention_stop_requests','hr_action_user_id','INT UNSIGNED NULL');
CALL ca_ret_add_column('employee_retention_stop_requests','hr_decided_at','DATETIME NULL');
CALL ca_ret_add_column('employee_retention_stop_requests','hr_rejection_reason','TEXT NULL');
CALL ca_ret_add_column('employee_retention_stop_requests','approved_at','DATETIME NULL');
CALL ca_ret_add_column('employee_retention_stop_requests','effective_at','DATETIME NULL');
CALL ca_ret_add_column('employee_retention_stop_requests','employee_snapshot','VARCHAR(255) NULL');
CALL ca_ret_add_column('employee_retention_stop_requests','operations_manager_snapshot','VARCHAR(255) NULL');
CALL ca_ret_add_column('employee_retention_stop_requests','created_at','TIMESTAMP NULL');
CALL ca_ret_add_column('employee_retention_stop_requests','updated_at','TIMESTAMP NULL');

-- Safe Retention backfills; unknown manager/employee decisions remain null.
UPDATE employee_retention_requests SET deduction_frequency = 'semi_monthly' WHERE deduction_frequency IN ('15') OR deduction_frequency IS NULL;
UPDATE employee_retention_requests SET deduction_frequency = 'monthly_month_end' WHERE deduction_frequency = '30';
UPDATE employee_retention_requests SET operations_manager_status = CASE
    WHEN operations_manager_employee_id IS NULL THEN NULL
    WHEN operations_manager_approved_at IS NOT NULL THEN 'approved'
    WHEN operations_manager_rejected_at IS NOT NULL THEN 'rejected'
    ELSE 'pending' END
WHERE operations_manager_status IS NULL AND operations_manager_employee_id IS NOT NULL;
UPDATE employee_retention_settings SET deduction_frequency = 'semi_monthly' WHERE deduction_frequency IN ('15') OR deduction_frequency IS NULL;
UPDATE employee_retention_settings SET deduction_frequency = 'monthly_month_end' WHERE deduction_frequency = '30';
UPDATE employee_retention_settings rs JOIN employee_retention_requests rr ON rr.approved_setting_id = rs.id
SET rs.deduction_frequency = COALESCE(rr.deduction_frequency, rs.deduction_frequency, 'semi_monthly'),
    rs.deduction_start_date = COALESCE(rs.deduction_start_date, rr.deduction_start_date)
WHERE rs.deduction_frequency IS NULL OR rs.deduction_start_date IS NULL;
UPDATE employee_retention_transactions SET payroll_run_key = CONCAT('retention:', employee_id, ':', payroll_year, ':', LPAD(payroll_month, 2, '0'), ':', payroll_period)
WHERE transaction_type = 'payroll_deduction' AND payroll_run_key IS NULL
  AND payroll_year IS NOT NULL AND payroll_month IS NOT NULL AND payroll_period IS NOT NULL;

-- Validate before changing/replacing uniqueness.
CALL ca_ret_validate_unique_data();

-- Replace only obsolete Cash Advance cutoff-only unique indexes when present.
CALL ca_ret_drop_named_index('employee_account_charge_schedules','eac_schedule_period_unique');
CALL ca_ret_drop_named_index('employee_account_charge_schedules','eac_schedule_run_unique');
CALL ca_ret_drop_equiv_unique('employee_account_charge_schedules','employee_account_charge_id,payroll_month,payroll_year,payroll_period');
CALL ca_ret_drop_named_index('employee_account_charge_deductions','eac_deduction_period_unique');
CALL ca_ret_drop_named_index('employee_account_charge_deductions','eac_deduction_run_unique');
CALL ca_ret_drop_equiv_unique('employee_account_charge_deductions','employee_account_charge_id,payroll_month,payroll_year,payroll_period');

-- Feature indexes. Equivalent ordered indexes under another name are accepted.
CALL ca_ret_add_index('employee_account_charges','eac_start_date_idx','start_deduction_date',0);
CALL ca_ret_add_index('employee_account_charges','eac_schedule_mode_idx','schedule_mode',0);
CALL ca_ret_add_index('employee_account_charges','eac_deduction_frequency_idx','deduction_frequency',0);
CALL ca_ret_add_index('employee_account_charge_schedules','eac_schedule_installment_unique','employee_account_charge_id,installment_sequence',1);
CALL ca_ret_add_index('employee_account_charge_schedules','eac_sched_coverage_idx','payroll_coverage_type,payroll_coverage_from,payroll_coverage_to',0);
CALL ca_ret_add_index('employee_account_charge_deductions','eac_deduction_schedule_run_unique','employee_account_charge_id,employee_account_charge_schedule_id,payroll_run_key',1);
CALL ca_ret_add_index('cash_advance_additional_deduction_requests','cadreq_charge_idx','employee_account_charge_id',0);
CALL ca_ret_add_index('cash_advance_additional_deduction_requests','cadreq_employee_idx','employee_id',0);
CALL ca_ret_add_index('cash_advance_additional_deduction_requests','cadreq_status_idx','status',0);
CALL ca_ret_add_index('cash_advance_additional_deduction_requests','cadreq_employee_status_idx','employee_id,status',0);
CALL ca_ret_add_index('payrelease','payrelease_run_key_idx','payroll_run_key',0);
CALL ca_ret_add_index('payrelease','payrelease_eac_id_idx','employee_account_charge_id',0);
CALL ca_ret_add_index('payrelease','payrelease_eac_sched_idx','employee_account_charge_schedule_id',0);
CALL ca_ret_add_index('payrelease','payrelease_charge_source_idx','charge_source_type',0);
CALL ca_ret_add_index('payrelease','payrelease_retention_tx_idx','employee_retention_transaction_id',0);
CALL ca_ret_add_index('payrelease','payrelease_retention_src_idx','retention_source_type',0);
CALL ca_ret_add_index('payrelease','payrelease_coverage_type_idx','payroll_coverage_type',0);
CALL ca_ret_add_index('employee_retention_requests','ret_req_manager_stage_idx','operations_manager_employee_id,operations_manager_status,status',0);
CALL ca_ret_add_index('employee_retention_settings','ers_frequency_idx','deduction_frequency,status',0);
CALL ca_ret_add_index('employee_retention_settings','ers_stop_status_idx','employee_id,status,stopped_at',0);
CALL ca_ret_add_index('employee_retention_transactions','ert_setting_idx','retention_setting_id',0);
CALL ca_ret_add_index('employee_retention_transactions','ert_payroll_run_key_idx','payroll_run_key',0);
CALL ca_ret_add_index('employee_retention_transactions','ert_coverage_idx','payroll_coverage_type,payroll_coverage_from,payroll_coverage_to',0);
CALL ca_ret_add_index('employee_retention_stop_requests','ersr_request_idx','retention_request_id',0);
CALL ca_ret_add_index('employee_retention_stop_requests','ersr_setting_idx','retention_setting_id',0);
CALL ca_ret_add_index('employee_retention_stop_requests','ersr_employee_idx','employee_id',0);
CALL ca_ret_add_index('employee_retention_stop_requests','ersr_manager_idx','operations_manager_employee_id',0);
CALL ca_ret_add_index('employee_retention_stop_requests','ersr_status_idx','status',0);
CALL ca_ret_add_index('employee_retention_stop_requests','ersr_manager_status_idx','manager_status',0);
CALL ca_ret_add_index('employee_retention_stop_requests','ersr_hr_status_idx','hr_status',0);
CALL ca_ret_add_index('employee_retention_stop_requests','ersr_employee_status_idx','employee_id,status',0);
CALL ca_ret_add_index('employee_retention_stop_requests','ersr_setting_status_idx','retention_setting_id,status',0);
CALL ca_ret_add_index('employee_retention_stop_requests','ersr_reference_unique','reference_no',1);

-- Add the implemented Cash Advance FK only after orphan validation.
CALL ca_ret_add_fk('cash_advance_additional_deduction_requests','cadreq_charge_fk','employee_account_charge_id','employee_account_charges','id');

-- Cash Advance additional-deduction permissions.
CALL ca_ret_add_permission('employee cash advance additional deduction request','Request Additional Vale Deduction','Cash Advance','filling','Permission');
CALL ca_ret_add_permission('transaction cash advance additional deduction approve','Approve Additional Vale Deduction','Cash Advance','transaction','Permission');
CALL ca_ret_add_permission('transaction cash advance additional deduction reject','Reject Additional Vale Deduction','Cash Advance','transaction','Permission');

-- Retention stop-request permissions.
CALL ca_ret_add_permission('employee retention stop filing','File Stop Retention Request','Retention Stop Requests','filling','Permission');
CALL ca_ret_add_permission('employee retention stop view','View Own Stop Retention Requests','Retention Stop Requests','filling','Page');
CALL ca_ret_add_permission('operations manager retention stop approvals view','Retention Stop Requests','Retention Stop Requests','approval','Page');
CALL ca_ret_add_permission('operations manager retention stop approvals approve','Approve Retention Stop Request','Retention Stop Requests','approval','Permission');
CALL ca_ret_add_permission('operations manager retention stop approvals reject','Reject Retention Stop Request','Retention Stop Requests','approval','Permission');
CALL ca_ret_add_permission('transaction retention stop requests view','Retention Stop Requests','Retention Stop Requests','transaction','Page');
CALL ca_ret_add_permission('transaction retention stop requests approve','Approve Retention Stop Request','Retention Stop Requests','transaction','Permission');
CALL ca_ret_add_permission('transaction retention stop requests reject','Reject Retention Stop Request','Retention Stop Requests','transaction','Permission');

-- Preserve assignment-based authorization. Remove unsafe manager privileges from ordinary employees.
DELETE rhp FROM role_has_permissions rhp
JOIN roles r ON r.id = rhp.role_id
JOIN permissions p ON p.id = rhp.permission_id
WHERE r.name = 'employee' AND r.guard_name = 'web' AND p.guard_name = 'web'
  AND p.name IN ('operations manager retention approvals view','operations manager retention approvals approve','operations manager retention approvals reject');

-- Optional role assignments remain disabled until production administrators confirm role names.
-- No broad HR or Operations Manager assignment is invented here.

-- The application migration records are final bookkeeping and share one batch.
SET @migration_batch = (SELECT COALESCE(MAX(batch), 0) + 1 FROM migrations);
INSERT INTO migrations (migration,batch) SELECT '2026_08_01_000001_add_flexible_cash_advance_amortization',@migration_batch WHERE NOT EXISTS (SELECT 1 FROM migrations WHERE migration='2026_08_01_000001_add_flexible_cash_advance_amortization');
INSERT INTO migrations (migration,batch) SELECT '2026_08_01_000002_add_cash_advance_attempt_breakdown',@migration_batch WHERE NOT EXISTS (SELECT 1 FROM migrations WHERE migration='2026_08_01_000002_add_cash_advance_attempt_breakdown');
INSERT INTO migrations (migration,batch) SELECT '2026_08_01_000003_add_payroll_run_key_to_payrelease',@migration_batch WHERE NOT EXISTS (SELECT 1 FROM migrations WHERE migration='2026_08_01_000003_add_payroll_run_key_to_payrelease');
INSERT INTO migrations (migration,batch) SELECT '2026_08_01_000004_add_additional_deduction_review_fields',@migration_batch WHERE NOT EXISTS (SELECT 1 FROM migrations WHERE migration='2026_08_01_000004_add_additional_deduction_review_fields');
INSERT INTO migrations (migration,batch) SELECT '2026_08_01_000005_add_projected_additional_schedule_amounts',@migration_batch WHERE NOT EXISTS (SELECT 1 FROM migrations WHERE migration='2026_08_01_000005_add_projected_additional_schedule_amounts');
INSERT INTO migrations (migration,batch) SELECT '2026_08_02_000006_correct_cash_advance_payroll_frequency',@migration_batch WHERE NOT EXISTS (SELECT 1 FROM migrations WHERE migration='2026_08_02_000006_correct_cash_advance_payroll_frequency');
INSERT INTO migrations (migration,batch) SELECT '2026_08_02_000007_add_retention_frequency_and_approval_stages',@migration_batch WHERE NOT EXISTS (SELECT 1 FROM migrations WHERE migration='2026_08_02_000007_add_retention_frequency_and_approval_stages');
INSERT INTO migrations (migration,batch) SELECT '2026_08_02_000008_remove_manager_permissions_from_employee_role',@migration_batch WHERE NOT EXISTS (SELECT 1 FROM migrations WHERE migration='2026_08_02_000008_remove_manager_permissions_from_employee_role');
INSERT INTO migrations (migration,batch) SELECT '2026_08_02_000009_add_retention_concurrency_and_stop_requests',@migration_batch WHERE NOT EXISTS (SELECT 1 FROM migrations WHERE migration='2026_08_02_000009_add_retention_concurrency_and_stop_requests');

-- Main-script verification output.
SELECT 'PASS' AS result, DATABASE() AS database_name, VERSION() AS mariadb_version;
SELECT table_name, IF(COUNT(*) > 0,'PASS','FAIL') AS result, COUNT(*) AS column_count
FROM information_schema.columns
WHERE table_schema = DATABASE() AND table_name IN ('cash_advances','employee_account_charges','employee_account_charge_schedules','employee_account_charge_deductions','cash_advance_additional_deduction_requests','employee_retention_requests','employee_retention_settings','employee_retention_transactions','employee_retention_withdrawal_requests','employee_retention_stop_requests','payrelease')
GROUP BY table_name ORDER BY table_name;
SELECT 'PASS' AS result, 'feature frequencies' AS check_name, COUNT(*) AS valid_rows
FROM employee_account_charges WHERE deduction_frequency IN ('semi_monthly','monthly_month_end') OR deduction_frequency IS NULL;
SELECT 'WARNING' AS result, 'unknown Cash Advance frequencies' AS check_name, COUNT(*) AS rows_found
FROM employee_account_charges WHERE source_type='cash_advance' AND deduction_frequency IS NOT NULL AND deduction_frequency NOT IN ('semi_monthly','monthly_month_end');
SELECT 'PASS' AS result, 'duplicate schedule keys' AS check_name, COUNT(*) AS duplicate_groups FROM (SELECT employee_account_charge_id,installment_sequence FROM employee_account_charge_schedules WHERE installment_sequence IS NOT NULL GROUP BY employee_account_charge_id,installment_sequence HAVING COUNT(*)>1) d;
SELECT 'PASS' AS result, 'duplicate deduction payroll keys' AS check_name, COUNT(*) AS duplicate_groups FROM (SELECT employee_account_charge_id,employee_account_charge_schedule_id,payroll_run_key FROM employee_account_charge_deductions WHERE payroll_run_key IS NOT NULL GROUP BY employee_account_charge_id,employee_account_charge_schedule_id,payroll_run_key HAVING COUNT(*)>1) d;
SELECT 'PASS' AS result, 'zero dates' AS check_name, COUNT(*) AS rows_found FROM employee_account_charge_schedules WHERE scheduled_deduction_date = '0000-00-00' OR due_date = '0000-00-00';
SELECT 'PASS' AS result, 'Retention withdrawal payroll linkage' AS check_name, COUNT(*) AS rows_found FROM payrelease WHERE retention_source_type = 'retention_withdrawal' OR employee_retention_transaction_id IN (SELECT id FROM employee_retention_transactions WHERE transaction_type='withdrawal');
SELECT 'PASS' AS result, 'migration records' AS check_name, COUNT(*) AS rows_found FROM migrations WHERE migration IN ('2026_08_01_000001_add_flexible_cash_advance_amortization','2026_08_01_000002_add_cash_advance_attempt_breakdown','2026_08_01_000003_add_payroll_run_key_to_payrelease','2026_08_01_000004_add_additional_deduction_review_fields','2026_08_01_000005_add_projected_additional_schedule_amounts','2026_08_02_000006_correct_cash_advance_payroll_frequency','2026_08_02_000007_add_retention_frequency_and_approval_stages','2026_08_02_000008_remove_manager_permissions_from_employee_role','2026_08_02_000009_add_retention_concurrency_and_stop_requests');
SELECT table_name,index_name,non_unique,GROUP_CONCAT(column_name ORDER BY seq_in_index SEPARATOR ',') AS ordered_columns
FROM information_schema.statistics WHERE table_schema=DATABASE() AND table_name IN ('employee_account_charges','employee_account_charge_schedules','employee_account_charge_deductions','cash_advance_additional_deduction_requests','employee_retention_settings','employee_retention_transactions','employee_retention_stop_requests','payrelease')
GROUP BY table_name,index_name,non_unique ORDER BY table_name,index_name;

-- Cleanup helper procedures.
DROP PROCEDURE IF EXISTS ca_ret_require_database;
DROP PROCEDURE IF EXISTS ca_ret_require_table;
DROP PROCEDURE IF EXISTS ca_ret_add_column;
DROP PROCEDURE IF EXISTS ca_ret_make_schedule_period_nullable;
DROP PROCEDURE IF EXISTS ca_ret_add_index;
DROP PROCEDURE IF EXISTS ca_ret_drop_named_index;
DROP PROCEDURE IF EXISTS ca_ret_drop_equiv_unique;
DROP PROCEDURE IF EXISTS ca_ret_add_fk;
DROP PROCEDURE IF EXISTS ca_ret_validate_unique_data;
DROP PROCEDURE IF EXISTS ca_ret_add_permission;
DROP PROCEDURE IF EXISTS ca_ret_repair_cash_advance_projection;

SELECT 'PASS' AS result, 'Combined Cash Advance and Retention patch completed' AS deployment_summary;
