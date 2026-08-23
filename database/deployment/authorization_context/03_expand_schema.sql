-- MariaDB 10.5. Idempotent Stage 1 expand only.
SET @expand_migration='2026_08_22_000011_expand_authorization_context_columns';
DELIMITER $$
DROP PROCEDURE IF EXISTS auth_ctx_add_column$$
CREATE PROCEDURE auth_ctx_add_column(IN p_table VARCHAR(64), IN p_column VARCHAR(64), IN p_definition TEXT)
BEGIN
  IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND BINARY TABLE_NAME=BINARY p_table AND BINARY COLUMN_NAME=BINARY p_column) THEN
    SET @ddl=CONCAT('ALTER TABLE `',p_table,'` ADD COLUMN `',p_column,'` ',p_definition);
    PREPARE stmt FROM @ddl; EXECUTE stmt; DEALLOCATE PREPARE stmt;
  END IF;
END$$
DROP PROCEDURE IF EXISTS auth_ctx_add_index$$
CREATE PROCEDURE auth_ctx_add_index(IN p_table VARCHAR(64), IN p_index VARCHAR(64), IN p_columns TEXT)
BEGIN
  IF NOT EXISTS (SELECT 1 FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND BINARY TABLE_NAME=BINARY p_table AND BINARY INDEX_NAME=BINARY p_index) THEN
    SET @ddl=CONCAT('ALTER TABLE `',p_table,'` ADD INDEX `',p_index,'` (',p_columns,')');
    PREPARE stmt FROM @ddl; EXECUTE stmt; DEALLOCATE PREPARE stmt;
  END IF;
END$$
DELIMITER ;
CALL auth_ctx_add_column('muser','account_context','VARCHAR(16) NULL AFTER `employee_id`');
CALL auth_ctx_add_index('muser','muser_account_ctx_idx','`account_context`');
CALL auth_ctx_add_index('muser','muser_employee_ctx_idx','`employee_id`,`account_context`');
CALL auth_ctx_add_column('roles','is_employee_role','TINYINT(1) NULL AFTER `guard_name`');
CALL auth_ctx_add_index('roles','roles_guard_emp_ctx_idx','`guard_name`,`is_employee_role`');
CALL auth_ctx_add_column('permissions','permission_context','VARCHAR(16) NULL AFTER `guard_name`');
CALL auth_ctx_add_index('permissions','perms_guard_ctx_idx','`guard_name`,`permission_context`');
INSERT INTO migrations(migration,batch)
SELECT @expand_migration,(SELECT COALESCE(MAX(batch),0)+1 FROM migrations)
WHERE NOT EXISTS(SELECT 1 FROM migrations WHERE BINARY migration=BINARY @expand_migration);
DROP PROCEDURE IF EXISTS auth_ctx_add_index;
DROP PROCEDURE IF EXISTS auth_ctx_add_column;
