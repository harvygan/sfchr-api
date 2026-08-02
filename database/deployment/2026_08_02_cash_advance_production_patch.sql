-- HRMISPayroll Cash Advance enhancement deployment patch
-- CORRECTED PACKAGE: supersedes the earlier calendar-day interpretation.
-- Legacy interval 15 maps to semi_monthly; 30 maps to monthly_month_end.
-- Target: MariaDB 10.5.x
-- WARNING: Review @expected_database and @apply_role_assignments before use.
-- WARNING: Take a full backup. MariaDB DDL may auto-commit; this script is rerunnable, not atomic.

SET @expected_database = 'hrmispayroll';
SET @apply_role_assignments = 0;

DELIMITER //

DROP PROCEDURE IF EXISTS ca_require_database//
CREATE PROCEDURE ca_require_database()
BEGIN
    DECLARE v_message VARCHAR(255);
    IF DATABASE() IS NULL THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'No database is selected.';
    END IF;
    IF DATABASE() <> @expected_database THEN
        SET v_message = CONCAT('Wrong database. Expected ', @expected_database, ', got ', DATABASE(), '. Edit @expected_database after review.');
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = v_message;
    END IF;
END//

DROP PROCEDURE IF EXISTS ca_require_table//
CREATE PROCEDURE ca_require_table(IN p_table VARCHAR(128))
BEGIN
    DECLARE v_message VARCHAR(255);
    IF NOT EXISTS (SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = p_table) THEN
        SET v_message = CONCAT('Required baseline table is missing: ', p_table);
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = v_message;
    END IF;
END//

DROP PROCEDURE IF EXISTS ca_add_column//
CREATE PROCEDURE ca_add_column(IN p_table VARCHAR(128), IN p_column VARCHAR(128), IN p_definition TEXT)
BEGIN
    IF NOT EXISTS (SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = p_table AND column_name = p_column) THEN
        SET @ca_sql = CONCAT('ALTER TABLE `', p_table, '` ADD COLUMN `', p_column, '` ', p_definition);
        PREPARE ca_stmt FROM @ca_sql; EXECUTE ca_stmt; DEALLOCATE PREPARE ca_stmt;
    END IF;
END//

DROP PROCEDURE IF EXISTS ca_modify_schedule_period//
CREATE PROCEDURE ca_modify_schedule_period()
BEGIN
    IF EXISTS (SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'employee_account_charge_schedules' AND column_name = 'payroll_period') THEN
        SET @ca_sql = 'ALTER TABLE `employee_account_charge_schedules` MODIFY COLUMN `payroll_period` TINYINT UNSIGNED NULL';
        PREPARE ca_stmt FROM @ca_sql; EXECUTE ca_stmt; DEALLOCATE PREPARE ca_stmt;
    END IF;
END//

DROP PROCEDURE IF EXISTS ca_add_index//
CREATE PROCEDURE ca_add_index(IN p_table VARCHAR(128), IN p_name VARCHAR(128), IN p_columns VARCHAR(500), IN p_unique TINYINT)
BEGIN
    DECLARE v_found INT DEFAULT 0;
    SELECT COUNT(*) INTO v_found
    FROM (
        SELECT index_name, MAX(non_unique) AS non_unique_value, GROUP_CONCAT(column_name ORDER BY seq_in_index SEPARATOR ',') AS column_list
        FROM information_schema.statistics
        WHERE table_schema = DATABASE() AND table_name = p_table
        GROUP BY index_name
    ) AS existing_indexes
    WHERE existing_indexes.index_name = p_name
       OR (existing_indexes.column_list = p_columns AND ((p_unique = 1 AND existing_indexes.non_unique_value = 0) OR p_unique = 0));
    IF v_found = 0 THEN
        SET @ca_sql = CONCAT('ALTER TABLE `', p_table, '` ADD ', IF(p_unique = 1, 'UNIQUE ', ''), 'INDEX `', p_name, '` (', p_columns, ')');
        PREPARE ca_stmt FROM @ca_sql; EXECUTE ca_stmt; DEALLOCATE PREPARE ca_stmt;
    END IF;
END//

DROP PROCEDURE IF EXISTS ca_drop_equivalent_unique//
CREATE PROCEDURE ca_drop_equivalent_unique(IN p_table VARCHAR(128), IN p_columns VARCHAR(500))
BEGIN
    DECLARE v_name VARCHAR(128) DEFAULT NULL;
    SELECT index_name INTO v_name
    FROM (
        SELECT index_name, GROUP_CONCAT(column_name ORDER BY seq_in_index SEPARATOR ',') AS column_list, MAX(non_unique) AS non_unique_value
        FROM information_schema.statistics
        WHERE table_schema = DATABASE() AND table_name = p_table
        GROUP BY index_name
    ) AS existing_indexes
    WHERE existing_indexes.index_name <> 'PRIMARY'
      AND existing_indexes.column_list = p_columns
      AND existing_indexes.non_unique_value = 0
    LIMIT 1;
    IF v_name IS NOT NULL THEN
        SET @ca_sql = CONCAT('ALTER TABLE `', p_table, '` DROP INDEX `', v_name, '`');
        PREPARE ca_stmt FROM @ca_sql; EXECUTE ca_stmt; DEALLOCATE PREPARE ca_stmt;
    END IF;
END//

DROP PROCEDURE IF EXISTS ca_drop_named_index//
CREATE PROCEDURE ca_drop_named_index(IN p_table VARCHAR(128), IN p_name VARCHAR(128))
BEGIN
    IF EXISTS (SELECT 1 FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = p_table AND index_name = p_name) THEN
        SET @ca_sql = CONCAT('ALTER TABLE `', p_table, '` DROP INDEX `', p_name, '`');
        PREPARE ca_stmt FROM @ca_sql; EXECUTE ca_stmt; DEALLOCATE PREPARE ca_stmt;
    END IF;
END//

DROP PROCEDURE IF EXISTS ca_add_fk//
CREATE PROCEDURE ca_add_fk(IN p_table VARCHAR(128), IN p_name VARCHAR(128), IN p_column VARCHAR(128), IN p_ref_table VARCHAR(128), IN p_ref_column VARCHAR(128))
BEGIN
    DECLARE v_found INT DEFAULT 0;
    SELECT COUNT(*) INTO v_found
    FROM information_schema.key_column_usage k
    JOIN information_schema.table_constraints t
      ON t.constraint_schema = k.constraint_schema AND t.table_name = k.table_name AND t.constraint_name = k.constraint_name AND t.constraint_type = 'FOREIGN KEY'
    WHERE k.constraint_schema = DATABASE() AND k.table_name = p_table AND k.column_name = p_column
      AND k.referenced_table_name = p_ref_table AND k.referenced_column_name = p_ref_column;
    IF v_found = 0 THEN
        SET @ca_sql = CONCAT('ALTER TABLE `', p_table, '` ADD CONSTRAINT `', p_name, '` FOREIGN KEY (`', p_column, '`) REFERENCES `', p_ref_table, '` (`', p_ref_column, '`) ON DELETE CASCADE');
        PREPARE ca_stmt FROM @ca_sql; EXECUTE ca_stmt; DEALLOCATE PREPARE ca_stmt;
    END IF;
END//

DROP PROCEDURE IF EXISTS ca_validate_data//
CREATE PROCEDURE ca_validate_data()
BEGIN
    DECLARE v_count INT DEFAULT 0;
    SELECT COUNT(*) INTO v_count FROM cash_advance_additional_deduction_requests r LEFT JOIN employee_account_charges c ON c.id = r.employee_account_charge_id WHERE c.id IS NULL;
    IF v_count > 0 THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Cannot add request foreign key: orphan employee_account_charge_id values exist.'; END IF;
    SELECT COUNT(*) INTO v_count FROM (SELECT employee_account_charge_id, installment_sequence FROM employee_account_charge_schedules WHERE installment_sequence IS NOT NULL GROUP BY employee_account_charge_id, installment_sequence HAVING COUNT(*) > 1) d;
    IF v_count > 0 THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Cannot add schedule unique index: duplicate non-null installment sequences exist.'; END IF;
    SELECT COUNT(*) INTO v_count FROM (SELECT employee_account_charge_id, employee_account_charge_schedule_id, payroll_run_key FROM employee_account_charge_deductions WHERE payroll_run_key IS NOT NULL GROUP BY employee_account_charge_id, employee_account_charge_schedule_id, payroll_run_key HAVING COUNT(*) > 1) d;
    IF v_count > 0 THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Cannot add deduction unique index: duplicate payroll-run keys exist.'; END IF;
END//

DROP PROCEDURE IF EXISTS ca_add_permission//
CREATE PROCEDURE ca_add_permission(IN p_name VARCHAR(255), IN p_fname VARCHAR(255), IN p_sub_name VARCHAR(255), IN p_group VARCHAR(255), IN p_sub_group VARCHAR(255))
BEGIN
    INSERT INTO permissions (name, fname, sub_name, `group`, sub_group, guard_name, created_at, updated_at)
    SELECT p_name, p_fname, p_sub_name, p_group, p_sub_group, 'web', NOW(), NOW()
    WHERE NOT EXISTS (SELECT 1 FROM permissions WHERE name = p_name AND guard_name = 'web');
END//

DROP PROCEDURE IF EXISTS ca_assign_role_permission//
CREATE PROCEDURE ca_assign_role_permission(IN p_role VARCHAR(255), IN p_permission VARCHAR(255))
BEGIN
    DECLARE v_role_id BIGINT DEFAULT NULL;
    DECLARE v_permission_id BIGINT DEFAULT NULL;
    SELECT id INTO v_role_id FROM roles WHERE name = p_role AND guard_name = 'web' LIMIT 1;
    SELECT id INTO v_permission_id FROM permissions WHERE name = p_permission AND guard_name = 'web' LIMIT 1;
    IF v_role_id IS NULL OR v_permission_id IS NULL THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Configured optional role or permission was not found.';
    END IF;
    INSERT INTO role_has_permissions (permission_id, role_id)
    SELECT v_permission_id, v_role_id
    WHERE NOT EXISTS (SELECT 1 FROM role_has_permissions WHERE permission_id = v_permission_id AND role_id = v_role_id);
END//

DROP PROCEDURE IF EXISTS ca_apply_optional_roles//
CREATE PROCEDURE ca_apply_optional_roles()
BEGIN
    IF @apply_role_assignments = 1 THEN
        CALL ca_assign_role_permission('employee','employee cash advance additional deduction request');
        CALL ca_assign_role_permission('admin','transaction cash advance additional deduction approve');
        CALL ca_assign_role_permission('admin','transaction cash advance additional deduction reject');
    END IF;
END//

DROP PROCEDURE IF EXISTS ca_repair_frequency_projections//
CREATE PROCEDURE ca_repair_frequency_projections()
BEGIN
    DECLARE v_done TINYINT DEFAULT 0;
    DECLARE v_charge_id BIGINT;
    DECLARE v_frequency VARCHAR(30);
    DECLARE v_start_date DATE;
    DECLARE v_remaining DECIMAL(12,2);
    DECLARE v_base DECIMAL(12,2);
    DECLARE v_additional DECIMAL(12,2);
    DECLARE v_effective_date DATE;
    DECLARE v_cursor DATE;
    DECLARE v_next DATE;
    DECLARE v_sequence INT;
    DECLARE v_base_part DECIMAL(12,2);
    DECLARE v_add_part DECIMAL(12,2);
    DECLARE v_total DECIMAL(12,2);
    DECLARE v_count INT DEFAULT 0;
    DECLARE charge_cursor CURSOR FOR
        SELECT id, deduction_frequency, start_deduction_date, remaining_balance,
               deduction_per_payroll, additional_recurring_deduction,
               additional_deduction_effective_date
        FROM employee_account_charges
        WHERE source_type = 'cash_advance'
          AND deduction_frequency IN ('semi_monthly','monthly_month_end')
          AND start_deduction_date IS NOT NULL
          AND remaining_balance > 0;
    DECLARE CONTINUE HANDLER FOR NOT FOUND SET v_done = 1;

    SELECT COUNT(*) INTO v_count
    FROM employee_account_charge_schedules s
    JOIN employee_account_charge_deductions d ON d.employee_account_charge_schedule_id = s.id
    WHERE s.status = 'pending' AND s.payroll_run_key IS NULL;
    IF v_count > 0 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Cannot rebuild pending projections because a pending schedule has deduction ledger history.';
    END IF;

    OPEN charge_cursor;
    charge_loop: LOOP
        FETCH charge_cursor INTO v_charge_id, v_frequency, v_start_date, v_remaining, v_base, v_additional, v_effective_date;
        IF v_done = 1 THEN LEAVE charge_loop; END IF;

        DELETE s FROM employee_account_charge_schedules s
        WHERE s.employee_account_charge_id = v_charge_id
          AND s.status = 'pending'
          AND s.payroll_run_key IS NULL;

        SELECT COALESCE(MAX(scheduled_deduction_date), DATE_SUB(v_start_date, INTERVAL 1 DAY))
          INTO v_cursor
        FROM employee_account_charge_schedules
        WHERE employee_account_charge_id = v_charge_id
          AND (status <> 'pending' OR payroll_run_key IS NOT NULL);

        SELECT COALESCE(MAX(installment_sequence), -1) + 1 INTO v_sequence
        FROM employee_account_charge_schedules
        WHERE employee_account_charge_id = v_charge_id
          AND (status <> 'pending' OR payroll_run_key IS NOT NULL);

        SET v_remaining = ROUND(v_remaining, 2);
        projection_loop: WHILE v_remaining > 0 DO
            IF v_frequency = 'monthly_month_end' THEN
                IF v_cursor < LAST_DAY(v_cursor) THEN
                    SET v_next = LAST_DAY(v_cursor);
                ELSE
                    SET v_next = LAST_DAY(DATE_ADD(v_cursor, INTERVAL 1 MONTH));
                END IF;
            ELSEIF DAY(v_cursor) < 15 THEN
                SET v_next = DATE_ADD(DATE_FORMAT(v_cursor, '%Y-%m-01'), INTERVAL 14 DAY);
            ELSEIF v_cursor < LAST_DAY(v_cursor) THEN
                SET v_next = LAST_DAY(v_cursor);
            ELSE
                SET v_next = DATE_ADD(DATE_FORMAT(DATE_ADD(v_cursor, INTERVAL 1 MONTH), '%Y-%m-01'), INTERVAL 14 DAY);
            END IF;

            SET v_base_part = ROUND(LEAST(v_base, v_remaining), 2);
            SET v_add_part = IF(v_effective_date IS NOT NULL AND v_next >= v_effective_date,
                ROUND(LEAST(v_additional, GREATEST(0, v_remaining - v_base_part)), 2), 0);
            SET v_total = ROUND(LEAST(v_remaining, v_base_part + v_add_part), 2);
            IF v_total <= 0 THEN LEAVE projection_loop; END IF;

            INSERT INTO employee_account_charge_schedules (
                employee_account_charge_id, payroll_month, payroll_year, payroll_period,
                installment_sequence, scheduled_deduction_date, scheduled_amount,
                normal_amount, projected_additional_amount, projected_total_amount,
                deducted_amount, remaining_after, carryover_before, status, due_date,
                created_at, updated_at
            ) VALUES (
                v_charge_id, MONTH(v_next), YEAR(v_next), NULL, v_sequence, v_next,
                v_base_part, v_base_part, v_add_part, v_total, 0,
                ROUND(v_remaining - v_total, 2), 0, 'pending', v_next, NOW(), NOW()
            );

            SET v_remaining = ROUND(v_remaining - v_total, 2);
            SET v_cursor = v_next;
            SET v_sequence = v_sequence + 1;
        END WHILE projection_loop;
    END LOOP;
    CLOSE charge_cursor;
END//

DROP PROCEDURE IF EXISTS ca_run_frequency_repair//
CREATE PROCEDURE ca_run_frequency_repair()
BEGIN
    IF NOT EXISTS (SELECT 1 FROM migrations WHERE migration = '2026_08_02_000006_correct_cash_advance_payroll_frequency') THEN
        CALL ca_repair_frequency_projections();
    END IF;
END//

DELIMITER ;

CALL ca_require_database();
CALL ca_require_table('cash_advances');
CALL ca_require_table('employee_account_charges');
CALL ca_require_table('employee_account_charge_schedules');
CALL ca_require_table('employee_account_charge_deductions');
CALL ca_require_table('payrelease');
CALL ca_require_table('permissions');
CALL ca_require_table('migrations');

-- Baseline diagnostics. These are read-only and remain useful in deployment logs.
SELECT DATABASE() AS database_name, VERSION() AS mariadb_version;
SELECT table_name, COUNT(*) AS column_count FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name IN ('cash_advances','employee_account_charges','employee_account_charge_schedules','employee_account_charge_deductions','cash_advance_additional_deduction_requests','payrelease') GROUP BY table_name;
SELECT table_name, index_name, non_unique, GROUP_CONCAT(column_name ORDER BY seq_in_index SEPARATOR ',') AS ordered_columns FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name IN ('employee_account_charges','employee_account_charge_schedules','employee_account_charge_deductions','payrelease') GROUP BY table_name,index_name,non_unique ORDER BY table_name,index_name;

-- Create or complete the additional-deduction request table.
CREATE TABLE IF NOT EXISTS cash_advance_additional_deduction_requests (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    employee_account_charge_id BIGINT UNSIGNED NOT NULL,
    employee_id INT UNSIGNED NOT NULL,
    requested_amount DECIMAL(12,2) NOT NULL,
    approved_amount DECIMAL(12,2) NULL,
    requested_effective_date DATE NOT NULL,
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
CALL ca_add_column('cash_advance_additional_deduction_requests','employee_account_charge_id','BIGINT UNSIGNED NOT NULL');
CALL ca_add_column('cash_advance_additional_deduction_requests','employee_id','INT UNSIGNED NOT NULL');
CALL ca_add_column('cash_advance_additional_deduction_requests','requested_amount','DECIMAL(12,2) NOT NULL');
CALL ca_add_column('cash_advance_additional_deduction_requests','approved_amount','DECIMAL(12,2) NULL');
CALL ca_add_column('cash_advance_additional_deduction_requests','requested_effective_date','DATE NOT NULL');
CALL ca_add_column('cash_advance_additional_deduction_requests','authorization_confirmed','TINYINT(1) NOT NULL DEFAULT 0');
CALL ca_add_column('cash_advance_additional_deduction_requests','employee_reason','TEXT NULL');
CALL ca_add_column('cash_advance_additional_deduction_requests','status','VARCHAR(30) NOT NULL DEFAULT ''pending''');
CALL ca_add_column('cash_advance_additional_deduction_requests','rejection_reason','TEXT NULL');
CALL ca_add_column('cash_advance_additional_deduction_requests','reviewed_by_user_id','INT UNSIGNED NULL');
CALL ca_add_column('cash_advance_additional_deduction_requests','reviewed_at','DATETIME NULL');
CALL ca_add_column('cash_advance_additional_deduction_requests','created_at','TIMESTAMP NULL DEFAULT NULL');
CALL ca_add_column('cash_advance_additional_deduction_requests','updated_at','TIMESTAMP NULL DEFAULT NULL');
CALL ca_add_column('cash_advance_additional_deduction_requests','approved_effective_date','DATE NULL');
CALL ca_add_column('cash_advance_additional_deduction_requests','reviewer_remarks','TEXT NULL');

-- Add the flexible charge, schedule, deduction, and payrelease columns.
CALL ca_add_column('employee_account_charges','amortization_basis','VARCHAR(30) NULL');
CALL ca_add_column('employee_account_charges','start_deduction_date','DATE NULL');
CALL ca_add_column('employee_account_charges','deduction_interval_days','SMALLINT UNSIGNED NULL');
CALL ca_add_column('employee_account_charges','deduction_frequency','VARCHAR(30) NULL');
CALL ca_add_column('employee_account_charges','schedule_mode','VARCHAR(30) NOT NULL DEFAULT ''legacy_fixed''');
CALL ca_add_column('employee_account_charges','successful_deduction_count','INT UNSIGNED NOT NULL DEFAULT 0');
CALL ca_add_column('employee_account_charges','skipped_payroll_count','INT UNSIGNED NOT NULL DEFAULT 0');
CALL ca_add_column('employee_account_charges','additional_recurring_deduction','DECIMAL(12,2) NOT NULL DEFAULT 0');
CALL ca_add_column('employee_account_charges','additional_deduction_effective_date','DATE NULL');
CALL ca_add_column('employee_account_charges','carryover_amount','DECIMAL(12,2) NOT NULL DEFAULT 0');
CALL ca_add_column('employee_account_charges','last_successful_deduction_date','DATE NULL');
CALL ca_add_column('employee_account_charge_schedules','installment_sequence','INT UNSIGNED NULL');
CALL ca_add_column('employee_account_charge_schedules','scheduled_deduction_date','DATE NULL');
CALL ca_add_column('employee_account_charge_schedules','payroll_run_key','VARCHAR(180) NULL');
CALL ca_add_column('employee_account_charge_schedules','payroll_coverage_type','VARCHAR(30) NULL');
CALL ca_add_column('employee_account_charge_schedules','payroll_coverage_from','DATE NULL');
CALL ca_add_column('employee_account_charge_schedules','payroll_coverage_to','DATE NULL');
CALL ca_add_column('employee_account_charge_schedules','normal_amount','DECIMAL(12,2) NOT NULL DEFAULT 0');
CALL ca_add_column('employee_account_charge_schedules','carryover_before','DECIMAL(12,2) NOT NULL DEFAULT 0');
CALL ca_add_column('employee_account_charge_schedules','skip_reason','VARCHAR(40) NULL');
CALL ca_add_column('employee_account_charge_schedules','projected_additional_amount','DECIMAL(12,2) NOT NULL DEFAULT 0');
CALL ca_add_column('employee_account_charge_schedules','projected_total_amount','DECIMAL(12,2) NOT NULL DEFAULT 0');
CALL ca_add_column('employee_account_charge_deductions','payroll_run_key','VARCHAR(180) NULL');
CALL ca_add_column('employee_account_charge_deductions','payroll_coverage_type','VARCHAR(30) NULL');
CALL ca_add_column('employee_account_charge_deductions','payroll_coverage_from','DATE NULL');
CALL ca_add_column('employee_account_charge_deductions','payroll_coverage_to','DATE NULL');
CALL ca_add_column('employee_account_charge_deductions','base_due_amount','DECIMAL(12,2) NOT NULL DEFAULT 0');
CALL ca_add_column('employee_account_charge_deductions','additional_due_amount','DECIMAL(12,2) NOT NULL DEFAULT 0');
CALL ca_add_column('employee_account_charge_deductions','carryover_amount','DECIMAL(12,2) NOT NULL DEFAULT 0');
CALL ca_add_column('employee_account_charge_deductions','attempted_amount','DECIMAL(12,2) NOT NULL DEFAULT 0');
CALL ca_add_column('payrelease','payroll_run_key','VARCHAR(180) NULL');
CALL ca_modify_schedule_period();

-- Map legacy numeric values without changing the legacy compatibility column.
UPDATE employee_account_charges SET deduction_frequency = 'semi_monthly'
WHERE source_type = 'cash_advance' AND deduction_frequency IS NULL AND deduction_interval_days = 15;
UPDATE employee_account_charges SET deduction_frequency = 'monthly_month_end'
WHERE source_type = 'cash_advance' AND deduction_frequency IS NULL AND deduction_interval_days = 30;

-- Validate data before creating uniqueness and foreign-key constraints.
CALL ca_validate_data();

-- Replace only the obsolete cutoff-oriented unique keys when present.
CALL ca_drop_named_index('employee_account_charge_schedules','eac_schedule_period_unique');
CALL ca_drop_named_index('employee_account_charge_schedules','eac_schedule_run_unique');
CALL ca_drop_equivalent_unique('employee_account_charge_schedules','employee_account_charge_id,payroll_month,payroll_year,payroll_period');
CALL ca_drop_named_index('employee_account_charge_deductions','eac_deduction_period_unique');
CALL ca_drop_named_index('employee_account_charge_deductions','eac_deduction_run_unique');
CALL ca_drop_equivalent_unique('employee_account_charge_deductions','employee_account_charge_id,payroll_month,payroll_year,payroll_period');

-- Add feature indexes only when an equivalent ordered composition is absent.
CALL ca_add_index('employee_account_charges','eac_start_date_idx','start_deduction_date',0);
CALL ca_add_index('employee_account_charges','eac_schedule_mode_idx','schedule_mode',0);
CALL ca_add_index('employee_account_charges','eac_deduction_frequency_idx','deduction_frequency',0);
CALL ca_add_index('employee_account_charge_schedules','eac_schedule_installment_unique','employee_account_charge_id,installment_sequence',1);
CALL ca_add_index('employee_account_charge_schedules','eac_sched_coverage_idx','payroll_coverage_type,payroll_coverage_from,payroll_coverage_to',0);
CALL ca_add_index('employee_account_charge_deductions','eac_deduction_schedule_run_unique','employee_account_charge_id,employee_account_charge_schedule_id,payroll_run_key',1);
CALL ca_add_index('cash_advance_additional_deduction_requests','cadreq_charge_idx','employee_account_charge_id',0);
CALL ca_add_index('cash_advance_additional_deduction_requests','cadreq_employee_idx','employee_id',0);
CALL ca_add_index('cash_advance_additional_deduction_requests','cadreq_status_idx','status',0);
CALL ca_add_index('cash_advance_additional_deduction_requests','cadreq_employee_status_idx','employee_id,status',0);
CALL ca_add_index('payrelease','payrelease_run_key_idx','payroll_run_key',0);

-- Repair the foreign key declared by the feature migration if it is absent.
CALL ca_add_fk('cash_advance_additional_deduction_requests','cadreq_charge_fk','employee_account_charge_id','employee_account_charges','id');

-- Rebuild only pending projected rows. Posted/skipped rows and deduction ledger
-- history remain untouched; the helper stops on unsafe pending ledger history.
CALL ca_run_frequency_repair();

-- The feature migrations intentionally do not invent legacy dates, intervals,
-- payroll-run keys, or projected rows. Existing rows receive only the declared
-- column defaults. Unknown historical values remain NULL or zero as defined.

-- Insert exact feature permissions idempotently.
CALL ca_add_permission('employee cash advance additional deduction request','Request Additional Vale Deduction','Cash Advance','filling','Permission');
CALL ca_add_permission('transaction cash advance additional deduction approve','Approve Additional Vale Deduction','Cash Advance','transaction','Permission');
CALL ca_add_permission('transaction cash advance additional deduction reject','Reject Additional Vale Deduction','Cash Advance','transaction','Permission');

-- Optional role assignments. Keep disabled until production administrators
-- confirm that these exact role names are correct for production.
CALL ca_apply_optional_roles();

-- Laravel migration bookkeeping is last. DDL above may already persist if a
-- later statement fails; inspect the schema before rerunning after failure.
SET @migration_batch = (SELECT COALESCE(MAX(batch),0) + 1 FROM migrations);
INSERT INTO migrations (migration,batch) SELECT '2026_08_01_000001_add_flexible_cash_advance_amortization',@migration_batch WHERE NOT EXISTS (SELECT 1 FROM migrations WHERE migration='2026_08_01_000001_add_flexible_cash_advance_amortization');
INSERT INTO migrations (migration,batch) SELECT '2026_08_01_000002_add_cash_advance_attempt_breakdown',@migration_batch WHERE NOT EXISTS (SELECT 1 FROM migrations WHERE migration='2026_08_01_000002_add_cash_advance_attempt_breakdown');
INSERT INTO migrations (migration,batch) SELECT '2026_08_01_000003_add_payroll_run_key_to_payrelease',@migration_batch WHERE NOT EXISTS (SELECT 1 FROM migrations WHERE migration='2026_08_01_000003_add_payroll_run_key_to_payrelease');
INSERT INTO migrations (migration,batch) SELECT '2026_08_01_000004_add_additional_deduction_review_fields',@migration_batch WHERE NOT EXISTS (SELECT 1 FROM migrations WHERE migration='2026_08_01_000004_add_additional_deduction_review_fields');
INSERT INTO migrations (migration,batch) SELECT '2026_08_01_000005_add_projected_additional_schedule_amounts',@migration_batch WHERE NOT EXISTS (SELECT 1 FROM migrations WHERE migration='2026_08_01_000005_add_projected_additional_schedule_amounts');
INSERT INTO migrations (migration,batch) SELECT '2026_08_02_000006_correct_cash_advance_payroll_frequency',@migration_batch WHERE NOT EXISTS (SELECT 1 FROM migrations WHERE migration='2026_08_02_000006_correct_cash_advance_payroll_frequency');

-- Post-deployment checks.
SELECT 'PASS' AS result, 'Cash Advance deployment patch completed' AS check_name, DATABASE() AS database_name;
SELECT migration, batch FROM migrations WHERE migration LIKE '2026_08_01_00000%' ORDER BY migration;
SELECT table_name,index_name,non_unique,GROUP_CONCAT(column_name ORDER BY seq_in_index SEPARATOR ',') AS ordered_columns FROM information_schema.statistics WHERE table_schema=DATABASE() AND table_name IN ('employee_account_charges','employee_account_charge_schedules','employee_account_charge_deductions','cash_advance_additional_deduction_requests','payrelease') GROUP BY table_name,index_name,non_unique ORDER BY table_name,index_name;

DROP PROCEDURE IF EXISTS ca_require_database;
DROP PROCEDURE IF EXISTS ca_require_table;
DROP PROCEDURE IF EXISTS ca_add_column;
DROP PROCEDURE IF EXISTS ca_modify_schedule_period;
DROP PROCEDURE IF EXISTS ca_add_index;
DROP PROCEDURE IF EXISTS ca_drop_equivalent_unique;
DROP PROCEDURE IF EXISTS ca_drop_named_index;
DROP PROCEDURE IF EXISTS ca_add_fk;
DROP PROCEDURE IF EXISTS ca_validate_data;
DROP PROCEDURE IF EXISTS ca_add_permission;
DROP PROCEDURE IF EXISTS ca_assign_role_permission;
DROP PROCEDURE IF EXISTS ca_apply_optional_roles;
DROP PROCEDURE IF EXISTS ca_repair_frequency_projections;
DROP PROCEDURE IF EXISTS ca_run_frequency_repair;
