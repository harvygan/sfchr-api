# Department Head / Substitute Approver Deployment

This package adds nullable, employee-based Department Head and Substitute Head
configuration plus additive approver-source/snapshot fields for migrated filing
workflows. It does not reinterpret `comoffice.headid`, does not guess legacy
assignments, and does not rewrite existing filings.

The package also incorporates corrective migration `000014`: new Travel Pass
filings may leave the legacy `operations_manager_employee_id` NULL while retaining
all existing non-NULL historical assignments.

Run the read-only preflight first. Apply the schema patch only after reviewing the
reported Departments. Existing NULL assignments are intentionally allowed; filings
using this workflow fail closed until an explicit configuration is saved.

The Laravel migration is the authoritative application path. These MariaDB scripts
are for controlled operators who need a schema-only deployment path and must be
reviewed against the integrated application version.
