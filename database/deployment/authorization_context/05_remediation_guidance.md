# Explicit Remediation Input

Do not edit the deterministic backfill to guess ambiguous records.

## Unresolved role review

Only `employee[web]`, `admin[web]`, `administrator[web]`, `hr[web]`, and
`viewer[web]` are classified automatically during legacy backfill. Review every
other role whose `is_employee_role` is NULL before Stage 2:

1. Record the exact role name and guard.
2. Inspect all accounts using the role.
3. Inspect its assigned permissions and each permission context.
4. Inspect direct permissions on affected accounts.
5. Obtain an explicit human decision: Employee Pages (`1`) or Back Office (`0`).
6. Apply one reviewed, scoped update inside a transaction. For example, replace the
   placeholders below and require exactly one affected row:

   ```sql
   UPDATE roles
   SET is_employee_role = <approved_0_or_1>
   WHERE name = '<exact_approved_role_name>'
     AND guard_name = '<exact_approved_guard>'
     AND is_employee_role IS NULL;
   ```

7. Rerun deterministic account backfill and both SQL/Artisan enforcement checks.

Never run a catch-all update against every NULL role context. A non-authoritative
role that already has explicit `0` or `1` metadata keeps that target-specific value,
but all account and permission compatibility checks must still pass.

For every unresolved account, obtain reviewed values for:

| muser ID | Approved account context | Approved single role name | Guard | Reviewer | Ticket/reference |
|---:|---|---|---|---|---|

Rules:

- Context is exactly `employee` or `backoffice`.
- Role is identified by exact `name` plus `guard_name`; never numeric role ID alone.
- Employee accounts require a valid employee link.
- Back Office accounts may retain a valid employee link.
- Zero-role and multi-role accounts require explicit role decisions.
- Do not clear `employee_id`, delete accounts, or remove roles without separate authorization.
- Convert approved mappings into an environment-specific reviewed remediation artifact. Do not commit production account mappings to this repository.

## Employee Information Stage 1 transition adoption

During the nullable Stage 1 transition, Employee Information provisioning may adopt
one already-linked unresolved account instead of creating a duplicate. Adoption is
limited to the same `muser` row when all of these facts are confirmed under a
transaction and row locks:

- no resolved Employee-context account already exists for the employee;
- exactly one linked account has `account_context IS NULL`;
- that account has exactly one `web` role classified with
  `is_employee_role = 1`;
- the employee link is valid; and
- its role and direct permissions are resolved and limited to `employee` or
  `shared` permission context.

The lifecycle changes only `account_context` from `NULL` to `employee`, preserves
the existing role and credentials, and records a safe adoption activity after the
transaction commits. A Back Office account is never adopted, and zero-role,
multi-role, incompatible-permission, or multiple-candidate states require explicit
administrative remediation. This is a lifecycle transition rule, not inference from
`employee_id`.
