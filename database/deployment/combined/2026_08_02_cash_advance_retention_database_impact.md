# Combined Cash Advance and Retention database impact audit

> **Superseded artifacts:** the separate Cash Advance and Retention deployment
> patches are superseded by the combined SQL in this directory. Do not run both
> packages against the same database.

Audit date: 2026-08-02
Baseline: `9fe435fee0168136083c5bad8131f8549eb0f260`
Target: MariaDB 10.5.x
Database inspected: local `hrmispayroll` only; production was not accessed.

## Executive result

The final application uses `semi_monthly` and `monthly_month_end`. Legacy Cash
Advance values `15` and `30` are mapped to those values; they are not calendar
day intervals. Retention withdrawals remain manual releases and must not create
`payrelease` earnings. The patch is idempotent and partial-state aware, but DDL
is not atomic on MariaDB and a backup is mandatory.

## Starting state

Working tree changes were pre-existing and were preserved. Branch: `main`.
HEAD and `origin/main`: `9fe435fee0168136083c5bad8131f8549eb0f260`.
Local migrations through `2026_08_02_000009_add_retention_concurrency_and_stop_requests`
were marked `Ran` (batches 9–17). No production connection was made.

## Migration inventory

| Migration | Scope | Database impact |
|---|---|---|
| `2026_08_01_000001_add_flexible_cash_advance_amortization` | Cash Advance | Charge/schedule/deduction fields, nullable payroll period, schedule and attempt identities, additional-request table, three permissions. |
| `2026_08_01_000002_add_cash_advance_attempt_breakdown` | Cash Advance | Base, additional, carryover, attempted amount fields on deductions. |
| `2026_08_01_000003_add_payroll_run_key_to_payrelease` | Shared | `payroll_run_key` and run-key index on `payrelease`. |
| `2026_08_01_000004_add_additional_deduction_review_fields` | Cash Advance | Approved effective date and reviewer remarks. |
| `2026_08_01_000005_add_projected_additional_schedule_amounts` | Cash Advance | Projected additional and total schedule amounts. |
| `2026_08_02_000006_correct_cash_advance_payroll_frequency` | Cash Advance | `deduction_frequency`, legacy mapping, corrected future projection repair. |
| `2026_08_02_000007_add_retention_frequency_and_approval_stages` | Retention | Frequency, start date, manager/employee stage, activation, transaction coverage fields and indexes. |
| `2026_08_02_000008_remove_manager_permissions_from_employee_role` | Retention | Removes manager approval permissions from the ordinary `employee` role. |
| `2026_08_02_000009_add_retention_concurrency_and_stop_requests` | Retention | Per-setting transaction identity, stopped-setting fields, stop-request table, eight stop permissions and indexes. |

The patch records these nine migrations together in one new batch, only after
all schema and data work succeeds.

## New tables

`cash_advance_additional_deduction_requests` stores employee requests and HR
review outcomes. Its key fields are the account-charge ID, employee ID,
requested/approved amounts and effective dates, status, reviewer and audit
timestamps. It has a primary key on `id`, feature indexes on charge, employee,
status and employee/status, and `cadreq_charge_fk` to
`employee_account_charges(id)` with `ON DELETE CASCADE`.

`employee_retention_stop_requests` stores the two-stage Operations Manager and
HR stop workflow, including setting/request IDs, employee, reference, reason,
stage statuses, decisions, snapshots and timestamps. It has the primary key,
unique `reference_no`, and the request, setting, employee, manager, status and
compound status indexes listed in the verification script. The final local
migration defines no foreign keys for this table.

## Modified tables and feature columns

The combined patch conditionally adds the following exact definitions when
missing; unknown legacy values remain NULL:

| Table | Added/changed columns |
|---|---|
| `employee_account_charges` | `amortization_basis VARCHAR(30) NULL`; `start_deduction_date DATE NULL`; `deduction_interval_days SMALLINT UNSIGNED NULL`; `deduction_frequency VARCHAR(30) NULL`; `schedule_mode VARCHAR(30) NOT NULL DEFAULT 'legacy_fixed'`; successful/skipped counters `INT UNSIGNED NOT NULL DEFAULT 0`; additional/carryover amounts `DECIMAL(12,2) NOT NULL DEFAULT 0`; additional effective date and last successful date `DATE NULL`. |
| `employee_account_charge_schedules` | installment sequence, scheduled date, run/coverage fields, normal/carryover amounts, skip reason, projected additional and total amounts; `payroll_period` becomes `TINYINT UNSIGNED NULL`. |
| `employee_account_charge_deductions` | run/coverage fields and four breakdown amounts, all `DECIMAL(12,2) NOT NULL DEFAULT 0`. |
| `payrelease` | run/coverage fields; Cash Advance charge/schedule/source fields; Retention transaction/source fields; service-charge and travel-order traceability fields. |
| `employee_retention_requests` | deduction frequency; Operations Manager status; employee acknowledgement status/date/user; activation date. |
| `employee_retention_settings` | deduction frequency/start date; stopped date/user/stop-request ID. |
| `employee_retention_transactions` | retention setting ID; run/coverage fields. |

Existing `cash_advances`, `payreleasenet`, `deduction`, print-setting, role and
permission tables are prerequisites or baseline objects; the combined patch
does not invent new withdrawal-payroll columns.

## Index and constraint inventory

Feature indexes include `eac_start_date_idx(start_deduction_date)`,
`eac_schedule_mode_idx(schedule_mode)`, `eac_deduction_frequency_idx`,
`eac_schedule_installment_unique(employee_account_charge_id,installment_sequence)`,
`eac_sched_coverage_idx(payroll_coverage_type,payroll_coverage_from,payroll_coverage_to)`,
`eac_deduction_schedule_run_unique(employee_account_charge_id,employee_account_charge_schedule_id,payroll_run_key)`,
the `cadreq_*` indexes, `payrelease_*` traceability indexes, and the `ers_*`,
`ert_*`, and `ersr_*` indexes. The exact ordered-column output is produced by
both the patch and the verification script. Equivalent indexes are detected by
ordered composition, not only by name. Obsolete cutoff uniqueness is removed
only when the exact equivalent unique index exists. Duplicate keys abort before
unique-index creation.

## Permissions and role changes

The patch inserts these exact web permissions if absent:

* `employee cash advance additional deduction request`
* `transaction cash advance additional deduction approve`
* `transaction cash advance additional deduction reject`
* `employee retention stop filing`
* `employee retention stop view`
* `operations manager retention stop approvals view`
* `operations manager retention stop approvals approve`
* `operations manager retention stop approvals reject`
* `transaction retention stop requests view`
* `transaction retention stop requests approve`
* `transaction retention stop requests reject`

The ordinary `employee` role is explicitly stripped of the three legacy
Operations Manager Retention approval permissions. New broad HR/manager role
assignments are intentionally not guessed; production administrators must
confirm role names and assign them separately if required.

## Backfills and safety

Only deterministic Cash Advance mappings are performed: interval `15` becomes
`semi_monthly`, and interval `30` becomes `monthly_month_end`, when the explicit
frequency is NULL. New numeric/default fields use migration-defined defaults.
Unknown dates, periods, schedules and legacy balances are not fabricated. If
the corrective migration is absent, only future pending Cash Advance projection
rows with no payroll-run key are repaired; posted/non-pending rows are retained.
Ambiguous pending rows with deduction-ledger history stop the script. No
Retention projected rows, payroll deductions, withdrawals or historical
payrelease amounts are rewritten.

## Validation limitation

The local development database was inspected read-only. A disposable cloned
MariaDB instance was not available in this run, so clean/partial/duplicate
deployment execution tests were not claimed. Run the guide’s disposable-database
matrix before production execution.
