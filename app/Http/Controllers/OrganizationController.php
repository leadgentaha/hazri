<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreBranchRequest;
use App\Http\Requests\StoreDepartmentRequest;
use App\Http\Requests\StoreDesignationRequest;
use App\Http\Requests\UpdateBranchRequest;
use App\Http\Requests\UpdateDepartmentRequest;
use App\Http\Requests\UpdateDesignationRequest;
use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\Department;
use App\Models\Designation;
use App\Support\Toast;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class OrganizationController extends Controller
{
    public function print(Request $request): View
    {
        $branches = Branch::query()->withCount(['departments', 'employees'])->orderBy('name')->get();
        $departments = Department::query()->with('branch:id,name,code')->withCount('employees')->orderBy('name')->get();
        $designations = Designation::query()->withCount('employees')->orderBy('name')->get();

        return view('organization.print', [
            'branches' => $branches,
            'departments' => $departments,
            'designations' => $designations,
            'appliedFilters' => ['Scope' => 'All branches, departments & designations'],
            'backUrl' => route('organization.index'),
        ]);
    }

    public function index(Request $request): View
    {
        $tab = in_array($request->query('tab'), ['all', 'branches', 'departments', 'designations'], true)
            ? $request->query('tab')
            : 'all';
        $search = trim((string) $request->query('search', ''));
        $state = in_array($request->query('state'), ['active', 'inactive'], true) ? $request->query('state') : null;
        $branchId = $request->filled('branch_id') ? $request->integer('branch_id') : null;
        $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search).'%';

        $branches = Branch::query()
            ->withCount(['departments', 'employees'])
            ->when(in_array($tab, ['all', 'branches'], true) && $search !== '', fn (Builder $q) => $q->where(fn (Builder $i) => $i->where('name', 'like', $like)->orWhere('code', 'like', $like)))
            ->when(in_array($tab, ['all', 'branches'], true) && $state, fn (Builder $q) => $q->where('is_active', $state === 'active'))
            ->orderBy('name')
            ->paginate(20, ['*'], 'branches')
            ->withQueryString();

        $departments = Department::query()
            ->with('branch:id,name,code')
            ->withCount('employees')
            ->when(in_array($tab, ['all', 'departments'], true) && $search !== '', fn (Builder $q) => $q->where('name', 'like', $like))
            ->when(in_array($tab, ['all', 'departments'], true) && $state, fn (Builder $q) => $q->where('is_active', $state === 'active'))
            ->when(in_array($tab, ['all', 'departments'], true) && $branchId, fn (Builder $q) => $q->where('branch_id', $branchId))
            ->orderBy('name')
            ->paginate(20, ['*'], 'departments')
            ->withQueryString();

        $designations = Designation::query()
            ->withCount('employees')
            ->when(in_array($tab, ['all', 'designations'], true) && $search !== '', fn (Builder $q) => $q->where('name', 'like', $like))
            ->when(in_array($tab, ['all', 'designations'], true) && $state, fn (Builder $q) => $q->where('is_active', $state === 'active'))
            ->orderBy('name')
            ->paginate(20, ['*'], 'designations')
            ->withQueryString();

        return view('organization.index', [
            'tab' => $tab,
            'search' => $search,
            'state' => $state,
            'branchId' => $branchId,
            'branches' => $branches,
            'activeBranches' => Branch::query()->where('is_active', true)->orderBy('name')->get(),
            'departments' => $departments,
            'designations' => $designations,
            'counts' => [
                'branches' => Branch::query()->count(),
                'departments' => Department::query()->count(),
                'designations' => Designation::query()->count(),
            ],
        ]);
    }

    public function storeBranch(StoreBranchRequest $request): RedirectResponse
    {
        $branch = Branch::query()->create($request->validated());
        $this->recordAudit($request, 'branch.created', $branch, ['code' => $branch->code]);

        return redirect()->route('organization.index', ['tab' => 'branches'])
            ->with('status', 'Branch created.')
            ->with('toast', Toast::success('Branch created', $branch->name.' ('.$branch->code.') added.'));
    }

    public function updateBranch(UpdateBranchRequest $request, Branch $branch): RedirectResponse
    {
        $data = $request->validated();

        DB::transaction(function () use ($request, $branch, $data): void {
            $branch->fill($data);
            $changedFields = array_keys($branch->getDirty());
            $branch->save();

            if ($changedFields !== []) {
                $this->recordAudit($request, 'branch.updated', $branch, ['fields' => $changedFields]);
            }
        });

        return back()->with('status', 'Branch updated.')
            ->with('toast', Toast::success('Branch updated', $branch->name));
    }

    public function storeDepartment(StoreDepartmentRequest $request): RedirectResponse
    {
        $department = Department::query()->create($request->validated());
        $this->recordAudit($request, 'department.created', $department, ['branch_id' => $department->branch_id]);

        return redirect()->route('organization.index', ['tab' => 'departments'])
            ->with('status', 'Department created.')
            ->with('toast', Toast::success('Department created', $department->name.' added.'));
    }

    public function updateDepartment(UpdateDepartmentRequest $request, Department $department): RedirectResponse
    {
        $data = $request->validated();

        DB::transaction(function () use ($request, $department, $data): void {
            $department->fill($data);
            $changedFields = array_keys($department->getDirty());
            $department->save();

            if ($changedFields !== []) {
                $this->recordAudit($request, 'department.updated', $department, ['fields' => $changedFields]);
            }
        });

        return back()->with('status', 'Department updated.')
            ->with('toast', Toast::success('Department updated', $department->name));
    }

    public function storeDesignation(StoreDesignationRequest $request): RedirectResponse
    {
        $designation = Designation::query()->create($request->validated());
        $this->recordAudit($request, 'designation.created', $designation);

        return redirect()->route('organization.index', ['tab' => 'designations'])
            ->with('status', 'Designation created.')
            ->with('toast', Toast::success('Designation created', $designation->name.' added.'));
    }

    public function updateDesignation(UpdateDesignationRequest $request, Designation $designation): RedirectResponse
    {
        $data = $request->validated();

        DB::transaction(function () use ($request, $designation, $data): void {
            $designation->fill($data);
            $changedFields = array_keys($designation->getDirty());
            $designation->save();

            if ($changedFields !== []) {
                $this->recordAudit($request, 'designation.updated', $designation, ['fields' => $changedFields]);
            }
        });

        return back()->with('status', 'Designation updated.')
            ->with('toast', Toast::success('Designation updated', $designation->name));
    }

    public function updateBranchStatus(Request $request, Branch $branch): RedirectResponse
    {
        return $this->setActiveStatus($request, $branch, 'branch.status_changed', 'Branch');
    }

    public function updateDepartmentStatus(Request $request, Department $department): RedirectResponse
    {
        return $this->setActiveStatus($request, $department, 'department.status_changed', 'Department');
    }

    public function updateDesignationStatus(Request $request, Designation $designation): RedirectResponse
    {
        return $this->setActiveStatus($request, $designation, 'designation.status_changed', 'Designation');
    }

    private function setActiveStatus(
        Request $request,
        Branch|Department|Designation $subject,
        string $event,
        string $label,
    ): RedirectResponse {
        $data = $request->validate(['is_active' => ['required', 'boolean']]);
        $isActive = (bool) $data['is_active'];

        if ($subject->is_active === $isActive) {
            return back()->with('status', "{$label} status unchanged.");
        }

        DB::transaction(function () use ($request, $subject, $event, $isActive): void {
            $subject->update(['is_active' => $isActive]);
            $this->recordAudit($request, $event, $subject, ['is_active' => $isActive]);
        });

        $msg = "{$label} ".($isActive ? 'activated.' : 'deactivated.');

        return back()->with('status', $msg)->with('toast', Toast::info($msg));
    }

    /**
     * @param  array<string, mixed>  $properties
     */
    private function recordAudit(Request $request, string $event, Branch|Department|Designation $subject, array $properties = []): void
    {
        AuditLog::query()->create([
            'actor_id' => $request->user()->id,
            'event' => $event,
            'subject_type' => $subject::class,
            'subject_id' => $subject->id,
            'properties' => $properties,
            'ip_address' => $request->ip(),
            'created_at' => now(),
        ]);
    }
}
