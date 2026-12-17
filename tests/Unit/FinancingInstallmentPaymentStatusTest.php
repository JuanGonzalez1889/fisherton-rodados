<?php

namespace Tests\Unit;

use App\Models\FinancingInstallment;
use PHPUnit\Framework\TestCase;

class FinancingInstallmentPaymentStatusTest extends TestCase
{
    public function test_it_marks_a_fully_paid_later_installment_as_cancelled_early_when_an_earlier_one_is_unpaid(): void
    {
        $installment = new FinancingInstallment(['amount' => 100]);
        $installment->setAttribute('posted_payment_allocations_sum_amount', 100);
        $installment->setAttribute('has_earlier_unpaid_installment', true);

        $this->assertSame('CANCELADA ANTICIPADA', $installment->payment_status);
    }

    public function test_it_keeps_a_fully_paid_installment_as_paid_when_there_are_no_earlier_unpaid_installments(): void
    {
        $installment = new FinancingInstallment(['amount' => 100]);
        $installment->setAttribute('posted_payment_allocations_sum_amount', 100);
        $installment->setAttribute('has_earlier_unpaid_installment', false);

        $this->assertSame('PAGADA', $installment->payment_status);
    }

    public function test_it_keeps_an_installment_pending_until_its_full_amount_is_paid(): void
    {
        $installment = new FinancingInstallment(['amount' => 100]);
        $installment->setAttribute('posted_payment_allocations_sum_amount', 50);
        $installment->setAttribute('has_earlier_unpaid_installment', true);

        $this->assertSame('A PAGAR', $installment->payment_status);
    }
}
