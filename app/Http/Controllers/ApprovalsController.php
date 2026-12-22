<?php

namespace App\Http\Controllers;

use App\Support\PendingWork;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * One place listing the work waiting on the signed-in user, limited to what
 * their permissions and branches allow them to act on.
 */
class ApprovalsController extends Controller
{
    public function __invoke(Request $request, PendingWork $pendingWork): View
    {
        $sections = $pendingWork->sections($request->user());
        $category = $request->query('category', 'all');
        $search = mb_strtolower(trim((string) $request->query('search', '')));

        $counts = [
            'attendance' => ($sections['attendance_submitted'] ?? collect())->count() + ($sections['attendance_entered'] ?? collect())->count(),
            'leaves' => ($sections['leaves'] ?? collect())->count(),
            'advances' => ($sections['advances'] ?? collect())->count(),
            'payroll' => ($sections['payroll'] ?? collect())->count(),
            'budgets' => ($sections['budgets'] ?? collect())->count(),
        ];
        $total = array_sum($counts);

        $filtered = $sections;
        if ($search !== '') {
            foreach ($filtered as $key => $rows) {
                $filtered[$key] = $rows->filter(function ($row) use ($key, $search): bool {
                    $haystack = match ($key) {
                        'attendance_submitted', 'attendance_entered' => ($row->branch_name ?? '').' '.($row->work_date ?? ''),
                        'leaves' => ($row->employee?->full_name ?? '').' '.($row->employee?->employee_code ?? '').' '.($row->leaveType?->name ?? '').' '.($row->branch?->name ?? ''),
                        'advances' => ($row->employee?->full_name ?? '').' '.($row->employee?->employee_code ?? '').' '.($row->branch?->name ?? ''),
                        'payroll' => ($row->branch?->name ?? '').' '.($row->period_starts_on?->format('F Y') ?? '').' '.($row->status ?? ''),
                        'budgets' => ($row->branch?->name ?? '').' '.($row->designation?->name ?? '').' '.($row->department?->name ?? ''),
                        default => '',
                    };

                    return str_contains(mb_strtolower($haystack), $search);
                })->values();
            }
        }

        $allowedCategories = ['all', 'attendance', 'leaves', 'advances', 'payroll', 'budgets'];
        if (! in_array($category, $allowedCategories, true)) {
            $category = 'all';
        }

        return view('approvals.index', [
            'sections' => $filtered,
            'rawSections' => $sections,
            'counts' => $counts,
            'total' => $total,
            'category' => $category,
            'search' => trim((string) $request->query('search', '')),
        ]);
    }

    public function print(Request $request, PendingWork $pendingWork): View
    {
        $view = $this->__invoke($request, $pendingWork);
        $data = $view->getData();

        return view('approvals.print', [
            ...$data,
            'appliedFilters' => array_filter([
                'Category' => ucfirst($data['category']),
                'Search' => $data['search'] ?: null,
            ]),
            'backUrl' => route('approvals.index', $request->only(['category', 'search'])),
        ]);
    }
}
