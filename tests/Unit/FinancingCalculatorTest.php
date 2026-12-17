<?php

namespace Tests\Unit;

use App\Services\FinancingCalculator;
use PHPUnit\Framework\TestCase;

class FinancingCalculatorTest extends TestCase
{
    public function test_it_calculates_an_eighty_percent_flat_interest_and_monthly_installments(): void
    {
        $result = (new FinancingCalculator)->calculate(3_000_000, 80, 12);

        $this->assertSame(2_400_000.0, $result['interest_amount']);
        $this->assertSame(5_400_000.0, $result['agreed_total']);
        $this->assertSame(450_000.0, $result['installment_amount']);
        $this->assertCount(12, $result['installment_amounts']);
        $this->assertSame(5_400_000.0, array_sum($result['installment_amounts']));
    }

    public function test_it_calculates_weekly_installments_and_adjusts_the_last_installment_for_cents(): void
    {
        $calculator = new FinancingCalculator;
        $result = $calculator->calculate(3_000_000, 80, 48);
        $roundedResult = $calculator->calculate(1, 0, 3);

        $this->assertSame(112_500.0, $result['installment_amount']);
        $this->assertCount(48, $result['installment_amounts']);
        $this->assertSame(5_400_000.0, array_sum($result['installment_amounts']));
        $this->assertSame([0.33, 0.33, 0.34], $roundedResult['installment_amounts']);
    }

    public function test_it_calculates_twenty_four_fortnightly_installments(): void
    {
        $result = (new FinancingCalculator)->calculate(3_000_000, 80, 24);

        $this->assertSame(225_000.0, $result['installment_amount']);
        $this->assertCount(24, $result['installment_amounts']);
        $this->assertSame(5_400_000.0, array_sum($result['installment_amounts']));
    }
}
