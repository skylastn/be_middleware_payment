<?php

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Model\Entity\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

class AdminSeeder extends Seeder
{
    public function run(): void
    {
        $password = config('backoffice.seed.password');

        // No default password: a seeded admin with a known password is a
        // straightforward way to lose the deployment.
        if (! is_string($password) || $password === '') {
            throw new RuntimeException(
                'ADMIN_PASSWORD is not set. Set a strong password in .env before seeding the admin account.'
            );
        }

        User::updateOrCreate(
            ['email' => config('backoffice.seed.email')],
            [
                'name' => config('backoffice.seed.name'),
                'password' => Hash::make($password),
                'role' => UserRole::ADMIN,
                'access_role_id' => null,
            ],
        );
    }
}
