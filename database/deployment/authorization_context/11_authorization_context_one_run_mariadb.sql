-- HRMISPayroll authorization-context one-run deployment for MariaDB 10.5.
-- Run only after a full backup and 02_preflight_read_only.sql review.
-- This script is self-contained, rerunnable, contains no environment-specific IDs,
-- and deliberately stops before Stage 2 when any target data is ambiguous.
-- Spatie model types are exact PHP class identifiers and use byte-exact BINARY
-- equality so column and client/session collations cannot change their meaning.

SET @auth_ctx_user_model = 'App\\Models\\UserManagement\\UserModel';
SET @auth_ctx_stage1_migration = '2026_08_22_000011_expand_authorization_context_columns';
SET @auth_ctx_stage2_migration = '2026_08_22_000012_enforce_authorization_context_constraints';
SET @auth_ctx_ready = 0;
SET @auth_ctx_final_ready = 0;

SELECT 'PHASE 0 - ENVIRONMENT' AS phase, DATABASE() AS database_name, VERSION() AS mariadb_version;

DELIMITER $$
DROP PROCEDURE IF EXISTS auth_ctx_require_environment$$
CREATE PROCEDURE auth_ctx_require_environment()
BEGIN
  IF DATABASE() IS NULL OR DATABASE() = '' THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Authorization context deployment requires an explicitly selected database.';
  END IF;
  IF CAST(SUBSTRING_INDEX(VERSION(), '.', 1) AS UNSIGNED) <> 10
     OR CAST(SUBSTRING_INDEX(SUBSTRING_INDEX(VERSION(), '.', 2), '.', -1) AS UNSIGNED) < 5
     OR VERSION() NOT LIKE '%MariaDB%' THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Authorization context deployment requires MariaDB 10.5 or newer in the 10.x series.';
  END IF;
  IF NOT EXISTS (SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'muser')
     OR NOT EXISTS (SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'employee')
     OR NOT EXISTS (SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'roles')
     OR NOT EXISTS (SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'permissions')
     OR NOT EXISTS (SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'model_has_roles')
     OR NOT EXISTS (SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'model_has_permissions')
     OR NOT EXISTS (SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'role_has_permissions')
     OR NOT EXISTS (SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'migrations') THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Required HRMISPayroll authorization tables are missing.';
  END IF;
  IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'migrations' AND COLUMN_NAME = 'migration')
     OR NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'migrations' AND COLUMN_NAME = 'batch') THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Laravel migrations table format is incompatible.';
  END IF;
END$$

DROP PROCEDURE IF EXISTS auth_ctx_require_user_model_type$$
CREATE PROCEDURE auth_ctx_require_user_model_type()
BEGIN
  DECLARE role_pivots BIGINT DEFAULT 0;
  DECLARE matching_role_pivots BIGINT DEFAULT 0;

  SELECT COUNT(*) INTO role_pivots FROM model_has_roles;
  SELECT COUNT(*) INTO matching_role_pivots
  FROM model_has_roles
  WHERE BINARY model_type = BINARY @auth_ctx_user_model;

  IF role_pivots > 0 AND matching_role_pivots = 0 THEN
    SIGNAL SQLSTATE '45000'
      SET MESSAGE_TEXT = 'MODEL TYPE MISMATCH: expected HRMISPayroll UserModel has no exact Spatie role pivots; deployment stopped before Stage 1.';
  END IF;
END$$

DROP PROCEDURE IF EXISTS auth_ctx_add_column$$
CREATE PROCEDURE auth_ctx_add_column(IN p_table VARCHAR(64), IN p_column VARCHAR(64), IN p_definition TEXT)
BEGIN
  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND BINARY TABLE_NAME = BINARY p_table AND BINARY COLUMN_NAME = BINARY p_column
  ) THEN
    SET @auth_ctx_ddl = CONCAT('ALTER TABLE `', p_table, '` ADD COLUMN `', p_column, '` ', p_definition);
    PREPARE auth_ctx_stmt FROM @auth_ctx_ddl;
    EXECUTE auth_ctx_stmt;
    DEALLOCATE PREPARE auth_ctx_stmt;
  END IF;
END$$

DROP PROCEDURE IF EXISTS auth_ctx_add_index$$
CREATE PROCEDURE auth_ctx_add_index(
  IN p_table VARCHAR(64), IN p_index VARCHAR(64), IN p_columns TEXT, IN p_unique TINYINT
)
BEGIN
  IF NOT EXISTS (
    SELECT 1 FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE() AND BINARY TABLE_NAME = BINARY p_table AND BINARY INDEX_NAME = BINARY p_index
  ) THEN
    SET @auth_ctx_ddl = CONCAT(
      'ALTER TABLE `', p_table, '` ADD ', IF(p_unique = 1, 'UNIQUE ', ''),
      'INDEX `', p_index, '` (', p_columns, ')'
    );
    PREPARE auth_ctx_stmt FROM @auth_ctx_ddl;
    EXECUTE auth_ctx_stmt;
    DEALLOCATE PREPARE auth_ctx_stmt;
  END IF;
END$$

DROP PROCEDURE IF EXISTS auth_ctx_require_stage1_shape$$
CREATE PROCEDURE auth_ctx_require_stage1_shape()
BEGIN
  IF NOT EXISTS (
      SELECT 1 FROM information_schema.COLUMNS
      WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'muser' AND COLUMN_NAME = 'account_context'
        AND DATA_TYPE = 'varchar' AND CHARACTER_MAXIMUM_LENGTH = 16
    )
    OR NOT EXISTS (
      SELECT 1 FROM information_schema.COLUMNS
      WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'roles' AND COLUMN_NAME = 'is_employee_role'
        AND COLUMN_TYPE = 'tinyint(1)'
    )
    OR NOT EXISTS (
      SELECT 1 FROM information_schema.COLUMNS
      WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'permissions' AND COLUMN_NAME = 'permission_context'
        AND DATA_TYPE = 'varchar' AND CHARACTER_MAXIMUM_LENGTH = 16
    ) THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'An authorization context column exists with an incompatible definition.';
  END IF;

  IF (SELECT GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX SEPARATOR ',') FROM information_schema.STATISTICS
      WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'muser' AND INDEX_NAME = 'muser_account_ctx_idx') <> 'account_context'
    OR (SELECT GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX SEPARATOR ',') FROM information_schema.STATISTICS
      WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'muser' AND INDEX_NAME = 'muser_employee_ctx_idx') <> 'employee_id,account_context'
    OR (SELECT GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX SEPARATOR ',') FROM information_schema.STATISTICS
      WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'roles' AND INDEX_NAME = 'roles_guard_emp_ctx_idx') <> 'guard_name,is_employee_role'
    OR (SELECT GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX SEPARATOR ',') FROM information_schema.STATISTICS
      WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'permissions' AND INDEX_NAME = 'perms_guard_ctx_idx') <> 'guard_name,permission_context' THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'A Stage 1 authorization context index has an incompatible definition.';
  END IF;
END$$
DELIMITER ;

CALL auth_ctx_require_environment();
SELECT 'PHASE 0 - EXPECTED USER MODEL TYPE' AS phase,@auth_ctx_user_model AS model_type,
       CHAR_LENGTH(@auth_ctx_user_model) AS character_length,
       (SELECT COUNT(*) FROM model_has_roles WHERE BINARY model_type=BINARY @auth_ctx_user_model) AS matching_role_pivots,
       (SELECT COUNT(*) FROM model_has_permissions WHERE BINARY model_type=BINARY @auth_ctx_user_model) AS matching_direct_permission_pivots;
SELECT 'PHASE 0 - ROLE PIVOT MODEL TYPES' AS phase,model_type,CHAR_LENGTH(model_type) AS character_length,
       COLLATION(model_type) AS column_collation,COUNT(*) AS pivot_count,
       IF(BINARY model_type=BINARY @auth_ctx_user_model,'EXPECTED USER MODEL','OTHER POLYMORPHIC MODEL') AS model_type_status
FROM model_has_roles GROUP BY BINARY model_type,model_type,COLLATION(model_type) ORDER BY pivot_count DESC,model_type;
SELECT 'PHASE 0 - DIRECT PERMISSION MODEL TYPES' AS phase,model_type,CHAR_LENGTH(model_type) AS character_length,
       COLLATION(model_type) AS column_collation,COUNT(*) AS pivot_count,
       IF(BINARY model_type=BINARY @auth_ctx_user_model,'EXPECTED USER MODEL','OTHER POLYMORPHIC MODEL') AS model_type_status
FROM model_has_permissions GROUP BY BINARY model_type,model_type,COLLATION(model_type) ORDER BY pivot_count DESC,model_type;
CALL auth_ctx_require_user_model_type();
SET @auth_ctx_deployment_batch = (SELECT COALESCE(MAX(batch), 0) + 1 FROM migrations);

SELECT 'PHASE 1 - STAGE 1 EXPANSION' AS phase;
CALL auth_ctx_add_column('muser', 'account_context', 'VARCHAR(16) NULL AFTER `employee_id`');
CALL auth_ctx_add_column('roles', 'is_employee_role', 'TINYINT(1) NULL AFTER `guard_name`');
CALL auth_ctx_add_column('permissions', 'permission_context', 'VARCHAR(16) NULL AFTER `guard_name`');
CALL auth_ctx_add_index('muser', 'muser_account_ctx_idx', '`account_context`', 0);
CALL auth_ctx_add_index('muser', 'muser_employee_ctx_idx', '`employee_id`,`account_context`', 0);
CALL auth_ctx_add_index('roles', 'roles_guard_emp_ctx_idx', '`guard_name`,`is_employee_role`', 0);
CALL auth_ctx_add_index('permissions', 'perms_guard_ctx_idx', '`guard_name`,`permission_context`', 0);
CALL auth_ctx_require_stage1_shape();

DROP TEMPORARY TABLE IF EXISTS auth_ctx_role_manifest;
CREATE TEMPORARY TABLE auth_ctx_role_manifest (
  name VARCHAR(255) NOT NULL,
  guard_name VARCHAR(255) NOT NULL,
  expected_employee TINYINT(1) NOT NULL,
  PRIMARY KEY (name, guard_name)
);
INSERT INTO auth_ctx_role_manifest(name, guard_name, expected_employee) VALUES
  ('employee', 'web', 1),
  ('admin', 'web', 0), ('administrator', 'web', 0), ('hr', 'web', 0),
  ('viewer', 'web', 0);

SELECT 'PHASE 2 - ROLE CLASSIFICATION' AS phase;
UPDATE roles r
JOIN auth_ctx_role_manifest m ON BINARY m.name = BINARY r.name AND BINARY m.guard_name = BINARY r.guard_name
SET r.is_employee_role = m.expected_employee
WHERE r.is_employee_role IS NULL;

DROP TEMPORARY TABLE IF EXISTS auth_ctx_permission_manifest;
CREATE TEMPORARY TABLE auth_ctx_permission_manifest (
  permission_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
  name VARCHAR(255) NOT NULL,
  guard_name VARCHAR(255) NOT NULL,
  expected_context VARCHAR(16) NOT NULL
);

INSERT INTO auth_ctx_permission_manifest(permission_id, name, guard_name, expected_context)
SELECT id, name, guard_name, 'shared' FROM permissions
WHERE BINARY guard_name = BINARY 'web' AND BINARY name = BINARY 'employee official business print';

INSERT INTO auth_ctx_permission_manifest(permission_id, name, guard_name, expected_context)
SELECT id, name, guard_name, 'employee' FROM permissions
WHERE BINARY guard_name = BINARY 'web' AND BINARY name IN (
 'employee payslip.view','employee_page.mydtr.view',
 'view employee leave','create employee leave','edit employee leave','delete employee leave','set leave dtr','employee leave print',
 'employee travel pass filing','employee travel pass print','employee filling travel order',
 'view employee official business','employee filling official business',
 'view employee overtime request','employee filling overtime request','employee overtime request print',
 'view employee overtime claim','claim employee overtime claim','delete employee overtime claim','employee overtime claim print',
 'view employee cash advance','employee cash advance filing','employee cash advance print','employee cash advance additional deduction request',
 'view employee payables','view employee retention','employee retention filing','employee retention filing print','employee retention stop filing',
 'employee retention withdrawal filing','employee retention withdrawal print',
 'employee service charge filing view','employee service charge filing create',
 'employee approval leave','employee approval official business','employee approval overtime request','employee approval overtime claim','employee approval travel order',
 'employee travel pass approvals view','employee travel pass approvals approve','employee travel pass approvals reject',
 'employee retention approvals view','employee retention approvals approve','employee retention approvals reject',
 'operations manager retention approvals view','operations manager retention approvals approve','operations manager retention approvals reject',
 'operations manager retention stop approvals view','operations manager retention stop approvals approve','operations manager retention stop approvals reject',
 'operations manager retention withdrawal approvals view','operations manager retention withdrawal approvals approve','operations manager retention withdrawal approvals reject',
 'operations manager cash advance approvals view','operations manager cash advance approvals approve','operations manager cash advance approvals reject',
 'employee service charge approval view','employee service charge approval approve','employee service charge approval disapprove',
 'edit employee overtime claim','view filling travel order','view approval leave','view approval travel order',
 'view approval official business','view approval overtime claim','view approval overtime request','employee retention stop view',
 'employee government loan filing','employee government loan view','employee government loan approvals view','employee government loan approvals approve','employee government loan approvals reject',
 'approval','filling','mydtr','payslip','payables','memos','view employee memos','respond employee memos',
 'announcements','view employee announcements','issued items','view employee issued items'
);

INSERT INTO auth_ctx_permission_manifest(permission_id, name, guard_name, expected_context)
SELECT id, name, guard_name, 'admin' FROM permissions
WHERE BINARY guard_name = BINARY 'web' AND BINARY name IN (
 'add exemption','admin leave print','approve transaction leave','approve transaction overtime claim','assign permissions','assign roles',
 'cash advance print','cash advance print settings manage','check-uncheck contribution','check-uncheck ssscon','check-uncheck tax','create adjustment benefit',
 'create adjustment deduction','create announcements','create attendance','create benefit','create bracket','create branch',
 'create company issued items','create company issued items transaction','create deduction','create deduction table','create events','create department','create employee',
 'create employee resign','create memos','create payroll other benefits','create position','create roles','create salarygrade',
 'create sss table','create users','decide memos','delete adjustment benefit','delete adjustment deduction','delete announcements',
 'delete attendance','delete benefit','delete branch','delete company issued items','delete company issued items transaction','delete deduction',
 'delete deduction table','delete events','delete department','delete employee','delete memos','delete position','delete roles',
 'delete salarygrade','delete sss table','delete users','deleteBatch transaction official business','deleteBatch transaction travel order','disapprove transaction leave',
 'disapprove transaction overtime claim','download contribution report','download contribution summary report','download leave report','download official business','download overtime claim',
 'download overtime request','download payroll other benefits','download payroll sheet','download travel order','edit employee resign','edit employee salary',
 'edit roles','edit users','employee leave print settings manage','employee official business print settings manage','overtime print settings manage','print payroll other benefits',
 'process overtime request transaction','release payroll sheet','report activity logs view','report cash advance view','report company issued items','report download dtrpost deduction salary',
 'report download dtrpost late summary','report download dtrpost leave credit','report download dtrpost overtime salary','report download employee birthday of the month','report download employee deduction leave','report download employee information',
 'report download leave credit individual','report download leave credit monitoring','report download leave credit monthly','report download leave credit summary','report download loan branch','report download loan individual',
 'report download loan monthly period','report download loan summary','report download payroll view','report download payslip view','report dtrpost deduction salary','report dtrpost delete overtime salary',
 'report dtrpost late summary','report dtrpost leave credit','report dtrpost overtime salary','report dtrpost update overtime salary','report employee birthday of the month','report employee deduction leave',
 'report employee information','report leave','report leave credit individual','report leave credit monitoring','report leave credit monitoring settings manage','report leave credit monthly',
 'report leave credit summary','report loan branch','report loan individual','report loan monthly period','report loan summary','report official business',
 'report overtime claim','report overtime claim print','report overtime request','report overtime request print','report payroll compliance export','report payroll compliance settings manage',
 'report payroll compliance view','report payroll letter settings manage','report payroll ub replenishment settings manage','report payroll view','report payslip print settings manage','report payslip view',
 'report retention print','report retention print settings manage','report retention report settings manage','report retention view','report travel order','report travel pass print',
 'report travel pass view','reports','retention withdrawal print','retention withdrawal print settings manage','setup','store transaction official business',
 'store transaction travel order','toggle employee active','transact dtr adjustment create','transact dtr adjustment delete','transact dtr adjustment edit','transact dtr adjustment view',
 'transact late record delete','transact late record post','transact late record view','transact overtime record post','transact overtime record view','transaction',
 'transaction cash advance','transaction cash advance additional deduction approve','transaction cash advance additional deduction reject','transaction cash advance approve','transaction cash advance reject','transaction company issued items',
 'transaction employee account charges view','transaction government loan manage','manage approver setup','transaction leave','transaction official business','transaction overtime claim','transaction overtime claim print','transaction overtime request print',
 'transaction payroll salary','transaction payroll salary delete','transaction payroll salary download','transaction payroll salary generate','transaction retention requests cancel','transaction retention requests create',
 'transaction retention requests view','transaction retention stop requests approve','transaction retention stop requests reject','transaction retention stop requests view','transaction retention withdrawals','transaction retention withdrawals approve',
 'transaction retention withdrawals reject','transaction retention withdrawals release','transaction schedule of benefits create','transaction schedule of benefits delete','transaction schedule of benefits update','transaction schedule of benefits view',
 'transaction service charge filing approve','transaction service charge filing create','transaction service charge filing disapprove','transaction service charge filing view','transaction travel order','transaction travel pass print',
 'transaction travel pass view','transched deducsched','transched deducsched add','transched deducsched del','transched deducsched upd','transched dtrmonthsched',
 'transched dtrmonthsched add','transched dtrmonthsched del','transched dtrmonthsched upd','transdtr dtrrecord','transdtr dtrrecord adjust','transdtr dtrrecord delete',
 'transdtr dtrrecord evaluate','transdtr dtrrecord import','transdtr dtrrecord post late','transdtr dtrrecord post ot','transdtr dtrrecord print','transdtr monitoring decide',
 'transdtr monitoring view','transother holiday','transother holiday add','transother holiday del','transother holiday upd','transother loan',
 'transother loan add','transother loan del','transother loan upd','transother oblideduc','transother oblideduc del','transother oblideduc upd',
 'travel pass print settings manage','update adjustment benefit','update adjustment deduction','update announcements','update attendance','update benefit',
 'update bracket','update branch','update company issued items','update company issued items transaction','update contribution deduction','update deduction',
 'update deduction table','update events','update department','update dtr schedule','update employee','update employee benefits','update leave credit',
 'update obligatory deduction','update payroll sheet hold','update per employee deduction','update position','update salary','update salarygrade',
 'update salarygradebenefits','update sss table','view adjustment benefit','view adjustment deduction','view announcements','view attendance',
 'view benefit','view branch','view company issued items','view contribution report','view contribution summary report','view deduction',
 'view deduction array','view department','view events','view approver setup','view dtr schedule','view employee','view employee benefits','view employee resign',
 'view employee salary','view leave credit','view memos','view obligatory deduction','view overtime request transaction','view payroll other benefits',
 'view payroll sheet','view per employee deduction','view position','view profile','view roles','view salarygrade',
 'view salarygradebenefits','view sss table','view users'
);

SELECT 'PHASE 3 - PERMISSION CLASSIFICATION' AS phase;
UPDATE permissions p
JOIN auth_ctx_permission_manifest m ON m.permission_id = p.id
SET p.permission_context = m.expected_context
WHERE p.permission_context IS NULL;

SELECT expected_context, COUNT(*) AS target_permissions_matched
FROM auth_ctx_permission_manifest GROUP BY expected_context ORDER BY expected_context;
SELECT 'admin' AS expected_context, 275 AS manifest_entries,
       275 - COALESCE(SUM(expected_context = 'admin'), 0) AS missing_from_target
FROM auth_ctx_permission_manifest
UNION ALL
SELECT 'employee', 79, 79 - COALESCE(SUM(expected_context = 'employee'), 0) FROM auth_ctx_permission_manifest
UNION ALL
SELECT 'shared', 1, 1 - COALESCE(SUM(expected_context = 'shared'), 0) FROM auth_ctx_permission_manifest;

SELECT 'PHASE 4 - DETERMINISTIC ACCOUNT BACKFILL' AS phase;
DROP TEMPORARY TABLE IF EXISTS auth_ctx_account_candidates;
CREATE TEMPORARY TABLE auth_ctx_account_candidates (
  account_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
  employee_id BIGINT NULL,
  candidate_context VARCHAR(16) NOT NULL
);
INSERT INTO auth_ctx_account_candidates(account_id, employee_id, candidate_context)
SELECT u.id, u.employee_id, IF(r.is_employee_role = 1, 'employee', 'backoffice')
FROM muser u
JOIN model_has_roles mr ON mr.model_id = u.id AND BINARY mr.model_type = BINARY @auth_ctx_user_model
JOIN roles r ON r.id = mr.role_id
LEFT JOIN employee e ON e.id = u.employee_id
WHERE u.account_context IS NULL
  AND (SELECT COUNT(*) FROM model_has_roles rc WHERE rc.model_id = u.id AND BINARY rc.model_type = BINARY @auth_ctx_user_model) = 1
  AND r.guard_name = 'web'
  AND r.is_employee_role IN (0,1)
  AND ((r.is_employee_role = 1 AND u.employee_id IS NOT NULL AND e.id IS NOT NULL)
    OR (r.is_employee_role = 0 AND (u.employee_id IS NULL OR e.id IS NOT NULL)))
  AND NOT EXISTS (
    SELECT 1 FROM role_has_permissions rp
    LEFT JOIN permissions p ON p.id = rp.permission_id
    WHERE rp.role_id = r.id
      AND (p.id IS NULL OR p.guard_name <> 'web' OR p.permission_context IS NULL
        OR (r.is_employee_role = 1 AND p.permission_context = 'admin')
        OR (r.is_employee_role = 0 AND p.permission_context = 'employee'))
  )
  AND NOT EXISTS (
    SELECT 1 FROM model_has_permissions mp
    LEFT JOIN permissions p ON p.id = mp.permission_id
    WHERE mp.model_id = u.id AND BINARY mp.model_type = BINARY @auth_ctx_user_model
      AND (p.id IS NULL OR p.guard_name <> 'web' OR p.permission_context IS NULL
        OR (r.is_employee_role = 1 AND p.permission_context = 'admin')
        OR (r.is_employee_role = 0 AND p.permission_context = 'employee'))
  );

DROP TEMPORARY TABLE IF EXISTS auth_ctx_duplicate_employee_candidates;
CREATE TEMPORARY TABLE auth_ctx_duplicate_employee_candidates AS
SELECT employee_id FROM (
  SELECT employee_id FROM auth_ctx_account_candidates WHERE candidate_context = 'employee'
  UNION ALL
  SELECT employee_id FROM muser WHERE account_context = 'employee'
) candidate_employee_accounts
WHERE employee_id IS NOT NULL
GROUP BY employee_id HAVING COUNT(*) > 1;

DELETE c FROM auth_ctx_account_candidates c
JOIN auth_ctx_duplicate_employee_candidates d ON d.employee_id = c.employee_id
WHERE c.candidate_context = 'employee';

UPDATE muser u
JOIN auth_ctx_account_candidates c ON c.account_id = u.id
SET u.account_context = c.candidate_context
WHERE u.account_context IS NULL;

-- Stage 1 migration bookkeeping is recorded only after equivalent schema/backfill work.
INSERT INTO migrations(migration, batch)
SELECT @auth_ctx_stage1_migration, @auth_ctx_deployment_batch
WHERE NOT EXISTS (SELECT 1 FROM migrations WHERE BINARY migration = BINARY @auth_ctx_stage1_migration);

SELECT 'PHASE 5 - CLASSIFICATION STATUS' AS phase;
SELECT is_employee_role, COUNT(*) AS role_count FROM roles GROUP BY is_employee_role ORDER BY is_employee_role;
SELECT permission_context, COUNT(*) AS permission_count FROM permissions GROUP BY permission_context ORDER BY permission_context;
SELECT account_context, COUNT(*) AS account_count FROM muser GROUP BY account_context ORDER BY account_context;
SELECT COUNT(*) AS unresolved_role_count FROM roles WHERE is_employee_role IS NULL;
SELECT COUNT(*) AS unresolved_permission_count FROM permissions WHERE permission_context IS NULL OR permission_context NOT IN ('admin','employee','shared');
SELECT COUNT(*) AS unresolved_account_count FROM muser WHERE account_context IS NULL OR account_context NOT IN ('employee','backoffice');
SELECT COUNT(*) AS zero_role_account_count FROM muser u
WHERE (SELECT COUNT(*) FROM model_has_roles mr WHERE mr.model_id = u.id AND BINARY mr.model_type = BINARY @auth_ctx_user_model) = 0;
SELECT COUNT(*) AS multi_role_account_count FROM muser u
WHERE (SELECT COUNT(*) FROM model_has_roles mr WHERE mr.model_id = u.id AND BINARY mr.model_type = BINARY @auth_ctx_user_model) > 1;
SELECT COUNT(*) AS duplicate_employee_account_count FROM (
  SELECT employee_id FROM muser WHERE account_context = 'employee' GROUP BY employee_id HAVING COUNT(*) > 1
) duplicate_employee_accounts;
SELECT r.id,r.name,r.guard_name,r.is_employee_role AS stored_is_employee_role,
  IF(m.name IS NULL,'UNREVIEWED',IF(m.expected_employee=1,'KNOWN EMPLOYEE','KNOWN BACK OFFICE')) AS legacy_manifest_status,
  m.expected_employee AS expected_legacy_value,
  CASE
    WHEN m.name IS NOT NULL AND r.is_employee_role IS NOT NULL AND r.is_employee_role<>m.expected_employee THEN 'CONFLICTING STORED CLASSIFICATION'
    WHEN r.is_employee_role IS NOT NULL AND r.is_employee_role NOT IN (0,1) THEN 'INVALID STORED VALUE'
    WHEN m.name IS NULL AND r.is_employee_role IS NOT NULL THEN 'UNREVIEWED / TARGET-SPECIFIC EXPLICIT'
    WHEN r.is_employee_role IS NULL THEN 'UNRESOLVED'
    ELSE 'MATCHES AUTHORITATIVE MANIFEST'
  END AS classification_status,
  (SELECT COUNT(*) FROM model_has_roles mr WHERE mr.role_id=r.id AND BINARY mr.model_type=BINARY @auth_ctx_user_model) AS account_usage_count,
  (SELECT COUNT(*) FROM role_has_permissions rp WHERE rp.role_id=r.id) AS permission_count,
  CASE
    WHEN r.is_employee_role IS NULL THEN 'YES: NULL role context'
    WHEN r.is_employee_role NOT IN (0,1) THEN 'YES: invalid role context value'
    WHEN m.name IS NOT NULL AND r.is_employee_role<>m.expected_employee THEN 'YES: authoritative conflict'
    ELSE 'NO: subject to compatibility checks'
  END AS stage2_blocker_reason
FROM roles r LEFT JOIN auth_ctx_role_manifest m ON BINARY m.name=BINARY r.name AND BINARY m.guard_name=BINARY r.guard_name
ORDER BY r.guard_name,r.name;
SELECT r.id, r.name, r.guard_name, r.is_employee_role, m.expected_employee,
  'AUTHORITATIVE_ROLE_CONFLICT' AS finding
FROM roles r JOIN auth_ctx_role_manifest m ON BINARY m.name = BINARY r.name AND BINARY m.guard_name = BINARY r.guard_name
WHERE r.is_employee_role IS NOT NULL AND r.is_employee_role <> m.expected_employee
ORDER BY r.name, r.guard_name;
SELECT p.id, p.name, p.guard_name, p.permission_context, 'UNKNOWN_OR_UNREVIEWED_PERMISSION' AS finding
FROM permissions p LEFT JOIN auth_ctx_permission_manifest m ON m.permission_id = p.id
WHERE m.permission_id IS NULL ORDER BY p.name, p.guard_name;

DELIMITER $$
DROP PROCEDURE IF EXISTS auth_ctx_calculate_readiness$$
CREATE PROCEDURE auth_ctx_calculate_readiness()
BEGIN
  DECLARE invalid BIGINT DEFAULT 0;
  DECLARE existing_definition TEXT DEFAULT NULL;

  SELECT invalid + COUNT(*) INTO invalid FROM muser WHERE account_context IS NULL OR account_context NOT IN ('employee','backoffice');
  SELECT invalid + COUNT(*) INTO invalid FROM roles WHERE is_employee_role IS NULL OR is_employee_role NOT IN (0,1);
  SELECT invalid + COUNT(*) INTO invalid FROM permissions WHERE permission_context IS NULL OR permission_context NOT IN ('admin','employee','shared');
  SELECT invalid + COUNT(*) INTO invalid FROM roles r
    JOIN auth_ctx_role_manifest m ON BINARY m.name = BINARY r.name AND BINARY m.guard_name = BINARY r.guard_name
    WHERE r.is_employee_role IS NOT NULL AND r.is_employee_role <> m.expected_employee;
  SELECT invalid + COUNT(*) INTO invalid FROM permissions p
    LEFT JOIN auth_ctx_permission_manifest m ON m.permission_id = p.id
    WHERE m.permission_id IS NULL OR BINARY p.permission_context <> BINARY m.expected_context;
  SELECT invalid + COUNT(*) INTO invalid FROM (
    SELECT u.id FROM muser u
    LEFT JOIN model_has_roles mr ON mr.model_id = u.id AND BINARY mr.model_type = BINARY @auth_ctx_user_model
    GROUP BY u.id HAVING COUNT(mr.role_id) <> 1
  ) bad_role_counts;
  SELECT invalid + COUNT(*) INTO invalid
  FROM muser u
  JOIN model_has_roles mr ON mr.model_id = u.id AND BINARY mr.model_type = BINARY @auth_ctx_user_model
  LEFT JOIN roles r ON r.id = mr.role_id
  LEFT JOIN employee e ON e.id = u.employee_id
  WHERE r.id IS NULL OR r.guard_name <> 'web'
    OR (u.account_context = 'employee' AND r.is_employee_role <> 1)
    OR (u.account_context = 'backoffice' AND r.is_employee_role <> 0)
    OR (u.account_context = 'employee' AND u.employee_id IS NULL)
    OR (u.employee_id IS NOT NULL AND e.id IS NULL);
  SELECT invalid + COUNT(*) INTO invalid
  FROM roles r JOIN role_has_permissions rp ON rp.role_id = r.id
  LEFT JOIN permissions p ON p.id = rp.permission_id
  WHERE p.id IS NULL OR p.guard_name <> 'web'
    OR (r.is_employee_role = 1 AND p.permission_context = 'admin')
    OR (r.is_employee_role = 0 AND p.permission_context = 'employee');
  SELECT invalid + COUNT(*) INTO invalid
  FROM muser u JOIN model_has_permissions mp ON mp.model_id = u.id AND BINARY mp.model_type = BINARY @auth_ctx_user_model
  LEFT JOIN permissions p ON p.id = mp.permission_id
  WHERE p.id IS NULL OR p.guard_name <> 'web'
    OR (u.account_context = 'employee' AND p.permission_context = 'admin')
    OR (u.account_context = 'backoffice' AND p.permission_context = 'employee');
  SELECT invalid + COUNT(*) INTO invalid FROM (
    SELECT employee_id FROM muser WHERE account_context = 'employee'
    GROUP BY employee_id HAVING COUNT(*) > 1
  ) duplicate_employee_accounts;
  SELECT invalid + IF(COUNT(*) = 1, 0, 1) INTO invalid
  FROM roles WHERE name = 'employee' AND guard_name = 'web' AND is_employee_role = 1;

  -- If a prior partial/manual Stage 2 artifact exists, it must already have the
  -- approved definition. This prevents additional Stage 2 DDL around a conflicting
  -- generated column, index, or named check constraint.
  IF EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'muser' AND COLUMN_NAME = 'employee_account_employee_id') THEN
    SELECT GENERATION_EXPRESSION INTO existing_definition FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'muser' AND COLUMN_NAME = 'employee_account_employee_id';
    SET invalid = invalid + IF(LOWER(REPLACE(REPLACE(existing_definition, '`', ''), ' ', '')) = 'casewhenaccount_context=''employee''thenemployee_idelsenullend', 0, 1);
  END IF;
  IF EXISTS (SELECT 1 FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'muser' AND INDEX_NAME = 'muser_one_employee_account_uq') THEN
    SET invalid = invalid + IF((SELECT GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX SEPARATOR ',') FROM information_schema.STATISTICS
      WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'muser' AND INDEX_NAME = 'muser_one_employee_account_uq' AND NON_UNIQUE = 0) = 'employee_account_employee_id', 0, 1);
  END IF;
  IF EXISTS (SELECT 1 FROM information_schema.CHECK_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = DATABASE() AND CONSTRAINT_NAME = 'muser_account_context_chk') THEN
    SELECT CHECK_CLAUSE INTO existing_definition FROM information_schema.CHECK_CONSTRAINTS
    WHERE CONSTRAINT_SCHEMA = DATABASE() AND CONSTRAINT_NAME = 'muser_account_context_chk';
    SET invalid = invalid + IF(LOWER(REPLACE(REPLACE(REPLACE(REPLACE(existing_definition, '`', ''), ' ', ''), '(', ''), ')', '')) = 'account_contextin''employee'',''backoffice''', 0, 1);
  END IF;
  IF EXISTS (SELECT 1 FROM information_schema.CHECK_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = DATABASE() AND CONSTRAINT_NAME = 'muser_employee_link_chk') THEN
    SELECT CHECK_CLAUSE INTO existing_definition FROM information_schema.CHECK_CONSTRAINTS
    WHERE CONSTRAINT_SCHEMA = DATABASE() AND CONSTRAINT_NAME = 'muser_employee_link_chk';
    SET invalid = invalid + IF(LOWER(REPLACE(REPLACE(REPLACE(REPLACE(existing_definition, '`', ''), ' ', ''), '(', ''), ')', '')) = 'account_context<>''employee''oremployee_idisnotnull', 0, 1);
  END IF;
  IF EXISTS (SELECT 1 FROM information_schema.CHECK_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = DATABASE() AND CONSTRAINT_NAME = 'permissions_context_chk') THEN
    SELECT CHECK_CLAUSE INTO existing_definition FROM information_schema.CHECK_CONSTRAINTS
    WHERE CONSTRAINT_SCHEMA = DATABASE() AND CONSTRAINT_NAME = 'permissions_context_chk';
    SET invalid = invalid + IF(LOWER(REPLACE(REPLACE(REPLACE(REPLACE(existing_definition, '`', ''), ' ', ''), '(', ''), ')', '')) = 'permission_contextin''admin'',''employee'',''shared''', 0, 1);
  END IF;

  SET @auth_ctx_ready = IF(invalid = 0, 1, 0);
END$$

DROP PROCEDURE IF EXISTS auth_ctx_apply_stage2$$
CREATE PROCEDURE auth_ctx_apply_stage2()
BEGIN
  IF @auth_ctx_ready = 1 THEN
    IF EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'muser' AND COLUMN_NAME = 'account_context' AND IS_NULLABLE = 'YES') THEN
      ALTER TABLE muser MODIFY account_context VARCHAR(16) NOT NULL;
    END IF;
    IF EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'roles' AND COLUMN_NAME = 'is_employee_role' AND IS_NULLABLE = 'YES') THEN
      ALTER TABLE roles MODIFY is_employee_role TINYINT(1) NOT NULL;
    END IF;
    IF EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'permissions' AND COLUMN_NAME = 'permission_context' AND IS_NULLABLE = 'YES') THEN
      ALTER TABLE permissions MODIFY permission_context VARCHAR(16) NOT NULL;
    END IF;

    IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'muser' AND COLUMN_NAME = 'employee_account_employee_id') THEN
      ALTER TABLE muser ADD employee_account_employee_id INT
        GENERATED ALWAYS AS (CASE WHEN account_context = 'employee' THEN employee_id ELSE NULL END) STORED;
    END IF;
    IF NOT EXISTS (SELECT 1 FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'muser' AND INDEX_NAME = 'muser_one_employee_account_uq') THEN
      ALTER TABLE muser ADD UNIQUE INDEX muser_one_employee_account_uq(employee_account_employee_id);
    END IF;
    IF NOT EXISTS (SELECT 1 FROM information_schema.TABLE_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = 'muser' AND CONSTRAINT_NAME = 'muser_account_context_chk') THEN
      ALTER TABLE muser ADD CONSTRAINT muser_account_context_chk CHECK(account_context IN ('employee','backoffice'));
    END IF;
    IF NOT EXISTS (SELECT 1 FROM information_schema.TABLE_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = 'muser' AND CONSTRAINT_NAME = 'muser_employee_link_chk') THEN
      ALTER TABLE muser ADD CONSTRAINT muser_employee_link_chk CHECK(account_context <> 'employee' OR employee_id IS NOT NULL);
    END IF;
    IF NOT EXISTS (SELECT 1 FROM information_schema.TABLE_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = 'permissions' AND CONSTRAINT_NAME = 'permissions_context_chk') THEN
      ALTER TABLE permissions ADD CONSTRAINT permissions_context_chk CHECK(permission_context IN ('admin','employee','shared'));
    END IF;
  END IF;
END$$

DROP PROCEDURE IF EXISTS auth_ctx_verify_final_shape$$
CREATE PROCEDURE auth_ctx_verify_final_shape()
BEGIN
  DECLARE generated_expression TEXT DEFAULT NULL;
  DECLARE account_check TEXT DEFAULT NULL;
  DECLARE employee_link_check TEXT DEFAULT NULL;
  DECLARE permission_check TEXT DEFAULT NULL;

  SELECT GENERATION_EXPRESSION INTO generated_expression FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'muser' AND COLUMN_NAME = 'employee_account_employee_id';
  SELECT CHECK_CLAUSE INTO account_check FROM information_schema.CHECK_CONSTRAINTS
  WHERE CONSTRAINT_SCHEMA = DATABASE() AND CONSTRAINT_NAME = 'muser_account_context_chk';
  SELECT CHECK_CLAUSE INTO employee_link_check FROM information_schema.CHECK_CONSTRAINTS
  WHERE CONSTRAINT_SCHEMA = DATABASE() AND CONSTRAINT_NAME = 'muser_employee_link_chk';
  SELECT CHECK_CLAUSE INTO permission_check FROM information_schema.CHECK_CONSTRAINTS
  WHERE CONSTRAINT_SCHEMA = DATABASE() AND CONSTRAINT_NAME = 'permissions_context_chk';

  SET @auth_ctx_final_ready = IF(
    @auth_ctx_ready = 1
    AND EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'muser' AND COLUMN_NAME = 'account_context' AND DATA_TYPE = 'varchar' AND CHARACTER_MAXIMUM_LENGTH = 16 AND IS_NULLABLE = 'NO')
    AND EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'roles' AND COLUMN_NAME = 'is_employee_role' AND COLUMN_TYPE = 'tinyint(1)' AND IS_NULLABLE = 'NO')
    AND EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'permissions' AND COLUMN_NAME = 'permission_context' AND DATA_TYPE = 'varchar' AND CHARACTER_MAXIMUM_LENGTH = 16 AND IS_NULLABLE = 'NO')
    AND LOWER(REPLACE(REPLACE(generated_expression, '`', ''), ' ', '')) = 'casewhenaccount_context=''employee''thenemployee_idelsenullend'
    AND (SELECT GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX SEPARATOR ',') FROM information_schema.STATISTICS
      WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'muser' AND INDEX_NAME = 'muser_one_employee_account_uq' AND NON_UNIQUE = 0) = 'employee_account_employee_id'
    AND LOWER(REPLACE(REPLACE(REPLACE(REPLACE(account_check, '`', ''), ' ', ''), '(', ''), ')', '')) = 'account_contextin''employee'',''backoffice'''
    AND LOWER(REPLACE(REPLACE(REPLACE(REPLACE(employee_link_check, '`', ''), ' ', ''), '(', ''), ')', '')) = 'account_context<>''employee''oremployee_idisnotnull'
    AND LOWER(REPLACE(REPLACE(REPLACE(REPLACE(permission_check, '`', ''), ' ', ''), '(', ''), ')', '')) = 'permission_contextin''admin'',''employee'',''shared''',
    1, 0
  );
END$$

DROP PROCEDURE IF EXISTS auth_ctx_assert_deployment_result$$
CREATE PROCEDURE auth_ctx_assert_deployment_result(
  IN p_enforcement_ready TINYINT,
  IN p_final_ready TINYINT
)
BEGIN
  IF COALESCE(p_enforcement_ready, 0) <> 1 THEN
    SIGNAL SQLSTATE '45000'
      SET MESSAGE_TEXT = 'Authorization contexts remain unresolved; Stage 1 completed and Stage 2 was not applied.';
  END IF;

  IF COALESCE(p_final_ready, 0) <> 1 THEN
    SIGNAL SQLSTATE '45000'
      SET MESSAGE_TEXT = 'Stage 2 did not reach the approved final schema; inspect the reported state.';
  END IF;
END$$
DELIMITER ;

CALL auth_ctx_calculate_readiness();
SELECT 'PHASE 5 - ENFORCEMENT READINESS' AS phase,
       IF(@auth_ctx_ready = 1, 'READY', 'NOT READY - REVIEW DETAIL RESULT SETS') AS enforcement_readiness;

SELECT 'UNRESOLVED_ACCOUNT' AS finding, id, employee_id, account_context
FROM muser WHERE account_context IS NULL OR account_context NOT IN ('employee','backoffice');
SELECT 'INVALID_ROLE_COUNT' AS finding, u.id, COUNT(mr.role_id) AS role_count
FROM muser u LEFT JOIN model_has_roles mr ON mr.model_id = u.id AND BINARY mr.model_type = BINARY @auth_ctx_user_model
GROUP BY u.id HAVING COUNT(mr.role_id) <> 1;
SELECT 'DUPLICATE_EMPLOYEE_ACCOUNT' AS finding, employee_id, COUNT(*) AS account_count
FROM muser WHERE account_context = 'employee' GROUP BY employee_id HAVING COUNT(*) > 1;
SELECT 'ROLE_MANIFEST_CONFLICT' AS finding, r.id, r.name, r.guard_name, r.is_employee_role, m.expected_employee
FROM roles r JOIN auth_ctx_role_manifest m ON BINARY m.name = BINARY r.name AND BINARY m.guard_name = BINARY r.guard_name
WHERE r.is_employee_role <> m.expected_employee;
SELECT 'PERMISSION_MANIFEST_CONFLICT' AS finding, p.id, p.name, p.guard_name, p.permission_context, m.expected_context
FROM permissions p JOIN auth_ctx_permission_manifest m ON m.permission_id = p.id
WHERE BINARY p.permission_context <> BINARY m.expected_context;
SELECT 'INVALID_ACCOUNT_ROLE_GUARD_OR_LINK' AS finding, u.id, u.employee_id, u.account_context,
       r.name AS role_name, r.guard_name, r.is_employee_role
FROM muser u
JOIN model_has_roles mr ON mr.model_id = u.id AND BINARY mr.model_type = BINARY @auth_ctx_user_model
LEFT JOIN roles r ON r.id = mr.role_id
LEFT JOIN employee e ON e.id = u.employee_id
WHERE r.id IS NULL OR r.guard_name <> 'web'
   OR (u.account_context = 'employee' AND r.is_employee_role <> 1)
   OR (u.account_context = 'backoffice' AND r.is_employee_role <> 0)
   OR (u.account_context = 'employee' AND u.employee_id IS NULL)
   OR (u.employee_id IS NOT NULL AND e.id IS NULL);
SELECT 'ROLE_PERMISSION_MISMATCH' AS finding, r.name AS role_name, p.name AS permission_name,
       r.is_employee_role, p.permission_context
FROM roles r JOIN role_has_permissions rp ON rp.role_id = r.id
LEFT JOIN permissions p ON p.id = rp.permission_id
WHERE p.id IS NULL OR p.guard_name <> 'web'
   OR (r.is_employee_role = 1 AND p.permission_context = 'admin')
   OR (r.is_employee_role = 0 AND p.permission_context = 'employee');
SELECT 'DIRECT_PERMISSION_MISMATCH' AS finding, u.id, u.account_context, p.name AS permission_name,
       p.guard_name, p.permission_context
FROM muser u JOIN model_has_permissions mp ON mp.model_id = u.id AND BINARY mp.model_type = BINARY @auth_ctx_user_model
LEFT JOIN permissions p ON p.id = mp.permission_id
WHERE p.id IS NULL OR p.guard_name <> 'web'
   OR (u.account_context = 'employee' AND p.permission_context = 'admin')
   OR (u.account_context = 'backoffice' AND p.permission_context = 'employee');
SELECT 'INVALID_DEFAULT_EMPLOYEE_ROLE' AS finding, 'employee' AS configured_role
WHERE (SELECT COUNT(*) FROM roles WHERE name = 'employee' AND guard_name = 'web' AND is_employee_role = 1) <> 1;
SELECT 'EXISTING_STAGE2_ARTIFACT' AS finding, TABLE_NAME, COLUMN_NAME AS artifact_name,
       GENERATION_EXPRESSION AS definition
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'muser' AND COLUMN_NAME = 'employee_account_employee_id'
UNION ALL
SELECT 'EXISTING_STAGE2_ARTIFACT', TABLE_NAME, INDEX_NAME,
       GROUP_CONCAT(CONCAT(NON_UNIQUE, ':', COLUMN_NAME) ORDER BY SEQ_IN_INDEX SEPARATOR ',')
FROM information_schema.STATISTICS
WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'muser' AND INDEX_NAME = 'muser_one_employee_account_uq'
GROUP BY TABLE_NAME, INDEX_NAME
UNION ALL
SELECT 'EXISTING_STAGE2_ARTIFACT', TABLE_NAME, CONSTRAINT_NAME, CHECK_CLAUSE
FROM information_schema.CHECK_CONSTRAINTS
WHERE CONSTRAINT_SCHEMA = DATABASE() AND CONSTRAINT_NAME IN ('muser_account_context_chk','muser_employee_link_chk','permissions_context_chk');

SELECT 'PHASE 6 - STOP ON AMBIGUITY' AS phase,
       IF(@auth_ctx_ready = 1, 'No blockers; Stage 2 may proceed.', 'Stage 1 retained; Stage 2 will not run.') AS result;

SELECT 'PHASE 7 - STAGE 2 ENFORCEMENT' AS phase;
CALL auth_ctx_apply_stage2();
CALL auth_ctx_verify_final_shape();

INSERT INTO migrations(migration, batch)
SELECT @auth_ctx_stage2_migration, @auth_ctx_deployment_batch
WHERE @auth_ctx_final_ready = 1
  AND NOT EXISTS (SELECT 1 FROM migrations WHERE BINARY migration = BINARY @auth_ctx_stage2_migration);

SELECT 'PHASE 8 - FINAL CUTOVER VERIFICATION' AS phase,
       IF(@auth_ctx_final_ready = 1, 'READY', 'NOT READY') AS cutover_readiness;
SELECT TABLE_NAME, COLUMN_NAME, COLUMN_TYPE, IS_NULLABLE, EXTRA, GENERATION_EXPRESSION
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA = DATABASE() AND (
  (TABLE_NAME = 'muser' AND COLUMN_NAME IN ('account_context','employee_account_employee_id'))
  OR (TABLE_NAME = 'roles' AND COLUMN_NAME = 'is_employee_role')
  OR (TABLE_NAME = 'permissions' AND COLUMN_NAME = 'permission_context')
)
ORDER BY TABLE_NAME, ORDINAL_POSITION;
SELECT TABLE_NAME, INDEX_NAME, NON_UNIQUE, SEQ_IN_INDEX, COLUMN_NAME
FROM information_schema.STATISTICS
WHERE TABLE_SCHEMA = DATABASE() AND INDEX_NAME IN (
  'muser_account_ctx_idx','muser_employee_ctx_idx','roles_guard_emp_ctx_idx',
  'perms_guard_ctx_idx','muser_one_employee_account_uq'
)
ORDER BY TABLE_NAME, INDEX_NAME, SEQ_IN_INDEX;
SELECT CONSTRAINT_NAME, CHECK_CLAUSE FROM information_schema.CHECK_CONSTRAINTS
WHERE CONSTRAINT_SCHEMA = DATABASE() AND CONSTRAINT_NAME IN (
  'muser_account_context_chk','muser_employee_link_chk','permissions_context_chk'
)
ORDER BY CONSTRAINT_NAME;
SELECT migration, batch FROM migrations
WHERE BINARY migration = BINARY @auth_ctx_stage1_migration
   OR BINARY migration = BINARY @auth_ctx_stage2_migration
ORDER BY migration;

DROP TEMPORARY TABLE IF EXISTS auth_ctx_duplicate_employee_candidates;
DROP TEMPORARY TABLE IF EXISTS auth_ctx_account_candidates;
DROP TEMPORARY TABLE IF EXISTS auth_ctx_permission_manifest;
DROP TEMPORARY TABLE IF EXISTS auth_ctx_role_manifest;
DROP PROCEDURE IF EXISTS auth_ctx_verify_final_shape;
DROP PROCEDURE IF EXISTS auth_ctx_apply_stage2;
DROP PROCEDURE IF EXISTS auth_ctx_calculate_readiness;
DROP PROCEDURE IF EXISTS auth_ctx_require_stage1_shape;
DROP PROCEDURE IF EXISTS auth_ctx_add_index;
DROP PROCEDURE IF EXISTS auth_ctx_add_column;
DROP PROCEDURE IF EXISTS auth_ctx_require_user_model_type;
DROP PROCEDURE IF EXISTS auth_ctx_require_environment;

-- Assert the final result only after diagnostics and ordinary helper cleanup.
-- A failed CALL may leave this assertion helper behind; its entry-time DROP above
-- makes the next full execution safe. A successful call removes it immediately.
CALL auth_ctx_assert_deployment_result(
  @auth_ctx_ready,
  @auth_ctx_final_ready
);
DROP PROCEDURE IF EXISTS auth_ctx_assert_deployment_result;

SELECT 'PHASE 9 - COMPLETE' AS phase, 'Authorization context database deployment is complete.' AS result;
