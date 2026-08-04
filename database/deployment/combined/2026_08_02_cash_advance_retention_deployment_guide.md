# Combined Cash Advance and Retention deployment guide

> **The earlier individual Cash Advance and Retention patches are superseded.**
> Run only `2026_08_02_cash_advance_retention_production_patch.sql`.

## Before the maintenance window

1. Take a full backup, enable application maintenance mode, verify the deployed
   application code, MariaDB version (10.5.x), free disk, row counts and current
   Laravel migration status.
2. Review `@expected_database` near the top of the patch. It must equal the
   production database name. The script fails if the selected database differs.
3. Confirm role names and any required HR/Operations Manager assignments. The
   patch does not guess role assignments.
4. Do not run the old individual patches or execute this package against the
   development database as a rehearsal unless using a disposable clone.

Backup template (replace placeholders; no credentials are stored here):

```text
mysqldump --single-transaction --routines --triggers -h <host> -P <port> -u <user> -p <database> > hrmispayroll_before_cash_retention_YYYYMMDD_HHMM.sql
```

## Execution

Run the SQL file with a MariaDB 10.5-compatible client. Review every result
set, especially duplicate-key and orphan checks. The patch uses one helper
layer and one migration batch; it is rerunnable, but MariaDB DDL may
auto-commit, so it is not atomic. If it stops, inspect the schema before
rerunning. Migration bookkeeping is deliberately last.

Retention withdrawals remain manual releases outside payroll. The patch must
not create a withdrawal `payrelease` row.

## Verification

Run `2026_08_02_cash_advance_retention_verify.sql` after deployment and retain
its PASS/FAIL output. Confirm the application’s migration status, Cash Advance
frequency labels, Retention concurrent settings, stop approvals, payrelease
traceability, and absence of withdrawal payroll linkage.

## Disposable validation matrix

Before production, execute the patch twice on a cloned MariaDB database in each
of these states: clean baseline; partially migrated columns/tables; fully
migrated; permissions without role rows; equivalent indexes under another
name; and duplicate schedule/attempt keys. The duplicate case must stop before
unique-index creation. The second run must create no duplicate schema objects,
permissions or migration rows.

## Rollback

Use the guarded rollback file only for clearly unused, reversible objects. Once
production payroll, Retention transactions, stop requests or additional
deduction requests exist, the safe rollback is backup restoration plus code
rollback and transaction reconciliation. Do not drop populated tables/columns.
