-- READ ONLY final verification.
SELECT TABLE_NAME,COLUMN_NAME,IS_NULLABLE,COLUMN_TYPE,EXTRA
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA=DATABASE() AND ((TABLE_NAME='muser' AND COLUMN_NAME IN ('account_context','employee_account_employee_id')) OR (TABLE_NAME='roles' AND COLUMN_NAME='is_employee_role') OR (TABLE_NAME='permissions' AND COLUMN_NAME='permission_context'));
SELECT TABLE_NAME,INDEX_NAME,NON_UNIQUE,COLUMN_NAME
FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND INDEX_NAME IN ('muser_one_employee_account_uq','muser_account_ctx_idx','muser_employee_ctx_idx','roles_guard_emp_ctx_idx','perms_guard_ctx_idx');
SELECT TABLE_NAME,CONSTRAINT_NAME,CONSTRAINT_TYPE
FROM information_schema.TABLE_CONSTRAINTS WHERE CONSTRAINT_SCHEMA=DATABASE() AND CONSTRAINT_NAME IN ('muser_account_context_chk','muser_employee_link_chk','permissions_context_chk');
SELECT account_context,COUNT(*) account_count FROM muser GROUP BY account_context;
SELECT guard_name,is_employee_role,COUNT(*) role_count FROM roles GROUP BY guard_name,is_employee_role;
SELECT guard_name,permission_context,COUNT(*) permission_count FROM permissions GROUP BY guard_name,permission_context;
SELECT 'AUTHORITATIVE_ROLE_CONFLICT' finding,r.id,r.name,r.guard_name,r.is_employee_role,expected.expected_employee
FROM roles r
JOIN (
  SELECT 'employee' name,'web' guard_name,1 expected_employee
  UNION ALL SELECT 'admin','web',0
  UNION ALL SELECT 'administrator','web',0
  UNION ALL SELECT 'hr','web',0
  UNION ALL SELECT 'viewer','web',0
) expected ON BINARY expected.name=BINARY r.name AND BINARY expected.guard_name=BINARY r.guard_name
WHERE r.is_employee_role<>expected.expected_employee;
