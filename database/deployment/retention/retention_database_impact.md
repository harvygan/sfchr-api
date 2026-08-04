# Retention database impact

This package is the forward patch for the repository's existing Retention baseline (the tables created by the `2026_05_01`, `2026_05_27`, `2026_05_31`, `2026_06_01`, and `2026_06_08` retention migrations). It supersedes no existing posted payroll data and does not rewrite historical transactions.

## Migration represented

`2026_08_02_000007_add_retention_frequency_and_approval_stages`, `2026_08_02_000008_remove_manager_permissions_from_employee_role`, and `2026_08_02_000009_add_retention_concurrency_and_stop_requests`

## Added columns

| Table | Column | Type | Null/default | Purpose |
|---|---|---|---|---|
| employee_retention_requests | deduction_frequency | varchar(30) | nullable | `semi_monthly` or `monthly_month_end` |
| employee_retention_requests | operations_manager_status | varchar(30) | nullable | manager stage: pending/approved/rejected |
| employee_retention_requests | employee_acknowledgment_status | varchar(30) | nullable | HR-filed employee stage |
| employee_retention_requests | employee_acknowledged_at | datetime | nullable | final employee acknowledgment timestamp |
| employee_retention_requests | employee_acknowledgment_user_id | unsigned int | nullable | acknowledgment actor |
| employee_retention_requests | activation_at | datetime | nullable | payroll activation timestamp |
| employee_retention_settings | deduction_frequency | varchar(30) | nullable | active setting frequency snapshot |
| employee_retention_settings | deduction_start_date | date | nullable | eligibility threshold snapshot |
| employee_retention_transactions | payroll_run_key | varchar(180) | nullable | regeneration/idempotency trace |
| employee_retention_transactions | payroll_coverage_type | varchar(30) | nullable | payroll coverage context |
| employee_retention_transactions | payroll_coverage_from | date | nullable | coverage start |
| employee_retention_transactions | payroll_coverage_to | date | nullable | coverage end |

## Indexes

`ret_req_manager_stage_idx (operations_manager_employee_id, operations_manager_status, status)`, `ers_frequency_idx (deduction_frequency, status)`, `ert_payroll_run_key_idx (payroll_run_key)`, and `ert_coverage_idx (payroll_coverage_type, payroll_coverage_from, payroll_coverage_to)` are added only when an equivalent non-unique ordered index is absent.

## Backfills

- Null request and setting frequencies become `semi_monthly`, the safe legacy interpretation for existing retention records.
- Existing approved-setting start dates copy from the linked request where available; unknown dates remain null.
- Existing payroll deduction transaction keys are derived only when month/year/period are all present. Ambiguous rows remain null.
- No posted amount, running balance, withdrawal, or payrelease row is changed.

## Existing baseline objects

The package requires the existing retention tables, `payrelease`, `permissions`, and `migrations` tables. Their creation and historical changes remain represented by the Laravel migrations already recorded in the local database; the raw patch fails rather than silently recreating a partial or incompatible baseline.

## Permissions

No new permission is required by this patch. Existing retention permissions are preserved. The package idempotently restores the currently used Retention permission names if a partially migrated database is missing one, without assigning them to roles automatically.

The 000008 correction removes the three Operations Manager Retention approval permissions from the exact `employee` role by role and guard name. Local inspection found those privileged assignments on role `employee`; they are not safe for ordinary employees.

## Concurrent settings and stop requests

`employee_retention_transactions.retention_setting_id` scopes every new payroll transaction to one authorization. `employee_retention_settings` receives `stopped_at`, `stopped_by`, and `stop_request_id`. New table `employee_retention_stop_requests` stores the employee request, original manager, manager decision, HR decision, snapshots, reason, and effective stop timestamp. The payroll-run index is non-unique because regeneration preserves reversal history; application locking and setting/run checks prevent duplicate active postings.
