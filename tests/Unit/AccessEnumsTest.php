<?php

namespace Tests\Unit;

use App\Enums\AccessResource;
use App\Enums\AccessScope;
use PHPUnit\Framework\TestCase;

class AccessEnumsTest extends TestCase
{
    public function test_access_resource_covers_every_navbar_item(): void
    {
        $this->assertCount(12, AccessResource::cases());
        $this->assertSame(AccessResource::values(), array_unique(AccessResource::values()));

        foreach (AccessResource::cases() as $resource) {
            $this->assertSame($resource, AccessResource::fromName($resource->value));
            $this->assertSame($resource, AccessResource::fromName(strtoupper($resource->value)));
            $this->assertNotEmpty($resource->label());
            $this->assertNotEmpty($resource->navKey());
        }
    }

    public function test_access_resource_accepts_navbar_aliases(): void
    {
        $this->assertSame(AccessResource::ORDER, AccessResource::fromName('orders'));
        $this->assertSame(AccessResource::PROJECT, AccessResource::fromName('projects'));
        $this->assertSame(AccessResource::PAYMENT_GATEWAY, AccessResource::fromName('payment-gateways'));
        $this->assertSame(AccessResource::REPOSITORY, AccessResource::fromName('payment-repositories'));
        $this->assertSame(AccessResource::PAYMENT_METHOD, AccessResource::fromName('payment-methods'));
        $this->assertSame(AccessResource::PAYMENT_CATEGORY, AccessResource::fromName('payment-categories'));
        $this->assertSame(AccessResource::UAT, AccessResource::fromName('uat-testing'));
        $this->assertSame(AccessResource::GATEWAY_HISTORY, AccessResource::fromName('gateway-history'));
        $this->assertSame(AccessResource::LOG, AccessResource::fromName('logs'));
        $this->assertSame(AccessResource::SETTING, AccessResource::fromName('settings'));
        $this->assertNull(AccessResource::fromName('unknown'));
        $this->assertNull(AccessResource::fromName(null));
    }

    public function test_only_scoped_resources_support_targets(): void
    {
        $this->assertEqualsCanonicalizing(
            ['repository', 'project', 'order'],
            AccessResource::targetableValues()
        );
    }

    public function test_access_scope_parses_aliases_and_helpers(): void
    {
        $this->assertCount(3, AccessScope::cases());
        $this->assertTrue(AccessScope::fromName('ALL')->isAll());
        $this->assertTrue(AccessScope::fromName('specific')->isSelected());
        $this->assertTrue(AccessScope::fromName('deny')->isNone());
        $this->assertSame(AccessScope::NONE, AccessScope::fromName(0));
        $this->assertNull(AccessScope::fromName('whatever'));
    }

}
