<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class FinancingPayment extends Model
{
    use HasFactory;

    protected $fillable = [
        'financing_id',
        'recorded_by_user_id',
        'reversed_by_user_id',
        'payment_number',
        'idempotency_key',
        'paid_at',
        'amount',
        'payment_method',
        'reference',
        'status',
        'reversed_at',
        'reversal_reason',
        'observations',
    ];

    protected function casts(): array
    {
        return [
            'paid_at' => 'datetime',
            'amount' => 'decimal:2',
            'reversed_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (FinancingPayment $payment): void {
            if (blank($payment->getAttribute('payment_number'))) {
                $payment->setAttribute(
                    'payment_number',
                    'COB-'.now()->format('Ymd').'-'.Str::upper(Str::random(8)),
                );
            }
        });
    }

    public function financing(): BelongsTo
    {
        return $this->belongsTo(Financing::class);
    }

    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by_user_id');
    }

    public function reversedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reversed_by_user_id');
    }

    public function allocations(): HasMany
    {
        return $this->hasMany(FinancingPaymentAllocation::class);
    }

    public function isReversed(): bool
    {
        return $this->getAttribute('status') === 'reversed';
    }
}
