<?php

namespace Tests\Unit;

use App\Models\User;
use Tests\TestCase;

class UserFinancingOwnerTest extends TestCase
{
    public function test_only_the_configured_admin_can_manage_financing(): void
    {
        config(['financing.owner_email' => 'owner@example.test']);

        $owner = new User(['email' => 'owner@example.test', 'role' => 'admin']);
        $otherAdmin = new User(['email' => 'other@example.test', 'role' => 'admin']);
        $nonAdmin = new User(['email' => 'owner@example.test', 'role' => 'vendedor']);

        $this->assertTrue($owner->isFinancingOwner());
        $this->assertFalse($otherAdmin->isFinancingOwner());
        $this->assertFalse($nonAdmin->isFinancingOwner());
    }

    public function test_financing_access_is_denied_when_no_owner_email_is_configured(): void
    {
        config(['financing.owner_email' => null]);

        $admin = new User(['email' => 'owner@example.test', 'role' => 'admin']);

        $this->assertFalse($admin->isFinancingOwner());
    }
}
