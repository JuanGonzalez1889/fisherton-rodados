<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;

class FinancingInstallment extends Model
{
    use HasFactory;

    protected $fillable = [
        'number',
        'due_date',
        'amount',
        'capital_amount',
        'interest_amount',
        'interest_rate',
        'observations',
    ];

    protected function casts(): array
    {
        return [
            'due_date' => 'date',
            'amount' => 'decimal:2',
            'capital_amount' => 'decimal:2',
            'interest_amount' => 'decimal:2',
            'interest_rate' => 'decimal:4',
        ];
    }

    public function getPaymentStatusAttribute(): string
    {
        $attributes = $this->getAttributes();
        $paidAmount = \array_key_exists('posted_payment_allocations_sum_amount', $attributes)
            ? (float) ($attributes['posted_payment_allocations_sum_amount'] ?? 0)
            : (float) $this->paymentAllocations()
                ->whereHas('payment', fn (Builder $query): Builder => $query->where('status', 'posted'))
                ->sum('amount');

        $amountCents = (int) round((float) $this->getAttribute('amount') * 100);
        $paidCents = (int) round($paidAmount * 100);

        if ($paidCents < $amountCents) {
            return 'A PAGAR';
        }

        $hasEarlierUnpaidInstallment = \array_key_exists('has_earlier_unpaid_installment', $attributes)
            ? (bool) $attributes['has_earlier_unpaid_installment']
            : $this->hasEarlierUnpaidInstallment();

        return $hasEarlierUnpaidInstallment ? 'CANCELADA ANTICIPADA' : 'PAGADA';
    }

    public static function earlierUnpaidInstallmentSubquery(): QueryBuilder
    {
        return DB::table('financing_installments as earlier_installment')
            ->selectRaw('1')
            ->whereColumn('earlier_installment.financing_id', 'financing_installments.financing_id')
            ->whereColumn('earlier_installment.number', '<', 'financing_installments.number')
            ->whereRaw(
                "earlier_installment.amount > COALESCE((
                    SELECT SUM(earlier_allocation.amount)
                    FROM financing_payment_allocations AS earlier_allocation
                    INNER JOIN financing_payments AS earlier_payment
                        ON earlier_payment.id = earlier_allocation.financing_payment_id
                    WHERE earlier_allocation.financing_installment_id = earlier_installment.id
                        AND earlier_payment.status = 'posted'
                ), 0)",
            )
            ->limit(1);
    }

    private function hasEarlierUnpaidInstallment(): bool
    {
        return static::query()
            ->where('financing_id', $this->getAttribute('financing_id'))
            ->where('number', '<', $this->getAttribute('number'))
            ->whereRaw(
                "financing_installments.amount > COALESCE((
                    SELECT SUM(earlier_allocation.amount)
                    FROM financing_payment_allocations AS earlier_allocation
                    INNER JOIN financing_payments AS earlier_payment
                        ON earlier_payment.id = earlier_allocation.financing_payment_id
                    WHERE earlier_allocation.financing_installment_id = financing_installments.id
                        AND earlier_payment.status = 'posted'
                ), 0)",
            )
            ->exists();
    }

    public function financing(): BelongsTo
    {
        return $this->belongsTo(Financing::class);
    }

    public function paymentAllocations(): HasMany
    {
        return $this->hasMany(FinancingPaymentAllocation::class, 'financing_installment_id');
    }
}
