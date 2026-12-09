<?php

namespace App\Console\Commands;

use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Spatie\Permission\Models\Role;

class CreateUser extends Command
{
    protected $signature = 'hazri:user {--name=} {--email=} {--role=}';

    protected $description = 'Create a Hazri user with an assigned role';

    public function handle(): int
    {
        if (! Schema::hasTable('users') || ! Schema::hasTable('roles')) {
            $this->error('Run database migrations and seed roles before creating a user.');

            return self::FAILURE;
        }

        $name = trim((string) ($this->option('name') ?: $this->ask('Full name')));
        $email = Str::lower(trim((string) ($this->option('email') ?: $this->ask('Email address'))));
        $identity = Validator::make(
            ['name' => $name, 'email' => $email],
            [
                'name' => ['required', 'string', 'max:255'],
                'email' => ['required', 'email', 'max:254', 'unique:users,email'],
            ]
        );

        if ($identity->fails()) {
            foreach ($identity->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        $roles = Role::query()->where('guard_name', 'web')->orderBy('name')->get();
        if ($roles->isEmpty()) {
            $this->error('No web roles exist. Run the database seeders first.');

            return self::FAILURE;
        }

        $roleName = (string) ($this->option('role') ?: $this->choice('Role', $roles->pluck('name')->all()));
        $role = Role::query()->where('guard_name', 'web')->where('name', $roleName)->with('permissions')->first();
        if (! $role) {
            $this->error('Select a role that exists in the web guard.');

            return self::FAILURE;
        }

        $branchIds = [];
        $hasGlobalRole = in_array($role->name, ['super-admin', 'hr-admin'], true);
        if ($role->hasPermissionTo('employees.view') && ! $hasGlobalRole) {
            if (! Schema::hasTable('branches')) {
                $this->error('Run all database migrations before assigning branch access.');

                return self::FAILURE;
            }

            $branches = Branch::query()->where('is_active', true)->orderBy('name')->get();
            if ($branches->isEmpty()) {
                $this->error('Create an active branch before creating a user with employee access.');

                return self::FAILURE;
            }

            $labels = $branches->mapWithKeys(
                fn (Branch $branch): array => ["{$branch->code} — {$branch->name}" => $branch->id]
            );
            $selectedLabels = $this->choice(
                'Assign access to which branches?',
                $labels->keys()->all(),
                null,
                null,
                true
            );
            $branchIds = $labels->only($selectedLabels)->values()->all();

            if ($branchIds === []) {
                $this->error('Select at least one branch for this role.');

                return self::FAILURE;
            }
        }

        $password = $this->secret('Password (minimum 12 characters)');
        $confirmation = $this->secret('Confirm password');
        $passwordValidation = Validator::make(
            ['password' => $password, 'password_confirmation' => $confirmation],
            ['password' => ['required', 'string', 'confirmed', Password::min(12)]]
        );

        if ($passwordValidation->fails()) {
            foreach ($passwordValidation->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        DB::transaction(function () use ($name, $email, $password, $role, $branchIds): void {
            $user = User::query()->create([
                'name' => $name,
                'email' => $email,
                'password' => $password,
                'is_active' => true,
            ]);
            $user->assignRole($role);
            $user->branches()->sync($branchIds);

            AuditLog::query()->create([
                'event' => 'user.created',
                'subject_type' => User::class,
                'subject_id' => $user->id,
                'properties' => [
                    'roles' => [$role->name],
                    'branch_ids' => $branchIds,
                    'created_via' => 'artisan',
                ],
                'created_at' => now(),
            ]);
        });

        $this->info('User created. The password was not displayed or emailed.');

        return self::SUCCESS;
    }
}
