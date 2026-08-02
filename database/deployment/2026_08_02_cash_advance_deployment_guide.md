# Cash Advance production database deployment guide

> **Superseded for combined deployments:** use `combined/2026_08_02_cash_advance_retention_production_patch.sql`. Do not run this individual package together with the combined package.

> This corrected package supersedes the earlier package that treated 15 and 30
> as calendar-day increments.

## Safety requirements

Do not run this package against production until the database name, application
release, role names, MariaDB version, and maintenance window have been reviewed
by the production owner. This package was audited against a local database only;
production was not accessed.

Latest correction migration: `2026_08_02_000006_correct_cash_advance_payroll_frequency`.

Before deployment:

1. Take a full backup, including routines and triggers.
2. Put the application into maintenance mode.
3. Confirm the application code containing migrations 000001–000005 is deployed.
4. Confirm MariaDB is 10.5.x and storage is available.
5. Record row counts and `php artisan migrate:status`.
6. Review the optional role-assignment flag. It defaults to disabled.

Example backup template (replace placeholders; do not put credentials in this
repository):

```text
mysqldump --single-transaction --routines --triggers -h <host> -P <port> -u <user> -p <database> > hrmispayroll_before_cash_advance_YYYYMMDD_HHMM.sql
```

## Files

- `2026_08_02_cash_advance_production_patch.sql`: idempotent deployment.
- `2026_08_02_cash_advance_verify.sql`: read-only PASS/FAIL checks.
- `2026_08_02_cash_advance_rollback.sql`: guarded permission/migration cleanup
  plus an intentionally inactive destructive rollback plan.
- `2026_08_02_cash_advance_database_impact.md`: exact audited inventory.

## Preflight review

Open the patch and review:

```sql
SET @expected_database = 'hrmispayroll';
SET @apply_role_assignments = 0;
```

Edit only after confirming the real production database name. The patch stops
with `SIGNAL SQLSTATE '45000'` if the selected database differs or a required
baseline table is missing.

The local database currently has roles `admin` and `employee`; local inspection
also showed the employee role holding approval/rejection permissions. This is a
permission-review finding, not something to copy blindly into production. The
patch leaves role assignment disabled. If production has confirmed equivalent
role names and intended ownership, set `@apply_role_assignments = 1`; otherwise
assign permissions through the approved production access-control process.

## Execution

From a client that supports `DELIMITER` (for example the MariaDB command-line
client), select the intended database and run:

```text
mariadb -h <host> -P <port> -u <user> -p <database> < database/deployment/2026_08_02_cash_advance_production_patch.sql
```

The script creates temporary helper procedures, performs conditional DDL,
validates orphan/duplicate keys before constraints, inserts permissions
idempotently, and inserts Laravel migration rows last. It drops its helpers at
the end. It maps legacy 15/30 values to explicit frequencies and rebuilds only
pending, unposted projected rows using 15th/month-end payroll cutoffs. Posted,
skipped, and ledger-linked history is preserved.

MariaDB DDL may auto-commit. The deployment is rerunnable, not atomic. If it
fails after some DDL, inspect the schema and rerun; do not assume rollback.
An orphan request or duplicate key stops the patch and must be investigated,
not deleted automatically.

## Verification

Run the verification script against the same database:

```text
mariadb -h <host> -P <port> -u <user> -p <database> < database/deployment/2026_08_02_cash_advance_verify.sql
```

Every required object should report `PASS`; role rows are informational because
the production role policy is intentionally not assumed. Compare the recorded
pre-deployment counts, especially `payrelease`, with the verification output.
Confirm the six migration rows exist only after the schema checks succeed.

## Rerun/idempotency behavior

Columns, indexes, FKs, permissions, and migration records are checked before
creation. Equivalent ordered index compositions are recognized even under a
different name. Obsolete cutoff unique indexes are dropped only when they
actually exist. Running the patch again should not duplicate objects or rows.

## Rollback

After payroll activity or request data has been created, the safest rollback is
to restore the pre-deployment backup, roll back application code, and reconcile
transactions created after deployment. Do not drop tables or traceability
columns casually. The rollback SQL removes only explicitly enabled role and
migration rows and leaves destructive DDL commented as manual-review material.
