-- MariaDB 10.5 Stage 2. Run only after 06_verify_backfill.sql is clean.
-- Spatie model types are compared byte-for-byte, independent of session collation.
SET @enforce_migration='2026_08_22_000012_enforce_authorization_context_constraints';
SET @muser_model='App\\Models\\UserManagement\\UserModel';
SET @default_employee_role='employee';
SET @auth_ctx_stage2_complete=0;
DELIMITER $$
DROP PROCEDURE IF EXISTS auth_ctx_enforce$$
CREATE PROCEDURE auth_ctx_enforce()
BEGIN
  DECLARE invalid BIGINT DEFAULT 0;
  SELECT COUNT(*) INTO invalid FROM muser WHERE account_context IS NULL OR account_context NOT IN ('employee','backoffice');
  SELECT invalid+COUNT(*) INTO invalid FROM roles WHERE is_employee_role IS NULL OR is_employee_role NOT IN (0,1);
  SELECT invalid+COUNT(*) INTO invalid
  FROM roles r
  JOIN (
    SELECT 'employee' name,'web' guard_name,1 expected_employee
    UNION ALL SELECT 'admin','web',0
    UNION ALL SELECT 'administrator','web',0
    UNION ALL SELECT 'hr','web',0
    UNION ALL SELECT 'viewer','web',0
  ) expected ON BINARY expected.name=BINARY r.name AND BINARY expected.guard_name=BINARY r.guard_name
  WHERE r.is_employee_role IS NOT NULL AND r.is_employee_role<>expected.expected_employee;
  SELECT invalid+COUNT(*) INTO invalid FROM permissions WHERE permission_context IS NULL OR permission_context NOT IN ('admin','employee','shared');
  SELECT invalid+COUNT(*) INTO invalid FROM (
    SELECT u.id FROM muser u LEFT JOIN model_has_roles mr ON mr.model_id=u.id AND BINARY mr.model_type=BINARY @muser_model
    GROUP BY u.id HAVING COUNT(mr.role_id)<>1
  ) bad_role_counts;
  SELECT invalid+COUNT(*) INTO invalid
  FROM muser u JOIN model_has_roles mr ON mr.model_id=u.id AND BINARY mr.model_type=BINARY @muser_model
  LEFT JOIN roles r ON r.id=mr.role_id LEFT JOIN employee e ON e.id=u.employee_id
  WHERE r.id IS NULL OR r.guard_name IS NULL OR r.guard_name<>'web'
    OR (u.account_context='employee' AND r.is_employee_role<>1)
    OR (u.account_context='backoffice' AND r.is_employee_role<>0)
    OR (u.account_context='employee' AND u.employee_id IS NULL)
    OR (u.employee_id IS NOT NULL AND e.id IS NULL);
  SELECT invalid+COUNT(*) INTO invalid
  FROM roles r JOIN role_has_permissions rp ON rp.role_id=r.id LEFT JOIN permissions p ON p.id=rp.permission_id
  WHERE p.id IS NULL OR p.guard_name IS NULL OR p.guard_name<>'web'
    OR (r.is_employee_role=1 AND p.permission_context='admin') OR (r.is_employee_role=0 AND p.permission_context='employee');
  SELECT invalid+COUNT(*) INTO invalid
  FROM muser u JOIN model_has_permissions mp ON mp.model_id=u.id AND BINARY mp.model_type=BINARY @muser_model
  LEFT JOIN permissions p ON p.id=mp.permission_id
  WHERE p.id IS NULL OR p.guard_name IS NULL OR p.guard_name<>'web'
    OR (u.account_context='employee' AND p.permission_context='admin') OR (u.account_context='backoffice' AND p.permission_context='employee');
  SELECT invalid+COUNT(*) INTO invalid
  FROM permissions p
  WHERE p.guard_name IS NULL OR BINARY p.guard_name<>BINARY 'web'
     OR NOT (
      (p.permission_context='admin' AND BINARY p.name IN ('add exemption','admin leave print','approve transaction leave','approve transaction overtime claim','assign permissions','assign roles','cash advance print','cash advance print settings manage','check-uncheck contribution','check-uncheck ssscon','check-uncheck tax','create adjustment benefit','create adjustment deduction','create announcements','create attendance','create benefit','create bracket','create branch','create company issued items','create company issued items transaction','create deduction','create deduction table','create events','create department','create employee','create employee resign','create memos','create payroll other benefits','create position','create roles','create salarygrade','create sss table','create users','decide memos','delete adjustment benefit','delete adjustment deduction','delete announcements','delete attendance','delete benefit','delete branch','delete company issued items','delete company issued items transaction','delete deduction','delete deduction table','delete events','delete department','delete employee','delete memos','delete position','delete roles','delete salarygrade','delete sss table','delete users','deleteBatch transaction official business','deleteBatch transaction travel order','disapprove transaction leave','disapprove transaction overtime claim','download contribution report','download contribution summary report','download leave report','download official business','download overtime claim','download overtime request','download payroll other benefits','download payroll sheet','download travel order','edit employee resign','edit employee salary','edit roles','edit users','employee leave print settings manage','employee official business print settings manage','overtime print settings manage','print payroll other benefits','process overtime request transaction','release payroll sheet','report activity logs view','report cash advance view','report company issued items','report download dtrpost deduction salary','report download dtrpost late summary','report download dtrpost leave credit','report download dtrpost overtime salary','report download employee birthday of the month','report download employee deduction leave','report download employee information','report download leave credit individual','report download leave credit monitoring','report download leave credit monthly','report download leave credit summary','report download loan branch','report download loan individual','report download loan monthly period','report download loan summary','report download payroll view','report download payslip view','report dtrpost deduction salary','report dtrpost delete overtime salary','report dtrpost late summary','report dtrpost leave credit','report dtrpost overtime salary','report dtrpost update overtime salary','report employee birthday of the month','report employee deduction leave','report employee information','report leave','report leave credit individual','report leave credit monitoring','report leave credit monitoring settings manage','report leave credit monthly','report leave credit summary','report loan branch','report loan individual','report loan monthly period','report loan summary','report official business','report overtime claim','report overtime claim print','report overtime request','report overtime request print','report payroll compliance export','report payroll compliance settings manage','report payroll compliance view','report payroll letter settings manage','report payroll ub replenishment settings manage','report payroll view','report payslip print settings manage','report payslip view','report retention print','report retention print settings manage','report retention report settings manage','report retention view','report travel order','report travel pass print','report travel pass view','reports','retention withdrawal print','retention withdrawal print settings manage','setup','store transaction official business','store transaction travel order','toggle employee active','transact dtr adjustment create','transact dtr adjustment delete','transact dtr adjustment edit','transact dtr adjustment view','transact late record delete','transact late record post','transact late record view','transact overtime record post','transact overtime record view','transaction','transaction cash advance','transaction cash advance additional deduction approve','transaction cash advance additional deduction reject','transaction cash advance approve','transaction cash advance reject','transaction company issued items','transaction employee account charges view','transaction leave','transaction official business','transaction overtime claim','transaction overtime claim print','transaction overtime request print','transaction payroll salary','transaction payroll salary delete','transaction payroll salary download','transaction payroll salary generate','transaction retention requests cancel','transaction retention requests create','transaction retention requests view','transaction retention stop requests approve','transaction retention stop requests reject','transaction retention stop requests view','transaction retention withdrawals','transaction retention withdrawals approve','transaction retention withdrawals reject','transaction retention withdrawals release','transaction schedule of benefits create','transaction schedule of benefits delete','transaction schedule of benefits update','transaction schedule of benefits view','transaction service charge filing approve','transaction service charge filing create','transaction service charge filing disapprove','transaction service charge filing view','transaction travel order','transaction travel pass print','transaction travel pass view','transched deducsched','transched deducsched add','transched deducsched del','transched deducsched upd','transched dtrmonthsched','transched dtrmonthsched add','transched dtrmonthsched del','transched dtrmonthsched upd','transdtr dtrrecord','transdtr dtrrecord adjust','transdtr dtrrecord delete','transdtr dtrrecord evaluate','transdtr dtrrecord import','transdtr dtrrecord post late','transdtr dtrrecord post ot','transdtr dtrrecord print','transdtr monitoring decide','transdtr monitoring view','transother holiday','transother holiday add','transother holiday del','transother holiday upd','transother loan','transother loan add','transother loan del','transother loan upd','transother oblideduc','transother oblideduc del','transother oblideduc upd','travel pass print settings manage','update adjustment benefit','update adjustment deduction','update announcements','update attendance','update benefit','update bracket','update branch','update company issued items','update company issued items transaction','update contribution deduction','update deduction','update deduction table','update events','update department','update dtr schedule','update employee','update employee benefits','update leave credit','update obligatory deduction','update payroll sheet hold','update per employee deduction','update position','update salary','update salarygrade','update salarygradebenefits','update sss table','view adjustment benefit','view adjustment deduction','view announcements','view attendance','view benefit','view branch','view company issued items','view contribution report','view contribution summary report','view deduction','view deduction array','view department','view events','view dtr schedule','view employee','view employee benefits','view employee resign','view employee salary','view leave credit','view memos','view obligatory deduction','view overtime request transaction','view payroll other benefits','view payroll sheet','view per employee deduction','view position','view profile','view roles','view salarygrade','view salarygradebenefits','view sss table','view users'))
    OR (p.permission_context='employee' AND BINARY p.name IN ('employee payslip.view','employee_page.mydtr.view','view employee leave','create employee leave','edit employee leave','delete employee leave','set leave dtr','employee leave print','employee travel pass filing','employee travel pass print','employee filling travel order','view employee official business','employee filling official business','view employee overtime request','employee filling overtime request','employee overtime request print','view employee overtime claim','claim employee overtime claim','delete employee overtime claim','employee overtime claim print','view employee cash advance','employee cash advance filing','employee cash advance print','employee cash advance additional deduction request','view employee payables','view employee retention','employee retention filing','employee retention filing print','employee retention stop filing','employee retention withdrawal filing','employee retention withdrawal print','employee service charge filing view','employee service charge filing create','employee approval leave','employee approval official business','employee approval overtime request','employee approval overtime claim','employee approval travel order','employee travel pass approvals view','employee travel pass approvals approve','employee travel pass approvals reject','employee retention approvals view','employee retention approvals approve','employee retention approvals reject','operations manager retention approvals view','operations manager retention approvals approve','operations manager retention approvals reject','operations manager retention stop approvals view','operations manager retention stop approvals approve','operations manager retention stop approvals reject','operations manager retention withdrawal approvals view','operations manager retention withdrawal approvals approve','operations manager retention withdrawal approvals reject','operations manager cash advance approvals view','operations manager cash advance approvals approve','operations manager cash advance approvals reject','employee service charge approval view','employee service charge approval approve','employee service charge approval disapprove','edit employee overtime claim','view filling travel order','view approval leave','view approval travel order','view approval official business','view approval overtime claim','view approval overtime request','employee retention stop view','approval','filling','mydtr','payslip','payables','memos','view employee memos','respond employee memos','announcements','view employee announcements','issued items','view employee issued items'))
    OR (p.permission_context='admin' AND BINARY p.name IN ('transaction government loan manage','view approver setup','manage approver setup'))
    OR (p.permission_context='employee' AND BINARY p.name IN ('employee government loan filing','employee government loan view','employee government loan approvals view','employee government loan approvals approve','employee government loan approvals reject'))
    OR (p.permission_context='shared' AND BINARY p.name IN ('employee official business print'))
    );
  SELECT invalid+COUNT(*) INTO invalid FROM (
    SELECT employee_id FROM muser WHERE account_context='employee' GROUP BY employee_id HAVING COUNT(*)>1
  ) duplicate_employee_accounts;
  SELECT invalid+IF(COUNT(*)=1,0,1) INTO invalid
  FROM roles WHERE BINARY name=BINARY @default_employee_role AND BINARY guard_name=BINARY 'web' AND is_employee_role=1;
  IF invalid>0 THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Authorization contexts remain unresolved; Stage 2 aborted before DDL.'; END IF;

  ALTER TABLE muser MODIFY account_context VARCHAR(16) NOT NULL;
  ALTER TABLE roles MODIFY is_employee_role TINYINT(1) NOT NULL;
  ALTER TABLE permissions MODIFY permission_context VARCHAR(16) NOT NULL;

  IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='muser' AND COLUMN_NAME='employee_account_employee_id') THEN
    ALTER TABLE muser ADD employee_account_employee_id INT GENERATED ALWAYS AS (CASE WHEN account_context='employee' THEN employee_id ELSE NULL END) STORED;
  END IF;
  IF NOT EXISTS (SELECT 1 FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='muser' AND INDEX_NAME='muser_one_employee_account_uq') THEN
    ALTER TABLE muser ADD UNIQUE INDEX muser_one_employee_account_uq(employee_account_employee_id);
  END IF;
  IF NOT EXISTS (SELECT 1 FROM information_schema.TABLE_CONSTRAINTS WHERE CONSTRAINT_SCHEMA=DATABASE() AND TABLE_NAME='muser' AND CONSTRAINT_NAME='muser_account_context_chk') THEN
    ALTER TABLE muser ADD CONSTRAINT muser_account_context_chk CHECK(account_context IN ('employee','backoffice'));
  END IF;
  IF NOT EXISTS (SELECT 1 FROM information_schema.TABLE_CONSTRAINTS WHERE CONSTRAINT_SCHEMA=DATABASE() AND TABLE_NAME='muser' AND CONSTRAINT_NAME='muser_employee_link_chk') THEN
    ALTER TABLE muser ADD CONSTRAINT muser_employee_link_chk CHECK(account_context<>'employee' OR employee_id IS NOT NULL);
  END IF;
  IF NOT EXISTS (SELECT 1 FROM information_schema.TABLE_CONSTRAINTS WHERE CONSTRAINT_SCHEMA=DATABASE() AND TABLE_NAME='permissions' AND CONSTRAINT_NAME='permissions_context_chk') THEN
    ALTER TABLE permissions ADD CONSTRAINT permissions_context_chk CHECK(permission_context IN ('admin','employee','shared'));
  END IF;
  SET @auth_ctx_stage2_complete=1;
END$$
DELIMITER ;
CALL auth_ctx_enforce();
INSERT INTO migrations(migration,batch)
SELECT @enforce_migration,(SELECT COALESCE(MAX(batch),0)+1 FROM migrations)
WHERE @auth_ctx_stage2_complete=1
  AND NOT EXISTS(SELECT 1 FROM migrations WHERE BINARY migration=BINARY @enforce_migration);
DROP PROCEDURE IF EXISTS auth_ctx_enforce;
