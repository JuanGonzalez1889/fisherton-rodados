<?php

namespace Tests\Unit;

use App\Models\Financing;
use App\Models\FinancingInstallment;
use Illuminate\Database\Eloquent\Collection;
use PHPUnit\Framework\TestCase;

class FinancingNextInstallmentTest extends TestCase
{
    public function test_it_returns_the_first_installment_that_is_not_fully_paid(): void
    {
        $financing = new Financing;
        $financing->setRelation('installments', new Collection([
            $this->installment(1, 100, 100),
            $this->installment(2, 100, 100),
            $this->installment(3, 100, 0),
        ]));

        $this->assertSame(3, $financing->getAttribute('next_installment_number'));
    }

    public function test_it_keeps_a_partially_paid_installment_as_the_next_to_pay(): void
    {
        $financing = new Financing;
        $financing->setRelation('installments', new Collection([
            $this->installment(1, 100, 100),
            $this->installment(2, 100, 25),
            $this->installment(3, 100, 0),
        ]));

        $this->assertSame(2, $financing->getAttribute('next_installment_number'));
    }

    public function test_it_returns_null_when_all_installments_are_paid(): void
    {
        $financing = new Financing;
        $financing->setRelation('installments', new Collection([
            $this->installment(1, 100, 100),
            $this->installment(2, 100, 100),
        ]));

        $this->assertNull($financing->getAttribute('next_installment_number'));
    }

    private function installment(int $number, float $amount, float $paidAmount): FinancingInstallment
    {
        $installment = new FinancingInstallment;
        $installment->setAttribute('number', $number);
        $installment->setAttribute('amount', $amount);
        $installment->setAttribute('posted_payment_allocations_sum_amount', $paidAmount);

        return $installment;
    }
}
