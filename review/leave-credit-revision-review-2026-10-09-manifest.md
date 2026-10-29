# Leave Credit Revision Review Manifest

Date: 2026-10-09
Repository: `C:\Users\santo\OneDrive\Documents\GitHub\HRMISPayroll`

## Scope

This review package contains only the changed production files, the changed
MariaDB migration test, the new forward migration, and this manifest. It does
not contain credentials, `.env`, vendor, node_modules, `.git`, uploads, or
database dumps.

## Migration freeze

- `database/migrations/2026_10_09_000001_create_leave_credit_revision_reconciliation_tables.php`
- SHA-256: `C14662706B5DC397B7FC6807ACFE2C8328D5A2FADDDEEA6A4741888E16C97144`
- Applied to `dbpayroll-test` in batch `46`.
- Disposable MariaDB migration test: 4 tests, 34 assertions, all passed.
- `database/migrations/2026_10_09_000002_backfill_leave_credit_policy_history.php`
- SHA-256: `22AB8283028F94585776791A2EE0D9CBE4634531049CA3E6CF361A0C16914148`
- Applied to `dbpayroll-test` in batch `47`.
- Disposable MariaDB migration test: included in the 5-test, 37-assertion pass.

## Validation summary

- Leave-credit Unit contracts: 44 tests, 531 assertions, all passed.
- Disposable MariaDB migration fixture: 5 tests, 37 assertions, all passed.
- PHP lint: all changed PHP files passed.
- JavaScript syntax: all changed JavaScript files passed.
- Route listing: 23 leave-credit setup routes listed successfully.
- `git diff --check`: passed.
- Manual browser acceptance: not performed; reserved for the user.

## Known limitations

- The broad Unit suite is not green because it contains unrelated pre-existing
  contract failures and reaches the repository's 128 MB PHP memory ceiling in
  workbook/ZIP tests. The focused leave-credit suite is green.
- Legacy backfill creates baseline policy revisions, authority revisions,
  completed backfill runs, and assignment-history rows while preserving factual
  Leave/DTR rows. It does not synthesize item rows for every historical event;
  an explicit authority reconciliation records event-level before/after items.

## Changed files

See the ZIP contents for the exact production/test source set. Account Charge
files are intentionally excluded because none were changed.
