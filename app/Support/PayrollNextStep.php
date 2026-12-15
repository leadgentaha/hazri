<?php

namespace App\Support;

use App\Models\PayrollRun;
use App\Models\User;

/**
 * What happens next on a payroll period, from the point of view of one user.
 * Mirrors the separation-of-duties checks in PayrollController::transition.
 */
final class PayrollNextStep
{
    /**
     * @return array{label: string, actionable: bool}
     *                                                actionable is true when this user can take the step now.
     */
    public static function for(PayrollRun $run, User $user): array
    {
        $canSee = $user->can('employees.salary.view');
        $me = (int) $user->id;
        $items = (int) ($run->items_count ?? 0);
        $uncalculated = (int) ($run->uncalculated_count ?? 0);

        return match ($run->status) {
            'draft' => match (true) {
                $items === 0 => ['label' => 'Add employees', 'actionable' => $canSee && $user->can('payroll.create')],
                $uncalculated > 0 => ['label' => $uncalculated === 1 ? 'Calculate 1 employee' : "Calculate {$uncalculated} employees", 'actionable' => $canSee && $user->can('payroll.create')],
                $canSee && $user->can('payroll.review') && (int) $run->created_by !== $me => ['label' => 'Review', 'actionable' => true],
                default => ['label' => 'Waiting for review', 'actionable' => false],
            },
            'reviewed' => $canSee && $user->can('payroll.approve') && ! in_array($me, [(int) $run->created_by, (int) $run->reviewed_by], true)
                ? ['label' => 'Approve', 'actionable' => true]
                : ['label' => 'Waiting for approval', 'actionable' => false],
            'approved' => $canSee && $user->can('payroll.finalize') && (int) $run->approved_by !== $me
                ? ['label' => 'Finalize', 'actionable' => true]
                : ['label' => 'Waiting for finalization', 'actionable' => false],
            'finalized' => $canSee && $user->can('payroll.mark-paid')
                ? ['label' => 'Mark paid', 'actionable' => true]
                : ['label' => 'Waiting for payment', 'actionable' => false],
            default => ['label' => 'Complete', 'actionable' => false],
        };
    }
}
