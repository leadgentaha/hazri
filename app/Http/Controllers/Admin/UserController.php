<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreUserRequest;
use App\Http\Requests\Admin\UpdateUserRolesRequest;
use App\Http\Requests\Admin\UpdateUserStatusRequest;
use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\User;
use App\Support\Toast;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class UserController extends Controller
{
    public function print(Request $request): View
    {
        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'role' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'in:active,inactive'],
            'branch_id' => ['nullable', 'integer'],
        ]);
        $search = trim($validated['search'] ?? '');
        $roleFilter = $validated['role'] ?? null;
        $statusFilter = $validated['status'] ?? null;
        $branchId = isset($validated['branch_id']) ? (int) $validated['branch_id'] : null;

        $users = User::query()
            ->with(['roles:id,name', 'branches:id,name'])
            ->when($search !== '', function (Builder $query) use ($search): void {
                $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search).'%';
                $query->where(fn (Builder $q) => $q->where('name', 'like', $like)->orWhere('email', 'like', $like));
            })
            ->when($roleFilter, fn (Builder $q, string $r) => $q->whereHas('roles', fn (Builder $rq) => $rq->where('name', $r)))
            ->when($statusFilter === 'active', fn (Builder $q) => $q->where('is_active', true))
            ->when($statusFilter === 'inactive', fn (Builder $q) => $q->where('is_active', false))
            ->when($branchId, fn (Builder $q, int $id) => $q->whereHas('branches', fn (Builder $bq) => $bq->where('branches.id', $id)))
            ->orderBy('name')
            ->limit(500)
            ->get();

        return view('admin.users.print', [
            'users' => $users,
            'appliedFilters' => array_filter([
                'Role' => $roleFilter,
                'Status' => $statusFilter ? ucfirst($statusFilter) : null,
                'Branch' => $branchId ? Branch::find($branchId)?->name : null,
                'Search' => $search ?: null,
            ]),
            'backUrl' => route('admin.users.index', $validated),
        ]);
    }

    public function index(Request $request): View
    {
        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'role' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'in:active,inactive'],
            'branch_id' => ['nullable', 'integer'],
        ]);
        $search = trim($validated['search'] ?? '');
        $roleFilter = $validated['role'] ?? null;
        $statusFilter = $validated['status'] ?? null;
        $branchId = isset($validated['branch_id']) ? (int) $validated['branch_id'] : null;

        $users = User::query()
            ->with(['roles.permissions:id,name', 'permissions:id,name', 'branches'])
            ->when($search !== '', function (Builder $query) use ($search): void {
                $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search).'%';
                $query->where(function (Builder $query) use ($like): void {
                    $query->where('name', 'like', $like)
                        ->orWhere('email', 'like', $like);
                });
            })
            ->when($roleFilter, fn (Builder $query, string $role) => $query->whereHas('roles', fn (Builder $r) => $r->where('name', $role)))
            ->when($statusFilter, fn (Builder $query, string $st) => $query->where('is_active', $st === 'active'))
            ->when($branchId, fn (Builder $query, int $id) => $query->whereHas('branches', fn (Builder $b) => $b->where('branches.id', $id)))
            ->orderBy('name')
            ->orderBy('id')
            ->paginate(20)
            ->withQueryString();

        $counts = [
            'total' => User::query()->count(),
            'active' => User::query()->where('is_active', true)->count(),
            'inactive' => User::query()->where('is_active', false)->count(),
            'super_admins' => User::query()->where('is_active', true)->whereHas('roles', fn (Builder $q) => $q->where('name', 'super-admin'))->count(),
        ];

        $roles = Role::query()->where('guard_name', 'web')->with('permissions:id,name')->orderBy('name')->get();

        return view('admin.users.index', [
            'users' => $users,
            'roles' => $roles,
            'permissionGroups' => $this->groupedPermissions(),
            'branches' => Branch::query()->where('is_active', true)->orderBy('name')->get(),
            'counts' => $counts,
            'filters' => [
                'search' => $search,
                'role' => $roleFilter,
                'status' => $statusFilter,
                'branch_id' => $branchId,
            ],
        ]);
    }

    public function create(): View
    {
        Gate::authorize('roles.manage');

        return view('admin.users.create', [
            'roles' => Role::query()->where('guard_name', 'web')->with('permissions:id,name')->orderBy('name')->get(),
            'permissionGroups' => $this->groupedPermissions(),
            'branches' => Branch::query()->where('is_active', true)->orderBy('name')->get(),
        ]);
    }

    public function store(StoreUserRequest $request): RedirectResponse
    {
        Gate::authorize('roles.manage');
        $data = $request->validated();
        $roles = Role::query()->where('guard_name', 'web')->whereKey($data['role_ids'] ?? [])->with('permissions')->get();
        $permissions = Permission::query()->where('guard_name', 'web')->whereKey($data['permission_ids'] ?? [])->get();
        $branchIds = collect($data['branch_ids'] ?? [])->map(fn ($id) => (int) $id)->unique()->sort()->values();
        $this->validateBranchScope($roles, $permissions, $branchIds->all());

        $manualPassword = ($data['password_mode'] ?? 'invite') === 'manual' && ! empty($data['password']);

        $user = DB::transaction(function () use ($data, $request, $roles, $permissions, $branchIds, $manualPassword): User {
            $user = User::query()->create([
                'name' => $data['name'],
                'email' => $data['email'],
                'password' => $manualPassword ? $data['password'] : Str::password(64),
                'is_active' => true,
            ]);
            $user->syncRoles($roles);
            $user->syncPermissions($permissions);
            $user->branches()->sync($branchIds);

            $this->recordAudit($request, 'user.created', $user, [
                'roles' => $roles->pluck('name')->sort()->values()->all(),
                'permissions' => $permissions->pluck('name')->sort()->values()->all(),
                'branch_ids' => $branchIds->all(),
                'password_mode' => $manualPassword ? 'manual' : 'invite',
            ]);

            return $user;
        });

        if ($manualPassword) {
            return redirect()->route('admin.users.index')
                ->with('status', 'User created with the specified password.')
                ->with('toast', Toast::success('User created', $user->name.' can sign in immediately.'));
        }

        $status = Password::sendResetLink(['email' => $user->email]);
        if ($status !== Password::RESET_LINK_SENT) {
            return back()->withErrors([
                'email' => 'The account was created, but its password setup email was not sent. Check mail settings and retry the password reset.',
            ]);
        }

        return redirect()->route('admin.users.index')
            ->with('status', 'User created. A password setup link was sent to their email address.')
            ->with('toast', Toast::success('User created', 'Password setup link sent to '.$user->email.'.'));
    }

    public function updateRoles(UpdateUserRolesRequest $request, User $user): RedirectResponse
    {
        abort_unless(! $user->is($request->user()), 422, 'You cannot change your own roles.');

        $roleIds = $request->validated('role_ids') ?? [];
        $permissionIds = $request->validated('permission_ids') ?? [];
        $roles = Role::query()->where('guard_name', 'web')->whereKey($roleIds)->with('permissions')->get();
        $permissions = Permission::query()->where('guard_name', 'web')->whereKey($permissionIds)->get();
        $newRoleNames = $roles->pluck('name')->sort()->values()->all();
        $newPermNames = $permissions->pluck('name')->sort()->values()->all();
        $branchIds = collect($request->validated('branch_ids') ?? [])->map(fn ($id) => (int) $id)->unique()->sort()->values();
        $this->validateBranchScope($roles, $permissions, $branchIds->all());

        $changed = DB::transaction(function () use ($request, $user, $roles, $permissions, $newRoleNames, $newPermNames, $branchIds): bool {
            $user->refresh();
            $oldRoleNames = $user->getRoleNames()->sort()->values()->all();
            $oldPermNames = $user->getDirectPermissions()->pluck('name')->sort()->values()->all();
            $oldBranchIds = $user->branches()->pluck('branches.id')->map(fn ($id) => (int) $id)->sort()->values();

            if ($oldRoleNames === $newRoleNames && $oldPermNames === $newPermNames && $oldBranchIds->all() === $branchIds->all()) {
                return false;
            }

            if (
                $user->is_active
                && in_array('super-admin', $oldRoleNames, true)
                && ! in_array('super-admin', $newRoleNames, true)
            ) {
                abort_unless($this->activeSuperAdminCount() > 1, 422, 'The last active super administrator cannot be removed.');
            }

            $user->syncRoles($roles);
            $user->syncPermissions($permissions);
            $user->branches()->sync($branchIds);

            $this->recordAudit($request, 'user.roles.updated', $user, [
                'before' => $oldRoleNames,
                'after' => $newRoleNames,
                'permissions_before' => $oldPermNames,
                'permissions_after' => $newPermNames,
                'branch_ids_before' => $oldBranchIds->all(),
                'branch_ids_after' => $branchIds->all(),
            ]);

            return true;
        });

        return back()->with('status', $changed ? 'User roles updated.' : 'User roles are unchanged.')
            ->with('toast', $changed ? Toast::success('Access updated', $user->name.' roles, permissions and branches saved.') : Toast::info('No changes made'));
    }

    public function updateStatus(UpdateUserStatusRequest $request, User $user): RedirectResponse
    {
        $isActive = (bool) $request->validated('is_active');
        abort_unless(! $user->is($request->user()) || $isActive, 422, 'You cannot deactivate your own account.');

        $changed = DB::transaction(function () use ($request, $user, $isActive): bool {
            $user->refresh();
            $wasActive = $user->is_active;

            if ($wasActive === $isActive) {
                return false;
            }

            if (
                $wasActive
                && ! $isActive
                && $user->hasRole('super-admin')
            ) {
                abort_unless($this->activeSuperAdminCount() > 1, 422, 'The last active super administrator cannot be deactivated.');
            }

            $user->update(['is_active' => $isActive]);

            if ($wasActive && ! $isActive) {
                Password::broker()->deleteToken($user);
            }

            $this->recordAudit(
                $request,
                $isActive ? 'user.activated' : 'user.deactivated',
                $user,
                ['before' => $wasActive, 'after' => $isActive],
            );

            return true;
        });

        if (! $changed) {
            return back()->with('status', 'User status is unchanged.');
        }

        $msg = $isActive ? 'User activated.' : 'User deactivated.';

        return back()->with('status', $msg)->with('toast', Toast::info($msg, $user->name));
    }

    private function activeSuperAdminCount(): int
    {
        return User::query()
            ->where('is_active', true)
            ->whereHas('roles', fn (Builder $query) => $query
                ->where('name', 'super-admin')
                ->where('guard_name', 'web'))
            ->lockForUpdate()
            ->count();
    }

    /**
     * @param  Collection<int, Role>  $roles
     * @param  Collection<int, Permission>  $permissions
     * @param  list<int>  $branchIds
     */
    private function validateBranchScope(Collection $roles, Collection $permissions, array $branchIds): void
    {
        $hasGlobalRole = $roles->contains(fn (Role $role): bool => in_array($role->name, ['super-admin', 'hr-admin'], true));
        $hasEmployeeAccess = $roles->contains(fn (Role $role): bool => $role->hasPermissionTo('employees.view'))
            || $permissions->contains(fn (Permission $perm): bool => $perm->name === 'employees.view');

        if ($hasEmployeeAccess && ! $hasGlobalRole && $branchIds === []) {
            throw ValidationException::withMessages([
                'branch_ids' => 'Assign at least one branch to users who access employee records.',
            ]);
        }
    }

    /**
     * @return Collection<string, Collection<int, Permission>>
     */
    private function groupedPermissions(): Collection
    {
        $groupLabels = [
            'dashboard' => 'Dashboard',
            'attendance' => 'Attendance',
            'shifts' => 'Shifts',
            'leaves' => 'Leave requests',
            'advances' => 'Advances',
            'employees' => 'Employees',
            'hiring' => 'Hiring',
            'hiring-budget' => 'Hiring budgets',
            'letters' => 'HR letters',
            'payroll' => 'Payroll',
            'organization' => 'Organization',
            'users' => 'User management',
            'roles' => 'Roles & permissions',
            'audit' => 'Audit log',
            'settings' => 'System settings',
        ];

        return Permission::query()
            ->where('guard_name', 'web')
            ->orderBy('name')
            ->get(['id', 'name'])
            ->groupBy(function (Permission $permission) use ($groupLabels): string {
                $prefix = explode('.', $permission->name)[0];

                return $groupLabels[$prefix] ?? ucfirst($prefix);
            });
    }

    /**
     * @param  array<string, mixed>  $properties
     */
    private function recordAudit(Request $request, string $event, User $subject, array $properties): void
    {
        AuditLog::query()->create([
            'actor_id' => $request->user()->id,
            'event' => $event,
            'subject_type' => User::class,
            'subject_id' => $subject->id,
            'properties' => $properties,
            'ip_address' => $request->ip(),
            'created_at' => now(),
        ]);
    }
}
