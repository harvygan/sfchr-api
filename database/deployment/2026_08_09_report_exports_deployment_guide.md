# Deployment guide

1. Back up the production database and confirm MariaDB 10.5.x.
2. Deploy the current application release, including migrations `2026_08_09_000004_create_report_export_settings_table`, `2026_08_09_000005_add_leave_report_settings_permission`, `2026_08_10_000006_add_payroll_letter_settings_permission`, and `2026_08_11_000007_add_retention_report_settings_permission`.
3. Ensure production Composer dependencies are installed with the established procedure, including PhpSpreadsheet. For this project that is normally `composer install --no-dev --optimize-autoloader`.
4. Ensure `resources/templates/payroll_approval_letter_template.xlsx` and `resources/templates/retention_payroll_deduction_summary_template.xlsx` are included in the release; they are application assets and are not stored in MariaDB.
5. Confirm the target database with `SELECT DATABASE();`; review the patch before execution.
6. Put the application in maintenance mode.
7. Execute `2026_08_09_report_exports_production_patch.sql` once with a deployment account.
8. Execute `2026_08_09_report_exports_verify.sql` and retain its human-readable PASS/FAIL output.
9. Run `php artisan migrate:status` and confirm migrations 000004 through 000007 are recorded.
10. Clear Laravel caches using the project’s normal deployment procedure.
11. Confirm the public filesystem is configured. Logo uploads use the public disk path `storage/app/public/report-logos`; run `php artisan storage:link` if the application’s normal release process requires the `public/storage` symlink.
12. Configure global and branch Leave/Payroll Letter settings through the application.

Example backup (credentials omitted):

`mysqldump --single-transaction --routines --triggers -h <host> -P <port> -u <user> -p <database> > hrmispayroll_before_report_exports_YYYYMMDD_HHMM.sql`

MariaDB DDL can auto-commit. The patch is rerunnable but is not atomic. If it fails after DDL, inspect the schema and migration table before rerunning. Do not run the rollback automatically after reports have been configured; restore the backup and reconcile application state instead.

## Smoke tests

- Leave Credit Monitoring: open Report Settings, verify global and branch overrides, download Excel and PDF.
- Payroll: select the current payroll context, open Letter Settings, verify global/branch fallback, download Letter Excel and PDF, verify the logo and configured subject/recipient/signatories, and confirm the XLSX opens without an Excel recovery warning.
- Retention: switch between Authorization Report and Payroll Deduction Summary so only one workspace is visible, select month/year/cutoff or coverage dates, download the four-column Summary Excel/PDF, and verify the RETENTION sheet, dynamic title, actual amounts, total, and four signatory blocks.
- Retention: select Authorization Report and Payroll Deduction Summary independently, download both Excel and PDF formats, confirm actual posted deductions only, confirm settings global/branch fallback, and verify withdrawals/other payrelease types are excluded.
