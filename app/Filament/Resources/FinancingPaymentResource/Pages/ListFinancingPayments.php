<?php

namespace App\Filament\Resources\FinancingPaymentResource\Pages;

use App\Filament\Resources\FinancingPaymentResource;
use Filament\Resources\Pages\ListRecords;

class ListFinancingPayments extends ListRecords
{
    protected static string $resource = FinancingPaymentResource::class;

    protected function getHeaderActions(): array
    {
        return [
            \Filament\Actions\CreateAction::make()->label('Registrar cobranza'),
        ];
    }
}
