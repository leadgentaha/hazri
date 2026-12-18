<?php

namespace App\Support;

use App\Models\AttendanceRecord;
use App\Models\EmployeeAdvance;
use App\Models\EmployeeLeaveRequest;
use App\Models\HiringBudget;
use App\Models\PayrollRun;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * One place listing the work waiting on the signed-in user, limited to what
 * their permissions and branches allow them to act on.
 */
class PendingWork
{
    private const LIMIT = 25;

    /** @var array<string, array<string, mixed>> */
    private array $memo = [];

    /**
     * @param  list<int>|null  $branchScope
     * @return array<string, Collection<int, mixed>>
     */
    public function sections(User $user, ?array $branchScope = null): array
    {
        $key = $this->memoKey($user).($branchScope !== null ? ':'.implode(',', $branchScope) : '');
        if (isset($this->memo[$key])) {
            return $this->memo[$key];
        }
        $sections = $this->build($user, $branchScope);
        if ($branchScope === null) {
            Cache::put("pending-work:{$user->id}", collect($sections)->sum(fn ($rows) => $rows->count()), 60);
        }

        return $this->memo[$key] = $sections;
    }

    /**
     * @param  list<int>|null  $branchScope
     * @return array<string, Collection<int, mixed>>
     */
    private function build(User $user, ?array $branchScope = null): array
    {
        $branchIds = $branchScope !== null
            ? array_values(array_intersect($user->visibleBranchIds(), $branchScope))
            : $user->visibleBranchIds();
        $sections = [];

        foreach (['submitted' => 'attendance.review', 'entered' => 'attendance.submit'] as $state => $permission) {
            if ($user->can($permission)) {
                $sections['attendance_'.$state] = AttendanceRecord::query()
                    ->join('employees', 'employees.id', '=', 'attendance_records.employee_id')
                    ->join('branches', 'branches.id', '=', 'employees.branch_id')
                    ->whereIn('employees.branch_id', $branchIds)
                    ->where('attendance_records.workflow_state', $state)
                    ->select('attendance_records.work_date', 'employees.branch_id', 'branches.name as branch_name', DB::raw('COUNT(attendance_records.id) as total'))
                    ->groupBy('attendance_records.work_date', 'employees.branch_id', 'branches.name')
                    ->orderBy('attendance_records.work_date')
                    ->limit(self::LIMIT)->get();
            }
        }

        if ($user->can('leaves.approve')) {
            $sections['leaves'] = EmployeeLeaveRequest::query()->whereIn('branch_id', $branchIds)
                ->where('status', 'pending')
                ->whereHas('employee', fn (Builder $query) => $query->visibleTo($user))
                ->with(['employee:id,employee_code,full_name', 'leaveType:id,name', 'branch:id,name'])
                ->orderBy('starts_on')->limit(self::LIMIT)->get();
        }

        if ($user->can('advances.approve')) {
            $sections['advances'] = EmployeeAdvance::query()->whereIn('branch_id', $branchIds)
                ->where('status', 'pending')
                ->whereHas('employee', fn (Builder $query) => $query->visibleTo($user))
                ->with(['employee:id,employee_code,full_name', 'branch:id,name'])
                ->orderBy('created_at')->limit(self::LIMIT)->get();
        }

        if ($user->can('payroll.view') && $user->can('employees.salary.view')) {
            $sections['payroll'] = PayrollRun::query()->whereIn('branch_id', $branchIds)
                ->where(function (Builder $query) use ($user): void {
                    if ($user->can('payroll.review')) {
                        $query->orWhere(fn (Builder $q) => $q->where('status', 'draft')
                            ->where('created_by', '!=', $user->id)->whereHas('items'));
                    }
                    if ($user->can('payroll.approve')) {
                        $query->orWhere(fn (Builder $q) => $q->where('status', 'reviewed')
                            ->where('created_by', '!=', $user->id)->where('reviewed_by', '!=', $user->id));
                    }
                    if ($user->can('payroll.finalize')) {
                        $query->orWhere(fn (Builder $q) => $q->where('status', 'approved')->where('approved_by', '!=', $user->id));
                    }
                    if ($user->can('payroll.mark-paid')) {
                        $query->orWhere('status', 'finalized');
                    }
                    $query->orWhereRaw('1 = 0');
                })
                ->with('branch:id,name')->withCount('items')
                ->orderBy('period_starts_on')->limit(self::LIMIT)->get();
        }

        if ($user->can('hiring-budget.approve')) {
            $sections['budgets'] = HiringBudget::query()->whereIn('branch_id', $branchIds)
                ->where('status', 'pending')
                ->with(['branch:id,name', 'department:id,name', 'designation:id,name'])
                ->orderBy('period_starts_on')->limit(self::LIMIT)->get();
        }

        return $sections;
    }

    /**
     * Number of waiting items for the navigation badge, cached briefly so the
     * badge costs nothing on most page loads.
     */
    public function count(User $user): int
    {
        if (isset($this->memo[$this->memoKey($user)])) {
            return collect($this->memo[$this->memoKey($user)])->sum(fn ($rows) => $rows->count());
        }

        return Cache::remember("pending-work:{$user->id}", 60, fn (): int => collect($this->sections($user))->sum(fn ($rows) => $rows->count()));
    }

    /** Results are reused only within one request. */
    private function memoKey(User $user): string
    {
        return $user->id.':'.spl_object_id(request());
    }

    public static function forget(User $user): void
    {
        Cache::forget("pending-work:{$user->id}");
    }
}
