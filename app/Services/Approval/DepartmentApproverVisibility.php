<?php

declare(strict_types=1);

namespace App\Services\Approval;

use App\Models\EmployeeModel;
use Illuminate\Database\Eloquent\Builder;
use InvalidArgumentException;

/**
 * Shares assignment-routed filings with every primary and backup approver
 * configured for the employee's branch and department on the routing date.
 */
final class DepartmentApproverVisibility
{
    /**
     * @param list<string> $ownerColumns Existing workflow owner columns retained for legacy filings.
     */
    public static function constrain(
        Builder $query,
        EmployeeModel $approver,
        string $filingEmployeeIdColumn,
        string $filingEmployeeKey,
        string $routingDateExpression,
        array $ownerColumns = [],
    ): Builder {
        $table = $query->getModel()->getTable();
        self::assertIdentifier($table);
        self::assertIdentifier($filingEmployeeIdColumn);
        self::assertIdentifier($filingEmployeeKey);
        foreach ($ownerColumns as $column) {
            self::assertIdentifier($column);
        }

        // The date expression is supplied only by application code (never request input).
        if (! preg_match('/^[A-Za-z0-9_()., ]+$/', $routingDateExpression)) {
            throw new InvalidArgumentException('Invalid routing date expression.');
        }

        return $query->where(function (Builder $visible) use (
            $approver,
            $table,
            $filingEmployeeIdColumn,
            $filingEmployeeKey,
            $routingDateExpression,
            $ownerColumns,
        ): void {
            foreach ($ownerColumns as $index => $ownerColumn) {
                $method = $index === 0 ? 'where' : 'orWhere';
                $visible->{$method}($table.'.'.$ownerColumn, (int) $approver->id);
            }

            $method = $ownerColumns === [] ? 'whereExists' : 'orWhereExists';
            $visible->{$method}(function ($assignment) use (
                $approver,
                $table,
                $filingEmployeeIdColumn,
                $filingEmployeeKey,
                $routingDateExpression,
            ): void {
                $assignment->selectRaw('1')
                    ->from('employee as filing_employee')
                    ->join('department_approver_assignments as daa', function ($join): void {
                        $join->on('daa.branch_id', '=', 'filing_employee.branch')
                            ->on('daa.department_id', '=', 'filing_employee.dept');
                    })
                    ->whereColumn('filing_employee.'.$filingEmployeeKey, $table.'.'.$filingEmployeeIdColumn)
                    ->where('daa.approver_employee_id', (int) $approver->id)
                    ->whereNull('daa.deactivated_at')
                    ->whereRaw('DATE(daa.effective_from) <= DATE('.$routingDateExpression.')')
                    ->where(function ($effective) use ($routingDateExpression): void {
                        $effective->whereNull('daa.effective_to')
                            ->orWhereRaw('DATE(daa.effective_to) >= DATE('.$routingDateExpression.')');
                    });
            });
        });
    }

    private static function assertIdentifier(string $identifier): void
    {
        if (! preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $identifier)) {
            throw new InvalidArgumentException('Invalid SQL identifier.');
        }
    }
}
