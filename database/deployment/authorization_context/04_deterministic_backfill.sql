-- MariaDB 10.5. Idempotent deterministic backfill. Unknown values remain NULL.
-- Spatie model types are exact PHP class identifiers; all filters are byte-exact.
SET @muser_model='App\\Models\\UserManagement\\UserModel';

UPDATE roles SET is_employee_role=1 WHERE BINARY name=BINARY 'employee' AND BINARY guard_name=BINARY 'web' AND is_employee_role IS NULL;
UPDATE roles SET is_employee_role=0
WHERE BINARY guard_name=BINARY 'web' AND is_employee_role IS NULL
  AND BINARY name IN ('admin','administrator','hr','viewer');

UPDATE permissions SET permission_context='shared'
WHERE BINARY guard_name=BINARY 'web' AND BINARY name=BINARY 'employee official business print' AND permission_context IS NULL;

-- Exact reviewed Employee permission manifest. Keep synchronized with PermissionContextSeeder.
UPDATE permissions SET permission_context='employee'
WHERE BINARY guard_name=BINARY 'web' AND permission_context IS NULL AND BINARY name IN (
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
 'approval','filling','mydtr','payslip','payables','memos','view employee memos','respond employee memos',
 'announcements','view employee announcements','issued items','view employee issued items'
);

-- Exact reviewed Back Office permission manifest. Unknown permissions intentionally stay NULL.
UPDATE permissions SET permission_context='admin'
WHERE BINARY guard_name=BINARY 'web' AND permission_context IS NULL AND BINARY name IN (
 'add exemption','admin leave print','approve transaction leave','approve transaction overtime claim','assign permissions','assign roles',
 'cash advance print','cash advance print settings manage','check-uncheck contribution','check-uncheck ssscon','check-uncheck tax','create adjustment benefit',
 'create adjustment deduction','create announcements','create attendance','create benefit','create bracket','create branch',
 'create company issued items','create company issued items transaction','create deduction','create deduction table','create department','create employee',
 'create employee resign','create memos','create payroll other benefits','create position','create roles','create salarygrade',
 'create sss table','create users','decide memos','delete adjustment benefit','delete adjustment deduction','delete announcements',
 'delete attendance','delete benefit','delete branch','delete company issued items','delete company issued items transaction','delete deduction',
 'delete deduction table','delete department','delete employee','delete memos','delete position','delete roles',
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
 'transaction employee account charges view','transaction leave','transaction official business','transaction overtime claim','transaction overtime claim print','transaction overtime request print',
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
 'update deduction table','update department','update dtr schedule','update employee','update employee benefits','update leave credit',
 'update obligatory deduction','update payroll sheet hold','update per employee deduction','update position','update salary','update salarygrade',
 'update salarygradebenefits','update sss table','view adjustment benefit','view adjustment deduction','view announcements','view attendance',
 'view benefit','view branch','view company issued items','view contribution report','view contribution summary report','view deduction',
 'view deduction array','view department','view dtr schedule','view employee','view employee benefits','view employee resign',
 'view employee salary','view leave credit','view memos','view obligatory deduction','view overtime request transaction','view payroll other benefits',
 'view payroll sheet','view per employee deduction','view position','view profile','view roles','view salarygrade',
 'view salarygradebenefits','view sss table','view users'
);

-- Build only unambiguous candidates. Count every assigned role before filtering by
-- guard/context, and reject incompatible/unresolved role or direct permissions.
DROP TEMPORARY TABLE IF EXISTS auth_ctx_account_candidates;
CREATE TEMPORARY TABLE auth_ctx_account_candidates (
  account_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
  employee_id BIGINT NULL,
  candidate_context VARCHAR(16) NOT NULL
);
INSERT INTO auth_ctx_account_candidates(account_id,employee_id,candidate_context)
SELECT u.id,u.employee_id,IF(r.is_employee_role=1,'employee','backoffice')
FROM muser u
JOIN model_has_roles mr ON mr.model_id=u.id AND BINARY mr.model_type=BINARY @muser_model
JOIN roles r ON r.id=mr.role_id
LEFT JOIN employee e ON e.id=u.employee_id
WHERE u.account_context IS NULL
  AND (SELECT COUNT(*) FROM model_has_roles rc WHERE rc.model_id=u.id AND BINARY rc.model_type=BINARY @muser_model)=1
  AND r.guard_name='web' AND r.is_employee_role IN (0,1)
  AND ((r.is_employee_role=1 AND u.employee_id IS NOT NULL AND e.id IS NOT NULL)
    OR (r.is_employee_role=0 AND (u.employee_id IS NULL OR e.id IS NOT NULL)))
  AND NOT EXISTS (
    SELECT 1 FROM role_has_permissions rp LEFT JOIN permissions p ON p.id=rp.permission_id
    WHERE rp.role_id=r.id AND (p.id IS NULL OR p.guard_name<>'web' OR p.permission_context IS NULL
      OR (r.is_employee_role=1 AND p.permission_context='admin')
      OR (r.is_employee_role=0 AND p.permission_context='employee'))
  )
  AND NOT EXISTS (
    SELECT 1 FROM model_has_permissions mp LEFT JOIN permissions p ON p.id=mp.permission_id
    WHERE mp.model_id=u.id AND BINARY mp.model_type=BINARY @muser_model
      AND (p.id IS NULL OR p.guard_name<>'web' OR p.permission_context IS NULL
        OR (r.is_employee_role=1 AND p.permission_context='admin')
        OR (r.is_employee_role=0 AND p.permission_context='employee'))
  );

-- A NULL Employee candidate is not adopted when another candidate or an already
-- explicit Employee account exists for the same employee.
DROP TEMPORARY TABLE IF EXISTS auth_ctx_duplicate_employee_candidates;
CREATE TEMPORARY TABLE auth_ctx_duplicate_employee_candidates AS
SELECT employee_id FROM (
  SELECT employee_id FROM auth_ctx_account_candidates WHERE candidate_context='employee'
  UNION ALL
  SELECT employee_id FROM muser WHERE account_context='employee'
) candidates
WHERE employee_id IS NOT NULL GROUP BY employee_id HAVING COUNT(*)>1;

DELETE c FROM auth_ctx_account_candidates c
JOIN auth_ctx_duplicate_employee_candidates d ON d.employee_id=c.employee_id
WHERE c.candidate_context='employee';

UPDATE muser u JOIN auth_ctx_account_candidates c ON c.account_id=u.id
SET u.account_context=c.candidate_context
WHERE u.account_context IS NULL;

DROP TEMPORARY TABLE IF EXISTS auth_ctx_duplicate_employee_candidates;
DROP TEMPORARY TABLE IF EXISTS auth_ctx_account_candidates;
