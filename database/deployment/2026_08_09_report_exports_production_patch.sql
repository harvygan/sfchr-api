-- HRMIS Payroll dynamic report export settings, MariaDB 10.5.
-- Review database name, take a backup, and run during maintenance mode.
SET @expected_database = DATABASE();
SET @table_exists = (SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'report_export_settings');
SET @sql = IF(@table_exists = 0,
 'CREATE TABLE `report_export_settings` (`id` bigint unsigned NOT NULL AUTO_INCREMENT, `report_key` varchar(80) NOT NULL, `scope_key` varchar(100) NOT NULL, `branch_id` bigint unsigned NULL, `settings` json NULL, `logo_path` varchar(500) NULL, `created_by` bigint unsigned NULL, `updated_by` bigint unsigned NULL, `created_at` timestamp NULL, `updated_at` timestamp NULL, PRIMARY KEY (`id`), UNIQUE KEY `report_export_settings_scope_key_unique` (`scope_key`), KEY `report_export_settings_branch_id_index` (`branch_id`), KEY `report_export_settings_report_key_branch_id_index` (`report_key`,`branch_id`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
-- Settings are intentionally not seeded: application defaults are safe and branch administrators may configure them.
-- Leave report settings management permission, matching the application's permission metadata.
INSERT INTO permissions (`name`, `fname`, `sub_name`, `group`, `sub_group`, `guard_name`, `created_at`, `updated_at`)
SELECT 'report leave credit monitoring settings manage', 'Report Leave Print Settings', 'Leave Credit Monitoring', 'reports', 'Permission', 'web', NOW(), NOW()
WHERE NOT EXISTS (
    SELECT 1 FROM permissions
    WHERE `name` = 'report leave credit monitoring settings manage' AND `guard_name` = 'web'
);
UPDATE permissions
SET `fname` = 'Report Leave Print Settings', `sub_name` = 'Leave Credit Monitoring', `group` = 'reports', `sub_group` = 'Permission', `updated_at` = NOW()
WHERE `name` = 'report leave credit monitoring settings manage' AND `guard_name` = 'web';

-- Resolve eligible local role names by name/pattern; never assume production IDs.
INSERT INTO role_has_permissions (`permission_id`, `role_id`)
SELECT p.id, r.id
FROM permissions p
JOIN roles r ON r.guard_name = 'web'
WHERE p.`name` = 'report leave credit monitoring settings manage'
  AND p.guard_name = 'web'
  AND (r.`name` LIKE '%admin%' OR r.`name` LIKE '%super%' OR r.`name` LIKE '%payroll%' OR r.`name` LIKE '%hr%')
  AND NOT EXISTS (
      SELECT 1 FROM role_has_permissions existing
      WHERE existing.permission_id = p.id AND existing.role_id = r.id
  );

SET @migration_batch = COALESCE((SELECT MAX(batch) FROM migrations), 0) + 1;
INSERT INTO migrations (`migration`, `batch`)
SELECT '2026_08_09_000004_create_report_export_settings_table', @migration_batch
WHERE NOT EXISTS (SELECT 1 FROM migrations WHERE migration = '2026_08_09_000004_create_report_export_settings_table');
INSERT INTO migrations (`migration`, `batch`)
SELECT '2026_08_09_000005_add_leave_report_settings_permission', @migration_batch
WHERE NOT EXISTS (SELECT 1 FROM migrations WHERE migration = '2026_08_09_000005_add_leave_report_settings_permission');

-- Payroll Approval Letter settings management permission, matching the application's permission metadata.
INSERT INTO permissions (`name`, `fname`, `sub_name`, `group`, `sub_group`, `guard_name`, `created_at`, `updated_at`)
SELECT 'report payroll letter settings manage', 'Letter Report Print Settings', 'Payroll', 'reports', 'Permission', 'web', NOW(), NOW()
WHERE NOT EXISTS (
    SELECT 1 FROM permissions
    WHERE `name` = 'report payroll letter settings manage' AND `guard_name` = 'web'
);
UPDATE permissions
SET `fname` = 'Letter Report Print Settings', `sub_name` = 'Payroll', `group` = 'reports', `sub_group` = 'Permission', `updated_at` = NOW()
WHERE `name` = 'report payroll letter settings manage' AND `guard_name` = 'web';
INSERT INTO role_has_permissions (`permission_id`, `role_id`)
SELECT p.id, r.id
FROM permissions p
JOIN roles r ON r.guard_name = 'web'
WHERE p.`name` = 'report payroll letter settings manage'
  AND p.guard_name = 'web'
  AND (r.`name` LIKE '%admin%' OR r.`name` LIKE '%super%' OR r.`name` LIKE '%payroll%' OR r.`name` LIKE '%hr%')
  AND NOT EXISTS (
      SELECT 1 FROM role_has_permissions existing
      WHERE existing.permission_id = p.id AND existing.role_id = r.id
  );
INSERT INTO migrations (`migration`, `batch`)
SELECT '2026_08_10_000006_add_payroll_letter_settings_permission', @migration_batch
WHERE NOT EXISTS (SELECT 1 FROM migrations WHERE migration = '2026_08_10_000006_add_payroll_letter_settings_permission');

-- Retention report export settings permission, matching the application's permission metadata.
INSERT INTO permissions (`name`, `fname`, `sub_name`, `group`, `sub_group`, `guard_name`, `created_at`, `updated_at`)
SELECT 'report retention report settings manage', 'Retention Report Print Settings', 'Retention Savings', 'reports', 'Permission', 'web', NOW(), NOW()
WHERE NOT EXISTS (SELECT 1 FROM permissions WHERE `name` = 'report retention report settings manage' AND guard_name = 'web');
UPDATE permissions
SET `fname` = 'Retention Report Print Settings', `sub_name` = 'Retention Savings', `group` = 'reports', `sub_group` = 'Permission', `updated_at` = NOW()
WHERE `name` = 'report retention report settings manage' AND `guard_name` = 'web';
INSERT INTO role_has_permissions (`permission_id`, `role_id`)
SELECT p.id, r.id FROM permissions p JOIN roles r ON r.guard_name = 'web'
WHERE p.`name` = 'report retention report settings manage' AND p.guard_name = 'web'
  AND (r.`name` LIKE '%admin%' OR r.`name` LIKE '%super%' OR r.`name` LIKE '%payroll%' OR r.`name` LIKE '%hr%')
  AND NOT EXISTS (SELECT 1 FROM role_has_permissions existing WHERE existing.permission_id = p.id AND existing.role_id = r.id);
INSERT INTO migrations (`migration`, `batch`)
SELECT '2026_08_11_000007_add_retention_report_settings_permission', @migration_batch
WHERE NOT EXISTS (SELECT 1 FROM migrations WHERE migration = '2026_08_11_000007_add_retention_report_settings_permission');
