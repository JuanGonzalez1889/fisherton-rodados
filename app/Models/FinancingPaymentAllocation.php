<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FinancingPaymentAllocation extends Model
{
    use HasFactory;

    protected $fillable = [
        'financing_payment_id',
        'financing_installment_id',
        'amount',
    ];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2'];
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(FinancingPayment::class, 'financing_payment_id');
    }

    public function installment(): BelongsTo
    {
        return $this->belongsTo(FinancingInstallment::class, 'financing_installment_id');
    }
}
