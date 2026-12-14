<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\BranchHoliday;
use App\Models\EmployeeLeaveRequest;
use Carbon\CarbonImmutable;
use Carbon\CarbonPeriod;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\View\View;

class LeaveCalendarController extends Controller
{
    public function __invoke(Request $request): View
    {
        $filters = $request->validate([
            'month' => ['nullable', 'date_format:Y-m'],
            'branch_id' => ['nullable', 'integer'],
        ]);
        $user = $request->user();
        $branchIds = $user->visibleBranchIds();
        if (isset($filters['branch_id'])) {
            abort_unless(in_array((int) $filters['branch_id'], $branchIds, true), 404);
            $branchIds = [(int) $filters['branch_id']];
        }

        $month = CarbonImmutable::createFromFormat('!Y-m', $filters['month'] ?? today()->format('Y-m'));
        $start = $month->startOfMonth();
        $end = $month->endOfMonth();

        $leaves = EmployeeLeaveRequest::query()->whereIn('branch_id', $branchIds)
            ->whereIn('status', ['approved', 'pending'])
            ->whereDate('starts_on', '<=', $end->toDateString())
            ->whereDate('ends_on', '>=', $start->toDateString())
            ->whereHas('employee', fn (Builder $query) => $query->visibleTo($user))
            ->with(['employee:id,employee_code,full_name', 'leaveType:id,name', 'branch:id,name'])
            ->orderBy('starts_on')->get();

        $holidays = BranchHoliday::query()->whereIn('branch_id', $branchIds)
            ->where('is_active', true)
            ->whereBetween('holiday_date', [$start->toDateString(), $end->toDateString()])
            ->with('branch:id,name')->orderBy('holiday_date')->get();

        $days = [];
        foreach (CarbonPeriod::create($start, $end) as $day) {
            $date = $day->toDateString();
            $days[$date] = [
                'date' => CarbonImmutable::parse($date),
                'leaves' => $leaves->filter(fn ($leave) => $leave->starts_on->toDateString() <= $date && $leave->ends_on->toDateString() >= $date)->values(),
                'holidays' => $holidays->filter(fn ($holiday) => $holiday->holiday_date->toDateString() === $date)->values(),
            ];
        }

        return view('people-operations.calendar', [
            'month' => $start,
            'days' => $days,
            'leaves' => $leaves,
            'branches' => Branch::query()->whereIn('id', $user->visibleBranchIds())->orderBy('name')->get(['id', 'name']),
            'selectedBranch' => $filters['branch_id'] ?? null,
        ]);
    }
}
