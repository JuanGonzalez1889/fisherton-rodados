<?php

namespace Tests\Unit;

use App\Models\FinancingInstallment;
use PHPUnit\Framework\TestCase;

class FinancingInstallmentStatusTest extends TestCase
{
    public function test_it_marks_a_fully_paid_installment_as_paid(): void
    {
        $installment = $this->installment(450_000, 450_000);

        $this->assertSame('PAGADA', $installment->getAttribute('payment_status'));
    }

    public function test_it_keeps_a_partially_paid_installment_as_due(): void
    {
        $installment = $this->installment(450_000, 200_000);

        $this->assertSame('A PAGAR', $installment->getAttribute('payment_status'));
    }

    private function installment(float $amount, float $paidAmount): FinancingInstallment
    {
        $installment = new FinancingInstallment;
        $installment->setAttribute('amount', $amount);
        $installment->setAttribute('posted_payment_allocations_sum_amount', $paidAmount);
        $installment->setAttribute('has_earlier_unpaid_installment', false);

        return $installment;
    }
}
