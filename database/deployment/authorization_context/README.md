# Authorization Context Database Package

This package installs the explicit Employee Pages versus Back Office authorization
metadata on MariaDB 10.5. It does not choose account roles, delete accounts, alter
credentials, clear `employee_id`, or clean unrelated Spatie pivots.

## Recommended co-developer rehearsal

1. Create and verify a full non-production backup.
2. Run `02_preflight_read_only.sql` and review all findings.
3. Review the exact role and permission manifests in
   `04_deterministic_backfill.sql` and
   `11_authorization_context_one_run_mariadb.sql`.
4. Run `11_authorization_context_one_run_mariadb.sql` with the MariaDB client option
   `--abort-source-on-error`.
5. If it stops, Stage 1 remains available. Resolve only explicitly approved
   ambiguities, rerun the read-only preflight, and rerun the same one-run script.
6. Require the runtime, enforcement, and cutover Artisan verification modes at the
   points described in `12_co_developer_database_test_guide.md`.

The one-run script is the canonical standalone entry point. Files `03` through `08`
remain available when the operator deliberately chooses a staged execution. MariaDB
DDL implicitly commits, so a stop after Stage 1 is a safe transition state rather
than an all-or-nothing transaction rollback.

Authorization tests that rebuild schema must be launched through
`php tests/Support/run_authorization_mariadb_tests.php`. The runner accepts only
dedicated `AUTH_CTX_MARIADB_*` connection variables, creates a random
`auth_ctx_laravel_test_<hex12>` database, and removes only that validated name. The
Laravel test base independently verifies the testing environment, MariaDB 10.5
server, configured database, connection database, and `SELECT DATABASE()` before
any table is dropped. It fails closed on any mismatch.

An unresolved enforcement state stops with SQLSTATE `45000` and the message
`Authorization contexts remain unresolved; Stage 1 completed and Stage 2 was not
applied.` Retain Stage 1, review the reported blockers, and rerun the corrected
one-run script from the beginning after approved remediation. Do not manually insert
authorization migration rows or execute Stage 2 to bypass the package. MariaDB error
`1295` is not an expected controlled deployment stop.

## Receiving an already-Stage-2 database

If an imported database already records both authorization migrations `000011` and
`000012` as Ran, do not run legacy remediation or scripts `03`, `04`, `07`, or `11`.
Do not add authorization migration rows manually. Pull the exact matching code
commit, import the supplied database, configure the local environment, install the
required Composer and frontend dependencies, then run `php artisan optimize:clear`
and `php artisan permission:cache-reset` where available. Confirm both migrations
with `php artisan migrate:status`, run the runtime, enforcement, and cutover
verification commands with `--refresh`, require all three to report `READY`, and
finish with browser smoke testing.

## Classification safety

Automatic legacy role classification uses only the reviewed exact `web` roles
`employee`, `admin`, `administrator`, `hr`, and `viewer`. Other roles with NULL
context remain unresolved and block Stage 2; they are never defaulted to Back
Office. A compatible explicit context already stored for a custom role is preserved
as target-specific metadata. Permission classification remains the exact reviewed
manifest. Account context is never inferred from username, numeric IDs, `role_type`,
`levid`, activity, or `employee_id` alone.

Pivots owned by an existing account or role must resolve to an existing role or
permission, and assigned permissions must use the `web` guard and reviewed manifest
context. Those failures block enforcement. Historical Spatie pivots whose owning
`muser` or role no longer exists remain visible diagnostics and are not deleted or
made blocking solely because the owner is absent.

Spatie user pivots are matched against the application's exact polymorphic model
identifier, `App\Models\UserManagement\UserModel`, with byte-exact `BINARY`
equality. This is independent of the client/session collation. The preflight reports
every stored pivot model type and suppresses account-role totals when role pivots
exist but none match the expected model; the one-run script stops before any schema
or data change in that condition.

Laravel migration names and procedure-supplied schema identifiers also use
byte-exact comparisons. This keeps bookkeeping independent of the session collation
and allows a rerun to resume safely when Stage 1 schema/backfill completed but its
migration row was not recorded. Only the two authorization migration names are
bookkept; unrelated migration history is never inserted or changed.

## Rollback

Roll application code back first. Retain nullable context metadata by default after
a Stage 1-only run. After Stage 2, `09_rollback_constraints.sql` removes final
enforcement artifacts and returns the context columns to nullable Stage 1 form while
preserving their values. Restoring the verified pre-run backup is the strongest
fallback for a database rehearsal.
