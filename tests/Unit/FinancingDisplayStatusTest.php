<?php

namespace Tests\Unit;

use App\Models\Financing;
use PHPUnit\Framework\TestCase;

class FinancingDisplayStatusTest extends TestCase
{
    public function test_it_displays_a_fully_paid_active_financing_as_finished(): void
    {
        $financing = new Financing([
            'status' => 'active',
            'agreed_total' => 5_400_000,
        ]);
        $financing->setAttribute('posted_payments_sum_amount', 5_400_000);

        $this->assertSame('Finalizado', $financing->displayStatus());
        $this->assertFalse($financing->isCollectible());
    }

    public function test_it_keeps_an_active_financing_with_balance_active(): void
    {
        $financing = new Financing([
            'status' => 'active',
            'agreed_total' => 5_400_000,
        ]);
        $financing->setAttribute('posted_payments_sum_amount', 5_000_000);

        $this->assertSame('Activo', $financing->displayStatus());
        $this->assertTrue($financing->isCollectible());
    }
}
