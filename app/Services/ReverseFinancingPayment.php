<?php

namespace App\Services;

use App\Models\Financing;
use App\Models\FinancingPayment;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ReverseFinancingPayment
{
    public function handle(FinancingPayment $payment, User $user, string $reason): FinancingPayment
    {
        return DB::transaction(function () use ($payment, $user, $reason): FinancingPayment {
            Financing::query()
                ->whereKey($payment->getAttribute('financing_id'))
                ->lockForUpdate()
                ->firstOrFail();

            $lockedPayment = FinancingPayment::query()
                ->whereKey($payment->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedPayment->isReversed()) {
                throw ValidationException::withMessages([
                    'reason' => 'Esta cobranza ya fue anulada.',
                ]);
            }

            $lockedPayment->forceFill([
                'status' => 'reversed',
                'reversed_at' => now(),
                'reversed_by_user_id' => $user->getKey(),
                'reversal_reason' => $reason,
            ])->save();

            return $lockedPayment;
        });
    }
}
