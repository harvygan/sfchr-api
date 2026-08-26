SELECT DATABASE() AS database_name, VERSION() AS mariadb_version;

SELECT TABLE_NAME, COLUMN_NAME, IS_NULLABLE, DATA_TYPE
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA = DATABASE()
  AND TABLE_NAME = 'comoffice'
  AND COLUMN_NAME IN ('headid', 'department_head_employee_id', 'substitute_head_employee_id')
ORDER BY COLUMN_NAME;

-- The preflight is intentionally safe before 03_expand_schema.sql. The
-- diagnostic queries reference the new columns only after both exist.
SET @department_approver_columns_ready = (
    SELECT COUNT(*) = 2
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'comoffice'
      AND COLUMN_NAME IN ('department_head_employee_id', 'substitute_head_employee_id')
);

SET @department_approver_sql = IF(
    @department_approver_columns_ready,
    'SELECT d.id, d.code, d.name, d.department_head_employee_id, h.emrem AS head_active, h.ecode AS head_code, d.substitute_head_employee_id, s.emrem AS substitute_active, s.ecode AS substitute_code FROM comoffice d LEFT JOIN employee h ON h.id = d.department_head_employee_id LEFT JOIN employee s ON s.id = d.substitute_head_employee_id WHERE d.department_head_employee_id IS NULL OR d.substitute_head_employee_id IS NULL OR h.id IS NULL OR s.id IS NULL OR h.emrem <> 1 OR s.emrem <> 1 OR d.department_head_employee_id = d.substitute_head_employee_id',
    'SELECT ''SCHEMA_NOT_EXPANDED'' AS finding, ''Run 03_expand_schema.sql before reviewing Department assignments.'' AS guidance'
);
PREPARE department_approver_preflight_stmt FROM @department_approver_sql;
EXECUTE department_approver_preflight_stmt;
DEALLOCATE PREPARE department_approver_preflight_stmt;

SET @department_approver_sql = IF(
    @department_approver_columns_ready,
    'SELECT e.id, e.ecode, e.fname, e.mname, e.lname, COUNT(u.id) AS employee_account_count FROM employee e JOIN comoffice d ON d.department_head_employee_id = e.id LEFT JOIN muser u ON u.employee_id = e.id AND u.account_context = ''employee'' GROUP BY e.id, e.ecode, e.fname, e.mname, e.lname HAVING employee_account_count = 0',
    'SELECT ''SCHEMA_NOT_EXPANDED'' AS finding, ''Employee approver account checks deferred until schema expansion.'' AS guidance'
);
PREPARE department_approver_preflight_stmt FROM @department_approver_sql;
EXECUTE department_approver_preflight_stmt;
DEALLOCATE PREPARE department_approver_preflight_stmt;

SET @department_approver_sql = IF(
    @department_approver_columns_ready,
    'SELECT e.id, e.ecode, e.fname, e.mname, e.lname, u.id AS employee_account_id, COUNT(mhr.role_id) AS employee_role_count FROM employee e JOIN comoffice d ON d.department_head_employee_id = e.id LEFT JOIN muser u ON u.employee_id = e.id AND u.account_context = ''employee'' LEFT JOIN model_has_roles mhr ON mhr.model_id = u.id AND BINARY mhr.model_type = BINARY ''App\\\\Models\\\\UserManagement\\\\UserModel'' LEFT JOIN roles r ON r.id = mhr.role_id AND r.is_employee_role = 1 WHERE u.id IS NULL OR r.id IS NULL GROUP BY e.id, e.ecode, e.fname, e.mname, e.lname, u.id',
    'SELECT ''SCHEMA_NOT_EXPANDED'' AS finding, ''Employee role checks deferred until schema expansion.'' AS guidance'
);
PREPARE department_approver_preflight_stmt FROM @department_approver_sql;
EXECUTE department_approver_preflight_stmt;
DEALLOCATE PREPARE department_approver_preflight_stmt;
