<?php

namespace App\Services;

use App\Models\Financing;
use App\Models\FinancingInstallment;
use App\Models\FinancingPayment;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RegisterFinancingPayment
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function handle(array $data, User $user): FinancingPayment
    {
        return DB::transaction(function () use ($data, $user): FinancingPayment {
            $amountCents = (int) round((float) $data['amount'] * 100);
            $selectedInstallments = $data['selected_installments'] ?? [];
            $selectedInstallmentIds = $this->normalizeSelectedInstallments(
                \is_array($selectedInstallments) ? $selectedInstallments : [],
            );
            $idempotencyKey = (string) $data['idempotency_key'];
            $paidAt = Carbon::parse($data['paid_at'])->startOfDay();
            $paymentMethods = ['cash', 'transfer', 'debit_card', 'credit_card', 'check', 'other'];

            if (! \in_array($data['payment_method'] ?? null, $paymentMethods, true)) {
                throw ValidationException::withMessages([
                    'payment_method' => 'Seleccioná un medio de pago válido.',
                ]);
            }

            $existingPayment = FinancingPayment::query()
                ->where('idempotency_key', $idempotencyKey)
                ->lockForUpdate()
                ->first();

            if ($existingPayment) {
                if ($this->matchesExistingPayment($existingPayment, $data, $amountCents, $selectedInstallmentIds, $paidAt)) {
                    return $existingPayment;
                }

                throw ValidationException::withMessages([
                    'idempotency_key' => 'Esta solicitud ya fue registrada con otros datos.',
                ]);
            }

            if ($amountCents < 1) {
                throw ValidationException::withMessages(['amount' => 'El importe debe ser mayor a cero.']);
            }

            if ($selectedInstallmentIds === []) {
                throw ValidationException::withMessages([
                    'selected_installments' => 'Seleccioná al menos una cuota.',
                ]);
            }

            $financing = Financing::query()
                ->whereKey($data['financing_id'])
                ->lockForUpdate()
                ->firstOrFail();

            if ($financing->getAttribute('status') !== 'active') {
                throw ValidationException::withMessages([
                    'financing_id' => 'Solo se pueden registrar cobranzas para financiaciones activas.',
                ]);
            }

            $installments = FinancingInstallment::query()
                ->where('financing_id', $financing->getKey())
                ->orderBy('number')
                ->lockForUpdate()
                ->get()
                ->keyBy(fn (FinancingInstallment $installment): int => (int) $installment->getKey());

            $selectedInstallments = [];

            foreach ($selectedInstallmentIds as $installmentId) {
                $installment = $installments->get($installmentId);

                if ($installment === null) {
                    throw ValidationException::withMessages([
                        'selected_installments' => 'Todas las cuotas deben pertenecer a la financiación seleccionada.',
                    ]);
                }

                $selectedInstallments[$installmentId] = $installment;
            }

            $paidAmounts = DB::table('financing_payment_allocations as allocations')
                ->join('financing_payments as payments', 'payments.id', '=', 'allocations.financing_payment_id')
                ->whereIn('allocations.financing_installment_id', $installments->modelKeys())
                ->where('payments.status', 'posted')
                ->groupBy('allocations.financing_installment_id')
                ->select('allocations.financing_installment_id')
                ->selectRaw('SUM(allocations.amount) as paid_amount')
                ->get()
                ->keyBy('financing_installment_id');

            $availableBalances = [];

            foreach ($installments as $installmentId => $installment) {
                $alreadyPaidCents = (int) round(
                    (float) ($paidAmounts->get($installmentId)?->paid_amount ?? 0) * 100,
                );
                $installmentCents = (int) round((float) $installment->getAttribute('amount') * 100);
                $balanceCents = $installmentCents - $alreadyPaidCents;

                if ($balanceCents > 0) {
                    $availableBalances[(int) $installmentId] = $balanceCents;
                }
            }

            foreach ($selectedInstallments as $installmentId => $installment) {
                if (! isset($availableBalances[$installmentId])) {
                    throw ValidationException::withMessages([
                        'selected_installments' => "La cuota {$installment->getAttribute('number')} ya está cancelada.",
                    ]);
                }
            }

            if (\count($selectedInstallmentIds) > 1) {
                $allocations = FinancingInstallmentAllocationPlanner::balancesForSelection(
                    $availableBalances,
                    $selectedInstallmentIds,
                );

                if (\count($allocations) !== \count($selectedInstallmentIds) || array_sum($allocations) !== $amountCents) {
                    throw ValidationException::withMessages([
                        'amount' => 'Con varias cuotas seleccionadas, el importe debe cubrir los saldos completos de las últimas cuotas del plan. Para un pago parcial, seleccioná una sola cuota.',
                    ]);
                }
            } else {
                $installmentId = $selectedInstallmentIds[0];
                $balanceCents = $availableBalances[$installmentId];

                if ($amountCents > $balanceCents) {
                    throw ValidationException::withMessages([
                        'amount' => 'El importe supera el saldo pendiente de la cuota seleccionada.',
                    ]);
                }

                $allocations = [$installmentId => $amountCents];
            }

            $payment = FinancingPayment::query()->create([
                'financing_id' => $financing->getKey(),
                'recorded_by_user_id' => $user->getKey(),
                'idempotency_key' => $idempotencyKey,
                'paid_at' => $paidAt,
                'amount' => $amountCents / 100,
                'payment_method' => $data['payment_method'],
                'reference' => $data['reference'] ?? null,
                'status' => 'posted',
                'observations' => $data['observations'] ?? null,
            ]);

            $payment->allocations()->createMany(
                collect($allocations)
                    ->map(fn (int $cents, int $installmentId): array => [
                        'financing_installment_id' => $installmentId,
                        'amount' => $cents / 100,
                    ])
                    ->values()
                    ->all(),
            );

            return $payment->load(['financing', 'allocations.installment']);
        });
    }

    /**
     * @param  array<int|string, mixed>  $installmentIds
     * @return array<int, int>
     */
    private function normalizeSelectedInstallments(array $installmentIds): array
    {
        $installmentIds = array_values(array_unique(array_filter(
            array_map('intval', $installmentIds),
            static fn (int $installmentId): bool => $installmentId > 0,
        )));
        sort($installmentIds);

        return $installmentIds;
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<int, int>  $selectedInstallmentIds
     */
    private function matchesExistingPayment(
        FinancingPayment $payment,
        array $data,
        int $amountCents,
        array $selectedInstallmentIds,
        Carbon $paidAt,
    ): bool {
        $storedAllocations = $payment->allocations()
            ->orderBy('financing_installment_id')
            ->get()
            ->mapWithKeys(fn ($allocation): array => [
                (int) $allocation->getAttribute('financing_installment_id') => (int) round((float) $allocation->getAttribute('amount') * 100),
            ])
            ->all();

        $storedInstallmentIds = array_keys($storedAllocations);
        $installmentSelectionMatches = \count($selectedInstallmentIds) > 1
            ? \count($storedInstallmentIds) === \count($selectedInstallmentIds)
            : $storedInstallmentIds === $selectedInstallmentIds;

        return (int) $payment->getAttribute('financing_id') === (int) $data['financing_id']
            && (int) round((float) $payment->getAttribute('amount') * 100) === $amountCents
            && $payment->getAttribute('paid_at')->toDateString() === $paidAt->toDateString()
            && $payment->getAttribute('payment_method') === $data['payment_method']
            && $payment->getAttribute('reference') === ($data['reference'] ?? null)
            && $payment->getAttribute('observations') === ($data['observations'] ?? null)
            && array_sum($storedAllocations) === $amountCents
            && $installmentSelectionMatches;
    }
}
