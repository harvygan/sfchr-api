SELECT CASE WHEN EXISTS (SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'report_export_settings') THEN 'PASS: table exists' ELSE 'FAIL: table missing' END AS result;
SELECT CASE WHEN (
    SELECT COUNT(*) FROM information_schema.columns
    WHERE table_schema = DATABASE() AND table_name = 'report_export_settings'
      AND column_name IN ('id','report_key','scope_key','branch_id','settings','logo_path','created_by','updated_by','created_at','updated_at')
) = 10 THEN 'PASS: report_export_settings columns match' ELSE 'FAIL: report_export_settings columns incomplete' END AS result;
SELECT column_name, column_type, is_nullable, column_default FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'report_export_settings' ORDER BY ordinal_position;
SELECT index_name, non_unique, seq_in_index, column_name FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = 'report_export_settings' ORDER BY index_name, seq_in_index;
SELECT CASE WHEN EXISTS (SELECT 1 FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = 'report_export_settings' AND index_name = 'report_export_settings_scope_key_unique' AND non_unique = 0 AND column_name = 'scope_key') THEN 'PASS: scope_key unique index exists' ELSE 'FAIL: scope_key unique index missing' END AS result;
SELECT CASE WHEN EXISTS (SELECT 1 FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = 'report_export_settings' AND index_name = 'report_export_settings_branch_id_index' AND column_name = 'branch_id') THEN 'PASS: branch_id index exists' ELSE 'FAIL: branch_id index missing' END AS result;
SELECT CASE WHEN EXISTS (SELECT 1 FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = 'report_export_settings' AND index_name = 'report_export_settings_report_key_branch_id_index') THEN 'PASS: report_key/branch_id index exists' ELSE 'FAIL: report_key/branch_id index missing' END AS result;
SELECT CASE WHEN COUNT(*) = COUNT(DISTINCT scope_key) THEN 'PASS: scope keys unique' ELSE 'FAIL: duplicate scope keys' END AS result FROM report_export_settings;
SELECT CASE WHEN EXISTS (SELECT 1 FROM migrations WHERE migration = '2026_08_09_000004_create_report_export_settings_table') THEN 'PASS: migration recorded' ELSE 'FAIL: migration missing' END AS result;
SELECT CASE WHEN EXISTS (SELECT 1 FROM permissions WHERE name = 'report leave credit monitoring settings manage' AND guard_name = 'web') THEN 'PASS: Leave settings permission exists' ELSE 'FAIL: Leave settings permission missing' END AS result;
SELECT CASE WHEN EXISTS (
    SELECT 1 FROM role_has_permissions rhp
    JOIN permissions p ON p.id = rhp.permission_id
    JOIN roles r ON r.id = rhp.role_id
    WHERE p.name = 'report leave credit monitoring settings manage' AND p.guard_name = 'web'
      AND r.guard_name = 'web'
      AND (r.name LIKE '%admin%' OR r.name LIKE '%super%' OR r.name LIKE '%payroll%' OR r.name LIKE '%hr%')
) THEN 'PASS: Leave permission assigned to eligible role' ELSE 'FAIL: Leave permission role assignment missing' END AS result;
SELECT p.name, p.guard_name, r.id AS role_id, r.name AS role_name
FROM permissions p
LEFT JOIN role_has_permissions rhp ON rhp.permission_id = p.id
LEFT JOIN roles r ON r.id = rhp.role_id
WHERE p.name = 'report leave credit monitoring settings manage' AND p.guard_name = 'web'
ORDER BY r.name;
SELECT CASE WHEN EXISTS (SELECT 1 FROM migrations WHERE migration = '2026_08_09_000005_add_leave_report_settings_permission') THEN 'PASS: permission migration recorded' ELSE 'FAIL: permission migration missing' END AS result;
SELECT CASE WHEN EXISTS (SELECT 1 FROM permissions WHERE name = 'report payroll letter settings manage' AND guard_name = 'web') THEN 'PASS: Payroll Letter settings permission exists' ELSE 'FAIL: Payroll Letter settings permission missing' END AS result;
SELECT CASE WHEN EXISTS (
    SELECT 1 FROM role_has_permissions rhp
    JOIN permissions p ON p.id = rhp.permission_id
    JOIN roles r ON r.id = rhp.role_id
    WHERE p.name = 'report payroll letter settings manage' AND p.guard_name = 'web'
      AND r.guard_name = 'web'
      AND (r.name LIKE '%admin%' OR r.name LIKE '%super%' OR r.name LIKE '%payroll%' OR r.name LIKE '%hr%')
) THEN 'PASS: Payroll Letter permission assigned to eligible role' ELSE 'FAIL: Payroll Letter permission role assignment missing' END AS result;
SELECT p.name, p.guard_name, r.id AS role_id, r.name AS role_name
FROM permissions p
LEFT JOIN role_has_permissions rhp ON rhp.permission_id = p.id
LEFT JOIN roles r ON r.id = rhp.role_id
WHERE p.name = 'report payroll letter settings manage' AND p.guard_name = 'web'
ORDER BY r.name;
SELECT CASE WHEN EXISTS (SELECT 1 FROM migrations WHERE migration = '2026_08_10_000006_add_payroll_letter_settings_permission') THEN 'PASS: Payroll Letter permission migration recorded' ELSE 'FAIL: Payroll Letter permission migration missing' END AS result;
SELECT CASE WHEN EXISTS (SELECT 1 FROM permissions WHERE name = 'report retention report settings manage' AND guard_name = 'web') THEN 'PASS: Retention report settings permission exists' ELSE 'FAIL: Retention report settings permission missing' END AS result;
SELECT CASE WHEN EXISTS (SELECT 1 FROM role_has_permissions rhp JOIN permissions p ON p.id = rhp.permission_id JOIN roles r ON r.id = rhp.role_id WHERE p.name = 'report retention report settings manage' AND p.guard_name = 'web' AND r.guard_name = 'web' AND (r.name LIKE '%admin%' OR r.name LIKE '%super%' OR r.name LIKE '%payroll%' OR r.name LIKE '%hr%')) THEN 'PASS: Retention permission assigned to eligible role' ELSE 'FAIL: Retention permission role assignment missing' END AS result;
SELECT CASE WHEN EXISTS (SELECT 1 FROM migrations WHERE migration = '2026_08_11_000007_add_retention_report_settings_permission') THEN 'PASS: Retention permission migration recorded' ELSE 'FAIL: Retention permission migration missing' END AS result;
SELECT CASE WHEN EXISTS (
    SELECT 1 FROM permissions
    WHERE name = 'report leave credit monitoring settings manage'
      AND fname = 'Report Leave Print Settings'
      AND sub_name = 'Leave Credit Monitoring'
      AND `group` = 'reports'
      AND sub_group = 'Permission'
      AND guard_name = 'web'
) THEN 'PASS: Leave permission metadata matches' ELSE 'MISMATCH: Leave permission metadata' END AS result;
SELECT CASE WHEN EXISTS (
    SELECT 1 FROM permissions
    WHERE name = 'report payroll letter settings manage'
      AND fname = 'Letter Report Print Settings'
      AND sub_name = 'Payroll'
      AND `group` = 'reports'
      AND sub_group = 'Permission'
      AND guard_name = 'web'
) THEN 'PASS: Payroll Letter permission metadata matches' ELSE 'MISMATCH: Payroll Letter permission metadata' END AS result;
SELECT CASE WHEN EXISTS (
    SELECT 1 FROM permissions
    WHERE name = 'report retention report settings manage'
      AND fname = 'Retention Report Print Settings'
      AND sub_name = 'Retention Savings'
      AND `group` = 'reports'
      AND sub_group = 'Permission'
      AND guard_name = 'web'
) THEN 'PASS: Retention permission metadata matches' ELSE 'MISMATCH: Retention permission metadata' END AS result;
