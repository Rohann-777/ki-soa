<?php

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Administrateur de la plateforme (aucune exploitation).
 */
class PlatformAdminSeeder extends Seeder
{
    public function run(): void
    {
        $admin = new User([
            'name' => 'Administrateur Ki\'soa',
            'email' => 'admin@kisoa.test',
            'password' => DatabaseSeeder::DEMO_PASSWORD,
            'phone' => '+261 20 22 000 00',
        ]);
        $admin->forceFill(['role' => UserRole::Admin, 'farm_id' => null, 'is_active' => true, 'email_verified_at' => now()])->save();
    }
}
