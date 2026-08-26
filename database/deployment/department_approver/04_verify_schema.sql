SELECT TABLE_NAME, COLUMN_NAME, IS_NULLABLE, DATA_TYPE
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA = DATABASE()
  AND ((TABLE_NAME = 'comoffice' AND COLUMN_NAME IN ('headid', 'department_head_employee_id', 'substitute_head_employee_id'))
    OR (TABLE_NAME IN ('leavefile', 'obtime', 'ovtimereq') AND COLUMN_NAME = 'department_approver_source')
    OR (TABLE_NAME = 'travel_passes' AND COLUMN_NAME IN ('operations_manager_employee_id', 'department_approver_employee_id', 'department_approver_source'))
    OR (TABLE_NAME IN ('employee_retention_requests', 'employee_retention_withdrawal_requests') AND COLUMN_NAME IN ('department_approver_employee_id', 'department_approver_source'))
    OR (TABLE_NAME = 'cash_advances' AND COLUMN_NAME IN ('department_approver_employee_id', 'department_approver_source', 'workflow_version')));

SHOW INDEX FROM comoffice
WHERE Key_name IN ('comoffice_department_head_employee_idx', 'comoffice_substitute_head_employee_idx');
