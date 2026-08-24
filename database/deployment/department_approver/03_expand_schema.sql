-- Legacy tables may contain zero-date defaults rejected by MariaDB 10.5
-- during an otherwise additive ALTER TABLE. Relax only this session and
-- restore it after the patch; no data or column defaults are rewritten.
SET @department_approver_previous_sql_mode = @@SESSION.sql_mode;
SET SESSION sql_mode = REPLACE(REPLACE(@@SESSION.sql_mode, 'NO_ZERO_DATE', ''), 'NO_ZERO_IN_DATE', '');

ALTER TABLE comoffice
  ADD COLUMN IF NOT EXISTS department_head_employee_id BIGINT NULL,
  ADD COLUMN IF NOT EXISTS substitute_head_employee_id BIGINT NULL,
  ADD INDEX IF NOT EXISTS comoffice_department_head_employee_idx (department_head_employee_id),
  ADD INDEX IF NOT EXISTS comoffice_substitute_head_employee_idx (substitute_head_employee_id);

ALTER TABLE leavefile
  ADD COLUMN IF NOT EXISTS department_approver_source VARCHAR(32) NULL,
  ADD INDEX IF NOT EXISTS leavefile_department_approver_source_idx (department_approver_source);

ALTER TABLE obtime
  ADD COLUMN IF NOT EXISTS department_approver_source VARCHAR(32) NULL,
  ADD INDEX IF NOT EXISTS obtime_department_approver_source_idx (department_approver_source);

ALTER TABLE ovtimereq
  ADD COLUMN IF NOT EXISTS department_approver_source VARCHAR(32) NULL,
  ADD INDEX IF NOT EXISTS ovtimereq_department_approver_source_idx (department_approver_source);

ALTER TABLE travel_passes
  ADD COLUMN IF NOT EXISTS department_approver_employee_id BIGINT NULL,
  ADD COLUMN IF NOT EXISTS department_approver_source VARCHAR(32) NULL,
  ADD INDEX IF NOT EXISTS travel_passes_department_approver_employee_idx (department_approver_employee_id),
  ADD INDEX IF NOT EXISTS travel_passes_department_approver_source_idx (department_approver_source);

-- Migration 000014 compatibility: new Department-approver Travel Pass rows do
-- not use the legacy Operations Manager assignment. Existing non-NULL legacy
-- values are preserved by changing only the column nullability.
ALTER TABLE travel_passes
  MODIFY operations_manager_employee_id INT UNSIGNED NULL;

ALTER TABLE employee_retention_requests
  ADD COLUMN IF NOT EXISTS department_approver_employee_id BIGINT NULL,
  ADD COLUMN IF NOT EXISTS department_approver_source VARCHAR(32) NULL,
  ADD INDEX IF NOT EXISTS employee_retention_department_approver_employee_idx (department_approver_employee_id),
  ADD INDEX IF NOT EXISTS employee_retention_department_approver_source_idx (department_approver_source);

ALTER TABLE employee_retention_withdrawal_requests
  ADD COLUMN IF NOT EXISTS department_approver_employee_id BIGINT NULL,
  ADD COLUMN IF NOT EXISTS department_approver_source VARCHAR(32) NULL,
  ADD INDEX IF NOT EXISTS employee_retention_withdrawal_department_approver_employee_idx (department_approver_employee_id),
  ADD INDEX IF NOT EXISTS employee_retention_withdrawal_department_approver_source_idx (department_approver_source);

ALTER TABLE cash_advances
  ADD COLUMN IF NOT EXISTS department_approver_employee_id BIGINT NULL,
  ADD COLUMN IF NOT EXISTS department_approver_source VARCHAR(32) NULL,
  ADD COLUMN IF NOT EXISTS workflow_version VARCHAR(32) NULL,
  ADD INDEX IF NOT EXISTS cash_advances_department_approver_employee_idx (department_approver_employee_id),
  ADD INDEX IF NOT EXISTS cash_advances_department_approver_source_idx (department_approver_source),
  ADD INDEX IF NOT EXISTS cash_advances_workflow_version_idx (workflow_version);

SET SESSION sql_mode = @department_approver_previous_sql_mode;
