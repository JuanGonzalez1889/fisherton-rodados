<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Financing extends Model
{
    use HasFactory;

    protected $fillable = [
        'operation_number',
        'finance_client_id',
        'responsible_user_id',
        'granted_at',
        'concept',
        'currency',
        'principal_amount',
        'down_payment_amount',
        'financed_amount',
        'interest_type',
        'interest_rate',
        'payment_frequency',
        'installment_amount',
        'first_due_date',
        'estimated_end_date',
        'agreed_total',
        'status',
        'observations',
        'vehicle_brand',
        'vehicle_model',
        'vehicle_year',
        'vehicle_domain',
        'vehicle_operation_value',
        'trade_in_brand',
        'trade_in_model',
        'trade_in_year',
        'trade_in_domain',
        'trade_in_value',
        'trade_in_registration_debt',
        'trade_in_fines_debt',
        'trade_in_other_debts',
        'trade_in_observations',
    ];

    protected function casts(): array
    {
        return [
            'granted_at' => 'date',
            'first_due_date' => 'date',
            'estimated_end_date' => 'date',
            'principal_amount' => 'decimal:2',
            'down_payment_amount' => 'decimal:2',
            'financed_amount' => 'decimal:2',
            'interest_rate' => 'decimal:4',
            'installment_amount' => 'decimal:2',
            'agreed_total' => 'decimal:2',
            'vehicle_operation_value' => 'decimal:2',
            'trade_in_value' => 'decimal:2',
            'trade_in_registration_debt' => 'decimal:2',
            'trade_in_fines_debt' => 'decimal:2',
            'trade_in_other_debts' => 'decimal:2',
        ];
    }

    public function getRemainingBalanceAttribute(): float
    {
        $paymentsTotal = $this->getAttribute('posted_payments_sum_amount');

        if ($paymentsTotal === null) {
            $paymentsTotal = $this->payments()
                ->where('status', 'posted')
                ->sum('amount');
        }

        return max(0, (float) $this->getAttribute('agreed_total') - (float) $paymentsTotal);
    }

    public function displayStatus(): string
    {
        if (\in_array($this->getAttribute('status'), ['finished', 'completed'], true)
            || $this->getAttribute('status') === 'active' && $this->getRemainingBalanceAttribute() <= 0) {
            return 'Finalizado';
        }

        if ($this->getAttribute('status') === 'active') {
            return 'Activo';
        }

        return (string) $this->getAttribute('status');
    }

    public function isCollectible(): bool
    {
        return $this->getAttribute('status') === 'active' && $this->getRemainingBalanceAttribute() > 0;
    }

    public function nextUnpaidInstallment(): ?FinancingInstallment
    {
        $installments = $this->relationLoaded('installments')
            ? $this->getRelation('installments')
            : $this->installments()
                ->withSum([
                    'paymentAllocations as posted_payment_allocations_sum_amount' => fn (Builder $allocationQuery): Builder => $allocationQuery
                        ->whereHas('payment', fn (Builder $paymentQuery): Builder => $paymentQuery->where('status', 'posted')),
                ], 'amount')
                ->addSelect([
                    'has_earlier_unpaid_installment' => FinancingInstallment::earlierUnpaidInstallmentSubquery(),
                ])
                ->get();

        foreach ($installments as $installment) {
            $amountCents = (int) round((float) $installment->getAttribute('amount') * 100);
            $paidCents = (int) round(
                (float) ($installment->getAttribute('posted_payment_allocations_sum_amount') ?? 0) * 100,
            );

            if ($paidCents < $amountCents) {
                return $installment;
            }
        }

        return null;
    }

    public function getNextInstallmentNumberAttribute(): ?int
    {
        $installment = $this->nextUnpaidInstallment();

        return $installment === null ? null : (int) $installment->getAttribute('number');
    }

    public static function generateOperationNumber(): string
    {
        $lastNumber = static::query()
            ->where('operation_number', 'REGEXP', '^[0-9]{4}$')
            ->orderByRaw('CAST(operation_number AS UNSIGNED) DESC')
            ->value('operation_number');

        return str_pad((string) (((int) $lastNumber) + 1), 4, '0', STR_PAD_LEFT);
    }

    protected static function booted(): void
    {
        static::creating(function (Financing $financing): void {
            if (blank($financing->getAttribute('operation_number'))) {
                $financing->setAttribute('operation_number', static::generateOperationNumber());
            }
        });
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(FinanceClient::class, 'finance_client_id');
    }

    public function responsible(): BelongsTo
    {
        return $this->belongsTo(User::class, 'responsible_user_id');
    }

    public function installments(): HasMany
    {
        return $this->hasMany(FinancingInstallment::class)->orderBy('number');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(FinancingPayment::class);
    }
}
