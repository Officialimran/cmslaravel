<?php

namespace Database\Seeders;

use App\Enums\AdminRole;
use App\Models\Admin;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * Creates the initial Super Admin account from `config/cms.php`.
 */
class SuperAdminSeeder extends Seeder
{
    public function run(): void
    {
        $email = config('cms.super_admin.email');

        if (Admin::withTrashed()->where('email', $email)->exists()) {
            $this->command?->info("Super Admin [{$email}] already exists, skipping.");

            return;
        }

        $password = config('cms.super_admin.password') ?: Str::password(16);

        $admin = Admin::create([
            'name' => config('cms.super_admin.name'),
            'email' => $email,
            'password' => $password,
            'is_active' => true,
        ]);

        $admin->forceFill(['email_verified_at' => now()])->save();
        $admin->assignRole(AdminRole::SuperAdmin->value);

        if (! config('cms.super_admin.password')) {
            $this->command?->warn("Super Admin created: {$email} / {$password}  (change this password immediately)");
        }
    }
}
