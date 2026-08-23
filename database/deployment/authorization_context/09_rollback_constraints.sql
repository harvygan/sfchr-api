-- Roll application code back first.
--
-- A. Stage 1 only: do not run this script. The nullable Stage 1 columns are already
--    operationally safe; retain their metadata or restore the pre-run backup if the
--    entire database test must be reversed.
-- B. After Stage 2: this script removes only Stage 2 constraints/generated-key
--    enforcement and returns context columns to nullable Stage 1 definitions.
-- C. Application rollback: always deploy the compatible application release first.
--
-- This script deliberately does not drop Stage 1 columns/indexes or erase context
-- values. Restore the full pre-deployment backup for an exact database rollback.
SET @enforce_migration='2026_08_22_000012_enforce_authorization_context_constraints';
DELIMITER $$
DROP PROCEDURE IF EXISTS auth_ctx_relax$$
CREATE PROCEDURE auth_ctx_relax()
BEGIN
  IF EXISTS (SELECT 1 FROM information_schema.TABLE_CONSTRAINTS WHERE CONSTRAINT_SCHEMA=DATABASE() AND TABLE_NAME='permissions' AND CONSTRAINT_NAME='permissions_context_chk') THEN ALTER TABLE permissions DROP CONSTRAINT permissions_context_chk; END IF;
  IF EXISTS (SELECT 1 FROM information_schema.TABLE_CONSTRAINTS WHERE CONSTRAINT_SCHEMA=DATABASE() AND TABLE_NAME='muser' AND CONSTRAINT_NAME='muser_employee_link_chk') THEN ALTER TABLE muser DROP CONSTRAINT muser_employee_link_chk; END IF;
  IF EXISTS (SELECT 1 FROM information_schema.TABLE_CONSTRAINTS WHERE CONSTRAINT_SCHEMA=DATABASE() AND TABLE_NAME='muser' AND CONSTRAINT_NAME='muser_account_context_chk') THEN ALTER TABLE muser DROP CONSTRAINT muser_account_context_chk; END IF;
  IF EXISTS (SELECT 1 FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='muser' AND INDEX_NAME='muser_one_employee_account_uq') THEN ALTER TABLE muser DROP INDEX muser_one_employee_account_uq; END IF;
  IF EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='muser' AND COLUMN_NAME='employee_account_employee_id') THEN ALTER TABLE muser DROP COLUMN employee_account_employee_id; END IF;
  ALTER TABLE muser MODIFY account_context VARCHAR(16) NULL;
  ALTER TABLE roles MODIFY is_employee_role TINYINT(1) NULL;
  ALTER TABLE permissions MODIFY permission_context VARCHAR(16) NULL;
END$$
DELIMITER ;
CALL auth_ctx_relax();
DELETE FROM migrations WHERE BINARY migration=BINARY @enforce_migration;
DROP PROCEDURE IF EXISTS auth_ctx_relax;

SELECT 'ROLLBACK_COMPLETE' status,
       'Stage 2 enforcement removed; Stage 1 context metadata retained.' result;
