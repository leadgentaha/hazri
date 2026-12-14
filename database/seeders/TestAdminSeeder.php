<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use RuntimeException;
use Spatie\Permission\Models\Role;

/**
 * One fixed super-admin login for testing, so a shared copy of the project
 * works right after `php artisan migrate --seed`. Never created in production.
 */
class TestAdminSeeder extends Seeder
{
    public const EMAIL = 'admin@hazri.test';

    public const PASSWORD = 'Hazri@12345';

    public function run(): void
    {
        if (app()->environment('production')) {
            throw new RuntimeException('The test admin must never be created in production.');
        }

        if (! Role::query()->where('name', 'super-admin')->exists()) {
            $this->call(RolePermissionSeeder::class);
        }

        $admin = User::query()->updateOrCreate(
            ['email' => self::EMAIL],
            ['name' => 'Test Admin', 'password' => Hash::make(self::PASSWORD), 'is_active' => true],
        );
        $admin->syncRoles(['super-admin']);

        $this->command?->info('Test super-admin: '.self::EMAIL.' / '.self::PASSWORD);
    }
}
