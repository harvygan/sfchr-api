# Co-Developer Database Test Guide

This is a non-production rehearsal. Passing it is evidence for later review; it does
not authorize a commit, push, or production deployment.

## Procedure

1. Confirm the selected database is the intended co-developer test database and the
   server is MariaDB 10.5-compatible. Never reuse production credentials.
2. Create a fresh complete backup with the matching MariaDB client. Include schema,
   data, routines, triggers, and events; record its path, size, and SHA-256. Stop if
   backup creation fails.
3. Review Laravel migration status. Apply or verify the integrated, unrelated
   `2026_08_22_000001_add_half_day_mode_to_benefit_table` migration through Laravel.
   It must not be inserted into migration history by this authorization-only SQL
   package.
4. Run `02_preflight_read_only.sql`. Review every detail result, migration state,
   context-column state, role count, permission count, linkage issue, pivot orphan,
   and ambiguous account. Confirm `EXPECTED_USER_MODEL_TYPE` reports exact matches
   for `App\Models\UserManagement\UserModel`. A `MODEL TYPE MISMATCH` result means
   account-role totals are deliberately suppressed; stop instead of treating all
   accounts as zero-role.
5. Review the exact manifests in `04_deterministic_backfill.sql` and the one-run
   script. Only `employee[web]`, `admin[web]`, `administrator[web]`, `hr[web]`, and
   `viewer[web]` receive automatic legacy role context. Other NULL role contexts
   are intentionally not guessed. An explicit custom role context is preserved but
   must pass account and permission compatibility checks.
6. From the repository root, run the package through MariaDB 10.5 with source errors
   treated as fatal:

   ```powershell
   mariadb --abort-source-on-error --host=<host> --port=<port> --user=<user> --database=<non-production-db> --execute="source database/deployment/authorization_context/11_authorization_context_one_run_mariadb.sql"
   ```

   Supply credentials through an approved client option file or secure prompt; do
   not put passwords in commands, scripts, or repository files.
7. If the script reports `NOT READY`, it terminates with SQLSTATE `45000` and
   `Authorization contexts remain unresolved; Stage 1 completed and Stage 2 was not
   applied.` Stage 1 remains installed and Stage 2 was not applied. Review the
   reported unresolved accounts, roles, permissions, linkage, duplicate Employee
   accounts, and permission incompatibilities. Error `1295` is not an expected
   controlled stop; stop and report it as a package compatibility defect.
8. Apply only separately reviewed, explicit remediation. Use exact role name plus
   guard and the worksheet in `05_remediation_guidance.md`. Never choose roles,
   delete accounts, or clear `employee_id` merely to make verification pass.
9. Rerun the preflight and one-run script. Its schema, metadata backfill, constraints,
   and migration bookkeeping are guarded for reruns. If a prior attempt completed
   Stage 1 schema/backfill but failed before inserting the Stage 1 migration row, do
   not insert that row manually: rerun the corrected package so it verifies/reuses
   Stage 1 and records each authorization migration exactly once. Do not restore
   solely because Stage 1 exists or manually execute Stage 2 to bypass the package.
10. With the matching application code deployed, run:

   ```text
   php artisan authorization:verify-context --mode=runtime --refresh
   php artisan authorization:verify-context --mode=enforcement --refresh
   php artisan authorization:verify-context --mode=cutover --refresh
   ```

   Require `READY` for all three after Stage 2. The configured default Employee role
   is application configuration and must be validated by the Artisan verifier.
11. Clear Laravel configuration/route/view caches as appropriate, reset the Spatie
    permission cache, refresh authorization readiness, and restart non-production
    long-lived workers if present.
12. Manually test a valid Back Office account, Employee account, employee-linked Back
    Office account, Role/Privilege Management, Username Management, and Employee
    Information reuse without credential changes or duplicate creation.
13. Record results and retain the backup. Do not commit or push merely because this
    database rehearsal passed; wait for the repository owner's explicit decision.

## Receiving an already-Stage-2 database

This section replaces the legacy rehearsal procedure when the imported database
already reports authorization migrations `000011` and `000012` as Ran. Do not rerun
legacy remediation, scripts `03`, `04`, `07`, the `11` one-run package, or manual
authorization migration bookkeeping.

1. Pull the exact code commit that matches the supplied database.
2. Import the database and configure the local `.env` without sharing credentials.
3. Install Composer dependencies and npm dependencies/build assets as appropriate.
4. Run `php artisan optimize:clear`.
5. Run `php artisan permission:cache-reset` when the command is available.
6. Run `php artisan migrate:status` and confirm `000011` and `000012` are Ran.
7. Run runtime, enforcement, and cutover verification with `--refresh`.
8. Require all three modes to report `READY`.
9. Perform browser smoke testing for Employee, Back Office, Employee Information,
   Role/Privilege Management, and Username Management behavior.

## Rollback

Roll application code back first. During Stage 1, retain the nullable metadata unless
an exact restore is required. After Stage 2, `09_rollback_constraints.sql` returns the
database to the Stage 1 shape while preserving context values. Restoring the fresh
pre-run backup is the strongest fallback for this co-developer rehearsal.
