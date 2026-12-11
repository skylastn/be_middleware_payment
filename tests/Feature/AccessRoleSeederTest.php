<?php

namespace Tests\Feature;

use App\Model\Entity\AccessRole;
use App\Model\Entity\AccessRolePermission;
use Database\Seeders\AccessRoleSeeder;
use Tests\Support\PaymentTestCase;

class AccessRoleSeederTest extends PaymentTestCase
{
    public function test_seeder_creates_developer_and_tester_roles_idempotently(): void
    {
        $this->seed(AccessRoleSeeder::class);

        $this->assertDatabaseHas('access_roles', ['key' => 'developer']);
        $this->assertDatabaseHas('access_roles', ['key' => 'tester']);

        $permissionCount = AccessRolePermission::count();
        $this->assertGreaterThan(0, $permissionCount);

        $this->seed(AccessRoleSeeder::class);

        $this->assertSame(2, AccessRole::whereIn('key', ['developer', 'tester'])->count());
        $this->assertSame($permissionCount, AccessRolePermission::count());

        AccessRole::whereIn('key', ['developer', 'tester'])->delete();
    }
}
