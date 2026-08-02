# Cash Advance database impact audit

> **Superseded package notice:** this report and its companion SQL files replace
> the earlier calendar-day package. The earlier interpretation of `15` and
> `30` as `addDays()` intervals is not production-ready.

Audit date: 2026-08-02
Repository baseline: `9fe435fee0168136083c5bad8131f8549eb0f260`
Target: MariaDB 10.5.x
Database inspected locally: `hrmispayroll`

## Scope and starting state

The baseline already contained the original Vale/account-charge schema and the
June workflow/print migrations. The deployment delta is the five migrations
named below. The local database had all five marked `Ran` (migration IDs 72–76,
batches 9–13). No production connection was made.

The working tree already contained the Cash Advance implementation changes
listed in the request. Those changes were preserved; this audit adds only the
files in `database/deployment/`.

The corrected domain values are `semi_monthly` for legacy `15` and
`monthly_month_end` for legacy `30`.

## Migration inventory

| Migration | Purpose | Exact database impact |
|---|---|---|
| `2026_08_01_000001_add_flexible_cash_advance_amortization` | Calendar-day scheduling and payroll-run identity | Adds the charge, schedule, and deduction columns listed below; makes schedule `payroll_period` nullable; replaces cutoff unique keys with installment/run keys; adds coverage indexes; creates the additional-request table; inserts three permissions. |
| `2026_08_01_000002_add_cash_advance_attempt_breakdown` | Attempt amount breakdown | Adds `base_due_amount`, `additional_due_amount`, `carryover_amount`, and `attempted_amount` to deductions, all `DECIMAL(12,2) NOT NULL DEFAULT 0`. |
| `2026_08_01_000003_add_payroll_run_key_to_payrelease` | Payrelease idempotency | Adds nullable `payroll_run_key VARCHAR(180)` and non-unique `payrelease_run_key_idx`. |
| `2026_08_01_000004_add_additional_deduction_review_fields` | Review outcome data | Adds nullable `approved_effective_date DATE` and nullable `reviewer_remarks TEXT` to the request table. |
| `2026_08_01_000005_add_projected_additional_schedule_amounts` | Prospective plan visibility | Adds `projected_additional_amount` and `projected_total_amount`, both `DECIMAL(12,2) NOT NULL DEFAULT 0`, to schedules. |
| `2026_08_02_000006_correct_cash_advance_payroll_frequency` | Correct frequency semantics and projection repair | Adds `deduction_frequency VARCHAR(30) NULL`, maps legacy values, adds its index, and rebuilds pending future projections using 15th/month-end cutoffs. |

Migration 000001 has an important partial-state weakness: its table-creation
helper returns when the request table already exists, so a pre-existing table
can lack the migration's indexes and foreign key. The production patch repairs
those objects conditionally.

## New table

### `cash_advance_additional_deduction_requests`

Exact local columns:

| Column | Type/null/default |
|---|---|
| `id` | `BIGINT UNSIGNED`, primary key, auto increment, not null |
| `employee_account_charge_id` | `BIGINT UNSIGNED`, not null |
| `employee_id` | `INT UNSIGNED`, not null |
| `requested_amount` | `DECIMAL(12,2)`, not null |
| `approved_amount` | `DECIMAL(12,2)`, nullable |
| `requested_effective_date` | `DATE`, not null |
| `authorization_confirmed` | `TINYINT(1)`, not null, default `0` |
| `employee_reason` | `TEXT`, nullable |
| `status` | `VARCHAR(30)`, not null, default `'pending'` |
| `rejection_reason` | `TEXT`, nullable |
| `reviewed_by_user_id` | `INT UNSIGNED`, nullable |
| `reviewed_at` | `DATETIME`, nullable |
| `created_at`, `updated_at` | `TIMESTAMP`, nullable, default `NULL` |
| `approved_effective_date` | `DATE`, nullable |
| `reviewer_remarks` | `TEXT`, nullable |

Primary key: `id`. Required indexes are `cadreq_charge_idx` on
`employee_account_charge_id`, `cadreq_employee_idx` on `employee_id`,
`cadreq_status_idx` on `status`, and `cadreq_employee_status_idx` on
`(employee_id,status)`. These short names are required because the original
Laravel-generated names exceed MariaDB's 64-character identifier limit. Required foreign key is
`employee_account_charge_id` → `employee_account_charges.id ON DELETE CASCADE`,
named `cadreq_charge_fk` because the migration-generated name exceeds MariaDB's
64-character identifier limit.
The local table contained 2 rows but lacked these secondary indexes and FK;
the patch repairs them. No cash-advance FK is inferred because the final table
uses the account-charge key.

## Modified tables and exact added fields

The following are the feature-delta fields. “Existing data action” means the
migration-defined default only; no projected rows, dates, intervals, or legacy
period values are invented.

### `employee_account_charges`

| Column | Definition | Existing data action |
|---|---|---|
| `amortization_basis` | `VARCHAR(30) NULL` | remains null when unknown |
| `start_deduction_date` | `DATE NULL` | remains null when unknown |
| `deduction_interval_days` | `SMALLINT UNSIGNED NULL` | remains null when unknown |
| `schedule_mode` | `VARCHAR(30) NOT NULL DEFAULT 'legacy_fixed'` | safe legacy default |
| `successful_deduction_count` | `INT UNSIGNED NOT NULL DEFAULT 0` | zero default |
| `skipped_payroll_count` | `INT UNSIGNED NOT NULL DEFAULT 0` | zero default |
| `additional_recurring_deduction` | `DECIMAL(12,2) NOT NULL DEFAULT 0.00` | zero default |
| `additional_deduction_effective_date` | `DATE NULL` | remains null when unknown |
| `carryover_amount` | `DECIMAL(12,2) NOT NULL DEFAULT 0.00` | zero default |
| `last_successful_deduction_date` | `DATE NULL` | remains null when unknown |

Indexes: `eac_start_date_idx(start_deduction_date)` and
`eac_schedule_mode_idx(schedule_mode)`.

### `employee_account_charge_schedules`

| Column | Definition | Existing data action |
|---|---|---|
| `installment_sequence` | `INT UNSIGNED NULL` | null if not inferable |
| `scheduled_deduction_date` | `DATE NULL` | null if not inferable |
| `payroll_run_key` | `VARCHAR(180) NULL` | null for historical rows |
| `payroll_coverage_type` | `VARCHAR(30) NULL` | null for historical rows |
| `payroll_coverage_from` | `DATE NULL` | null for historical rows |
| `payroll_coverage_to` | `DATE NULL` | null for historical rows |
| `normal_amount` | `DECIMAL(12,2) NOT NULL DEFAULT 0.00` | zero default |
| `carryover_before` | `DECIMAL(12,2) NOT NULL DEFAULT 0.00` | zero default |
| `skip_reason` | `VARCHAR(40) NULL` | null when unknown |
| `projected_additional_amount` | `DECIMAL(12,2) NOT NULL DEFAULT 0.00` | zero default |
| `projected_total_amount` | `DECIMAL(12,2) NOT NULL DEFAULT 0.00` | zero default |

`payroll_period` is changed to `TINYINT UNSIGNED NULL`. New unique index:
`eac_schedule_installment_unique(employee_account_charge_id,installment_sequence)`.
New non-unique index: `eac_sched_coverage_idx(payroll_coverage_type,payroll_coverage_from,payroll_coverage_to)`.
The old cutoff unique composition `(employee_account_charge_id,payroll_month,payroll_year,payroll_period)` is removed only when it exists.

### `employee_account_charge_deductions`

| Column | Definition |
|---|---|
| `payroll_run_key` | `VARCHAR(180) NULL` |
| `payroll_coverage_type` | `VARCHAR(30) NULL` |
| `payroll_coverage_from` | `DATE NULL` |
| `payroll_coverage_to` | `DATE NULL` |
| `base_due_amount` | `DECIMAL(12,2) NOT NULL DEFAULT 0.00` |
| `additional_due_amount` | `DECIMAL(12,2) NOT NULL DEFAULT 0.00` |
| `carryover_amount` | `DECIMAL(12,2) NOT NULL DEFAULT 0.00` |
| `attempted_amount` | `DECIMAL(12,2) NOT NULL DEFAULT 0.00` |

New unique index: `eac_deduction_schedule_run_unique(employee_account_charge_id,employee_account_charge_schedule_id,payroll_run_key)`. The old cutoff unique composition is removed only when present.

### Corrected frequency semantics

`deduction_interval_days` remains for backward compatibility but is no longer a
calendar-day increment. `15` maps to `semi_monthly` and allows first/15th and
second/month-end cutoffs. `30` maps to `monthly_month_end` and allows only the
second/month-end cutoff. Cutoff period 1 is the first cutoff and period 2 is
the month-end cutoff. For custom coverage, the actual coverage end is used
when it is the 15th or the final day of the month. A monthly charge during the
first cutoff is not due and cannot create a financial skip or carryover.

Projected dates use actual month ends, including February 28/29, and retain
the original start-date threshold.

### `payrelease`

Added `payroll_run_key VARCHAR(180) NULL` and non-unique
`payrelease_run_key_idx(payroll_run_key)`. Existing baseline traceability
columns `employee_account_charge_id`, `employee_account_charge_schedule_id`,
and `charge_source_type` are preserved.

## Foreign keys and constraints

The only foreign key introduced by the five feature migrations is the request
table's account-charge FK described above. The foundational local schema did
not define FKs for the schedule or deduction tables, so this patch does not
invent them. Before adding the request FK, the deployment validates orphan
rows and stops with a clear error.

## Permissions and role assignments

Exact permission rows introduced by 000001 (all guard `web`):

| Permission name | Purpose |
|---|---|
| `employee cash advance additional deduction request` | Employee submits an additional recurring deduction request. |
| `transaction cash advance additional deduction approve` | HR/Payroll approves a request. |
| `transaction cash advance additional deduction reject` | HR/Payroll rejects a request. |

Local IDs were 463, 464, and 465. IDs are not portable and are not used by the
deployment script. Local role inspection found both `admin` and `employee`
holding all three permissions. That gives the local employee role approval and
rejection permissions and requires production administrator review. The patch
therefore defaults role assignment off. An optional guarded section can assign
the request permission to exact role name `employee` and approve/reject to
exact role name `admin`, only after production role names are confirmed.

The baseline also contains the earlier Vale permissions (employee filing and
print, admin print/settings, and report viewing); those are not reinserted by
this corrective deployment package.

## Data backfills and compatibility operations

Migration 000006 performs a deterministic backfill: cash-advance interval 15
becomes `semi_monthly`, and interval 30 becomes `monthly_month_end`. Unknown
values remain null. It rebuilds only pending, unposted projected rows; posted,
skipped, ledger-linked, and payrelease-linked rows are preserved.

Other safe effects are the declared
column defaults: `legacy_fixed`, zero counters/amounts, and null unknown dates,
keys, coverage, and skip reasons. The patch deliberately does not:

- fabricate start dates or intervals;
- convert period zero into a date;
- generate schedules for legacy records;
- rewrite posted deductions or payrelease;
- recalculate historical amounts.

It validates zero/duplicate conditions before new uniqueness and FK objects.
No local invalid interval date or duplicate schedule/run key was found; request
orphan count was zero.

## Local schema evidence

Local row counts at audit time: cash advances 5; account charges 5; schedules
33; deductions 7; additional requests 2; payrelease 458,674; payreleasenet
14,414; print settings 1; permissions 339; roles 19; role assignments 342.
The local request table was missing the expected secondary indexes and FK,
which is the confirmed partial-migration repair case. No `eac_schedule_period_unique`
index remained locally, but the deployment handles it defensively if present.

## Deployment artifacts

- [Production patch](2026_08_02_cash_advance_production_patch.sql)
- [Verification script](2026_08_02_cash_advance_verify.sql)
- [Rollback plan](2026_08_02_cash_advance_rollback.sql)
- [Deployment guide](2026_08_02_cash_advance_deployment_guide.md)

The SQL is MariaDB 10.5-compatible stored-procedure/conditional-DDL syntax,
uses no credentials, and is intentionally rerunnable rather than atomic.

## Impact summary

| Change type | Object | Details |
|---|---|---|
| New table | `cash_advance_additional_deduction_requests` | 15-column final table plus conditional indexes and account-charge FK. |
| Added columns | `employee_account_charges` | 10 scheduling, counter, additional-deduction, carryover fields. |
| Added column | `employee_account_charges` | `deduction_frequency VARCHAR(30) NULL`; `semi_monthly` or `monthly_month_end`. |
| Added columns | `employee_account_charge_schedules` | 11 sequence/date/coverage/amount fields. |
| Added columns | `employee_account_charge_deductions` | 8 payroll-attempt breakdown fields. |
| Added column | `payrelease` | `payroll_run_key VARCHAR(180) NULL`. |
| Modified column | schedules | `payroll_period` becomes nullable `TINYINT UNSIGNED`. |
| Added indexes | charges/schedules/deductions/payrelease/request table | Exact names and ordered columns are above and in the SQL. |
| Added index | `employee_account_charges` | `eac_deduction_frequency_idx(deduction_frequency)`. |
| Removed/replaced indexes | schedules/deductions | Only existing cutoff-oriented equivalent unique indexes are dropped. |
| Added FK | request table | `employee_account_charge_id` → account charge, cascade delete. |
| Added permissions | `permissions` | Three exact names above, idempotently. |
| Role assignment | `role_has_permissions` | Optional, disabled by default; resolves names and guards. |
| Backfill | existing rows | Legacy cash-advance 15/30 values map to explicit frequencies; future pending projections are repaired. |

The corrected package also represents migration
`2026_08_02_000006_correct_cash_advance_payroll_frequency`; the production SQL
inserts migrations 000001 through 000006 idempotently.
| Migration records | `migrations` | 000001–000005 inserted last when absent. |
