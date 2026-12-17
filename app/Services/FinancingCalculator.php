<?php

namespace App\Services;

use InvalidArgumentException;

class FinancingCalculator
{
    /**
     * @return array{
     *     interest_amount: float,
     *     agreed_total: float,
     *     installment_amount: float,
     *     installment_amounts: list<float>
     * }
     */
    public function calculate(float $financedAmount, float $interestRate, int $installmentCount): array
    {
        if ($financedAmount < 0 || $interestRate < 0 || $installmentCount < 1) {
            throw new InvalidArgumentException('El monto, el porcentaje y la cantidad de cuotas deben ser válidos.');
        }

        $principalCents = (int) round($financedAmount * 100);
        $interestCents = (int) round($principalCents * $interestRate / 100);
        $totalCents = $principalCents + $interestCents;
        $baseInstallmentCents = intdiv($totalCents, $installmentCount);
        $remainderCents = $totalCents % $installmentCount;
        $installmentCents = array_fill(0, $installmentCount, $baseInstallmentCents);
        $installmentCents[$installmentCount - 1] += $remainderCents;

        return [
            'interest_amount' => (float) ($interestCents / 100),
            'agreed_total' => (float) ($totalCents / 100),
            'installment_amount' => (float) ($baseInstallmentCents / 100),
            'installment_amounts' => array_map(
                static fn (int $amount): float => (float) ($amount / 100),
                $installmentCents,
            ),
        ];
    }
}
