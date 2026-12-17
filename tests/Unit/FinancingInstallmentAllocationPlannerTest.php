<?php

namespace Tests\Unit;

use App\Services\FinancingInstallmentAllocationPlanner;
use PHPUnit\Framework\TestCase;

class FinancingInstallmentAllocationPlannerTest extends TestCase
{
    public function test_a_single_selected_installment_keeps_its_original_allocation(): void
    {
        $balances = [
            1 => 100_000,
            2 => 100_000,
            3 => 100_000,
            4 => 100_000,
        ];

        $this->assertSame(
            [2 => 100_000],
            FinancingInstallmentAllocationPlanner::balancesForSelection($balances, [2]),
        );
    }

    public function test_multiple_selected_installments_are_allocated_from_the_end_of_the_plan(): void
    {
        $balances = [
            1 => 100_000,
            2 => 100_000,
            3 => 100_000,
            4 => 100_000,
        ];

        $this->assertSame(
            [3 => 100_000, 4 => 100_000],
            FinancingInstallmentAllocationPlanner::balancesForSelection($balances, [1, 2]),
        );
    }

    public function test_multiple_selections_use_the_actual_remaining_balances_at_the_end(): void
    {
        $balances = [
            2 => 100_000,
            3 => 70_000,
            4 => 90_000,
        ];

        $this->assertSame(
            [3 => 70_000, 4 => 90_000],
            FinancingInstallmentAllocationPlanner::balancesForSelection($balances, [1, 2]),
        );
    }
}
