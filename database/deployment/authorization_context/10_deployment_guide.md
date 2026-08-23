# Authorization Context Deployment Guide

For a single MariaDB-client execution, use
`11_authorization_context_one_run_mariadb.sql`. The numbered Stage 1/verification/
Stage 2 scripts remain available for an explicitly staged deployment.

1. Back up the database.
2. Review Laravel migration status. The integrated repository's
   `2026_08_22_000001_add_half_day_mode_to_benefit_table` migration is independent
   and precedes authorization migrations `000011`/`000012`; run or verify it through
   Laravel rather than reproducing it in this authorization-only SQL package.
3. Run `02_preflight_read_only.sql`.
4. Review role and permission manifests. Automatic legacy role classification is
   deliberately limited to `employee[web]`, `admin[web]`, `administrator[web]`,
   `hr[web]`, and `viewer[web]`. A NULL context on any other role requires explicit
   review and intentionally stops Stage 2.
5. Enter maintenance mode for the Stage 1 schema/application deployment boundary.
6. Run `03_expand_schema.sql`.
7. Run `04_deterministic_backfill.sql`.
8. Deploy the context-aware application version that supports both nullable Stage 1 and enforced Stage 2.
9. Clear configuration, route, view, application, and Spatie permission caches.
10. Restart long-lived workers.
11. Run `php artisan authorization:verify-context --mode=runtime --refresh` and require `READY`.
12. Smoke-test a resolved Admin, Employee, and employee-linked Back Office account.
13. If transition operation is approved, exit maintenance mode. Resolved accounts may operate; unresolved accounts are rejected individually.
    Employee Information may safely resolve one eligible linked Stage 1 account from
    `account_context = NULL` to `employee` under the guarded adoption rules in
    `05_remediation_guidance.md`; it never infers context from `employee_id` or
    converts a Back Office account.
14. Prepare and approve explicit mappings using `05_remediation_guidance.md`.
15. Apply only the environment-specific approved remediation.
16. Run `06_verify_backfill.sql`; every result set must be clean.
17. Run `php artisan authorization:verify-context --mode=enforcement --refresh` and require `READY` before Stage 2.
18. Enter maintenance mode if the application was operating during transition.
19. Run `07_enforce_constraints.sql`.
20. Run `php artisan authorization:verify-context --mode=cutover --refresh` and require `READY`.
21. Clear caches and restart long-lived workers again.
22. Smoke-test Admin, Employee, and employee-linked Back Office accounts.
23. Exit maintenance mode.
24. Monitor authentication, 403, 503, and SQL logs.

`--mode=runtime` checks only the fundamental Stage 1 context infrastructure.
`--mode=enforcement` performs the database-wide checks required before Stage 2.
`--mode=cutover` additionally verifies the final Stage 2 schema and constraints. The
command defaults to `cutover` when no mode is supplied.

Rollback order is application first. Retain context schema by default. Use `09_rollback_constraints.sql` only after application rollback and explicit approval.

## Standalone SQL migration bookkeeping

The one-run script reads `MAX(migrations.batch) + 1` once at the start of that run.
If neither authorization migration is recorded, both exact migration names use that
single new batch, matching one Laravel deployment invocation. If Stage 1 is already
recorded and Stage 2 is completed on a later rerun, Stage 2 receives the next batch.
Rows are inserted only when absent; unrelated history is never updated. Stage 2 is
recorded only after every final artifact verifies successfully.

## Already-migrated database handoff

When a supplied database already has authorization migrations `000011` and `000012`
marked Ran, this legacy deployment procedure does not apply. Do not run legacy
remediation, `03_expand_schema.sql`, `04_deterministic_backfill.sql`,
`07_enforce_constraints.sql`, or the `11` one-run package, and do not alter migration
bookkeeping manually.

Use the exact matching application commit, import the database, configure `.env`,
install Composer/npm dependencies and build assets as the repository requires, run
`php artisan optimize:clear` and `php artisan permission:cache-reset`, and inspect
`php artisan migrate:status`. After confirming `000011` and `000012` are Ran, run all
three authorization verifiers with `--refresh`, require `READY` from runtime,
enforcement, and cutover, then perform browser smoke testing.

## Controlled stop and resume

An enforcement blocker produces SQLSTATE `45000` with
`Authorization contexts remain unresolved; Stage 1 completed and Stage 2 was not
applied.` This deliberately retains the Stage 1 schema, deterministic metadata, and
verified Stage 1 bookkeeping. Inspect and explicitly remediate the reported blocker,
then rerun the same one-run script from the beginning. Do not restore merely because
Stage 1 exists, manually add either authorization migration row, or run Stage 2 DDL
outside the package. A successful rerun records `000012` exactly once. MariaDB error
`1295` is a package/client compatibility failure, not an expected controlled stop.
