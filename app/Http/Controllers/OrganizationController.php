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
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class OrganizationController extends Controller
{
    public function index(): View
    {
        return view('organization.index', [
            'branches' => Branch::query()->withCount('departments')->orderBy('name')->paginate(20, ['*'], 'branches'),
            'activeBranches' => Branch::query()->where('is_active', true)->orderBy('name')->get(),
            'departments' => Department::query()->with('branch')->orderBy('name')->paginate(20, ['*'], 'departments'),
            'designations' => Designation::query()->withCount('employees')->orderBy('name')->paginate(20, ['*'], 'designations'),
        ]);
    }

    public function storeBranch(StoreBranchRequest $request): RedirectResponse
    {
        $branch = Branch::query()->create($request->validated());
        $this->recordAudit($request, 'branch.created', $branch, ['code' => $branch->code]);

        return back()->with('status', 'Branch created.');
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

        return back()->with('status', 'Branch updated.');
    }

    public function storeDepartment(StoreDepartmentRequest $request): RedirectResponse
    {
        $department = Department::query()->create($request->validated());
        $this->recordAudit($request, 'department.created', $department, ['branch_id' => $department->branch_id]);

        return back()->with('status', 'Department created.');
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

        return back()->with('status', 'Department updated.');
    }

    public function storeDesignation(StoreDesignationRequest $request): RedirectResponse
    {
        $designation = Designation::query()->create($request->validated());
        $this->recordAudit($request, 'designation.created', $designation);

        return back()->with('status', 'Designation created.');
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

        return back()->with('status', 'Designation updated.');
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

        return back()->with('status', "{$label} ".($isActive ? 'activated.' : 'deactivated.'));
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
