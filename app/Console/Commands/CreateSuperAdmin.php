<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Spatie\Permission\Models\Role;

class CreateSuperAdmin extends Command
{
    protected $signature = 'hazri:admin {--name=} {--email=}';

    protected $description = 'Create the first Hazri super administrator';

    public function handle(): int
    {
        if (! Schema::hasTable('roles') || ! Schema::hasTable('users')) {
            $this->error('Run database migrations and seed roles before creating an administrator.');

            return self::FAILURE;
        }

        if (! Role::where('name', 'super-admin')->where('guard_name', 'web')->exists()) {
            $this->error('Run database seeders before creating an administrator.');

            return self::FAILURE;
        }

        if (User::role('super-admin')->exists()) {
            $this->error('A super administrator already exists.');

            return self::FAILURE;
        }

        $name = trim((string) ($this->option('name') ?: $this->ask('Full name')));
        $email = Str::lower(trim((string) ($this->option('email') ?: $this->ask('Email address'))));

        $identity = Validator::make(
            ['name' => $name, 'email' => $email],
            ['name' => ['required', 'string', 'max:255'], 'email' => ['required', 'email', 'max:254', 'unique:users,email']]
        );

        if ($identity->fails()) {
            foreach ($identity->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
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

        DB::transaction(function () use ($name, $email, $password): void {
            $user = User::create([
                'name' => $name,
                'email' => $email,
                'password' => $password,
                'is_active' => true,
            ]);

            $user->assignRole('super-admin');
        });

        $this->info('Super administrator created.');

        return self::SUCCESS;
    }
}
