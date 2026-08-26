# Database impact

Adds nullable `comoffice.department_head_employee_id` and
`comoffice.substitute_head_employee_id`, plus indexes. Filing snapshot/source
columns (and the Cash Advance workflow version marker) are additive on the
integrated filing tables and are included in the reviewed schema patch.

Corrective migration `000014` changes only
`travel_passes.operations_manager_employee_id` nullability from `NOT NULL` to
`NULL`. This permits new Department-approver Travel Pass filings to leave the
legacy Operations Manager field unused; existing values are not rewritten.

No legacy `headid` values are translated. No Department or filing data is guessed,
backfilled, deleted, or rewritten.
