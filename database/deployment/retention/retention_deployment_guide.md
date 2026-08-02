# Retention deployment guide

> **Superseded for combined deployments:** use `../combined/2026_08_02_cash_advance_retention_production_patch.sql`. Do not run this individual package together with the combined package.

1. Take a full backup and record row counts. Example (no credentials included):

```text
mysqldump --single-transaction --routines --triggers -h <host> -P <port> -u <user> -p <database> > retention_before_YYYYMMDD_HHMM.sql
```

2. Confirm the application code containing migration `2026_08_02_000007_add_retention_frequency_and_approval_stages` is deployed, MariaDB is 10.5.x, storage is available, and the database is in maintenance mode.
3. Edit `@expected_database` in the patch and review it. The script fails if it does not match `DATABASE()`.
4. Run `retention_production_patch.sql` once. MariaDB DDL auto-commits; a later failure can leave earlier schema changes in place. Inspect before rerunning.
5. Run `retention_verify.sql` and retain its output with the deployment record.
6. Run the Laravel migration status check. The raw patch records only migration 000007, and it should then be marked Ran.

The patch is intended for a database that already contains the repository's Retention baseline tables. It is idempotent for columns, indexes, permission rows, backfills, and migration bookkeeping. It removes the three Operations Manager Retention approval permissions from the exact ordinary `employee` role, by name and guard, because local audit found that unsafe assignment. It does not assign those permissions to any replacement role; administrators must confirm the intended Operations Manager role in production.

Frequency values are `semi_monthly` (first/15th and second/month-end payroll) and `monthly_month_end` (second/month-end payroll only). The start date is a threshold. The first payroll cutoff before that date is not due and must not create a transaction, payrelease row, skip, or balance change.

The patch records migrations 000007, 000008, and 000009 after successful operations. Do not execute the rollback against a live database as a generic undo. After payroll use, restore the backup and reconcile application/payroll records instead. Production was not accessed while creating this package.
