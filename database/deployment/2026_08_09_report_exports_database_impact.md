# Dynamic report exports database impact

This feature-only package adds scoped configuration for the Leave, Payroll Approval Letter, and Retention Payroll Deduction Summary exports. It does not alter payroll, leave, retention, or payrelease history.

## New table

`report_export_settings` stores one global row or one branch override per report key. `scope_key` is unique and prevents duplicate configuration rows. `settings` is JSON so report-specific headings, text, signatories, and switches do not require schema changes. `logo_path` stores a public-disk path only; no image bytes or employee data are stored in this table.

Columns: `id` BIGINT UNSIGNED primary key, `report_key` VARCHAR(80), `scope_key` VARCHAR(100) unique, `branch_id` BIGINT UNSIGNED nullable, `settings` JSON nullable, `logo_path` VARCHAR(500) nullable, `created_by` and `updated_by` BIGINT UNSIGNED nullable, timestamps.

Indexes: unique `scope_key`; `branch_id`; composite `report_key, branch_id`.

## Permissions and role assignments

No existing business table is changed. Existing report-view/download permissions are reused. Migrations `2026_08_09_000005_add_leave_report_settings_permission` and `2026_08_10_000006_add_payroll_letter_settings_permission` add exact web permissions for Leave and Payroll Letter settings and assign them by role name pattern to matching local Admin, Super, Payroll, or HR roles. The production patch resolves permission and role IDs by name/guard and never hardcodes numeric IDs.

## Backfill and rollback

There is no data backfill or seed data. Existing rows remain untouched. The header-alignment pass has no database impact. The migration is forward-only in normal deployment; removing the settings table or permission is safe only after explicit review and before report configuration is used.
