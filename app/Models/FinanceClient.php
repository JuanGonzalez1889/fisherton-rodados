<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class FinanceClient extends Model
{
    use HasFactory;

    protected $fillable = [
        'first_name',
        'last_name',
        'dni',
        'tax_id',
        'phone',
        'whatsapp',
        'alternate_phone',
        'email',
        'address',
        'city',
        'province',
        'postal_code',
        'notes',
        'status',
        'communication_consent',
        'archived_at',
    ];

    protected function casts(): array
    {
        return [
            'communication_consent' => 'boolean',
            'archived_at' => 'datetime',
        ];
    }

    public function financings(): HasMany
    {
        return $this->hasMany(Financing::class);
    }

    public function getFullNameAttribute(): string
    {
        return trim((string) $this->getAttribute('first_name').' '.(string) $this->getAttribute('last_name'));
    }

    public function isArchived(): bool
    {
        return $this->archived_at !== null;
    }
}
