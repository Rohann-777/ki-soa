<?php

namespace Database\Seeders\Concerns;

use App\Enums\UserRole;
use App\Models\Farm;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;

trait CreatesFarmStaff
{
    private function staff(Farm $farm, UserRole $role, string $name, string $email, string $phone): User
    {
        $user = new User([
            'name' => $name,
            'email' => $email,
            'password' => DatabaseSeeder::DEMO_PASSWORD,
            'phone' => $phone,   // chiffré en base (cast encrypted)
        ]);
        $user->forceFill(['role' => $role, 'farm_id' => $farm->id, 'is_active' => true, 'email_verified_at' => now()])->save();

        return $user;
    }
}
