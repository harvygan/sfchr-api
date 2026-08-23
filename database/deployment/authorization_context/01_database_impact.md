# Authorization Context Database Impact

## Stage 1: expand

- `muser.account_context VARCHAR(16) NULL`
- `roles.is_employee_role TINYINT(1) NULL`
- `permissions.permission_context VARCHAR(16) NULL`
- Non-unique context lookup indexes
- Deterministic metadata and account backfill only

Automatic legacy role classification is intentionally limited to exact `web`
roles: `employee` (Employee Pages) and `admin`, `administrator`, `hr`, `viewer`
(Back Office). Every other NULL role context remains unresolved for explicit review.
An already explicit custom role context is preserved and checked for account and
permission compatibility; its name alone is never classified.

`NULL` always means unresolved. It is never interpreted as Back Office.

Stage 1 is an operational transition state. Once deterministic backfill has run,
resolved accounts may use the application while unrelated unresolved accounts are
rejected individually. Runtime requires the three context columns, but it does not
require Stage 2 constraints or globally clean data.

## Stage 2: enforce

- All three context columns become `NOT NULL` after preconditions pass.
- Account values are limited to `employee` and `backoffice`.
- Permission values are limited to `admin`, `employee`, and `shared`.
- `muser.employee_account_employee_id` is generated only for Employee-context accounts.
- A unique index on that generated key permits one Employee account per employee while allowing multiple linked Back Office accounts.

No role assignment, permission pivot, employee link, credential, or business record is silently changed.

Stage 2 readiness is a deployment/cutover requirement. Its absence does not make a
valid Stage 1 account unavailable at runtime.

## Standalone MariaDB package

`11_authorization_context_one_run_mariadb.sql` performs the same Stage 1 and
Stage 2 schema work as the Laravel migrations. It additionally embeds the reviewed
role/permission manifests, deterministic account backfill, stop-on-ambiguity
inspection, final schema verification, and guarded Laravel migration bookkeeping.

MariaDB DDL auto-commits. A run that finds ambiguous data intentionally retains the
completed nullable Stage 1 schema/backfill and does not execute Stage 2. Restore the
mandatory pre-run backup for the strongest rollback.

## Integrated migration ordering

Repository migration `2026_08_22_000001_add_half_day_mode_to_benefit_table` adds
`benefit.per_day_half_day_mode` and sorts before authorization Stage 1 (`000011`)
and Stage 2 (`000012`). It does not touch `muser`, `employee`, roles, permissions,
Spatie pivots, or any authorization index/constraint. The standalone authorization
SQL intentionally neither applies nor records that unrelated migration; apply it
through Laravel's normal migration workflow for the integrated application release.
