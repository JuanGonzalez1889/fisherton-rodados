<?php

namespace App\Filament\Resources\FinancingPaymentResource\Pages;

use App\Filament\Resources\FinancingPaymentResource;
use Filament\Actions\Action;
use Filament\Resources\Pages\ViewRecord;

class ViewFinancingPayment extends ViewRecord
{
    protected static string $resource = FinancingPaymentResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('back')
                ->label('Volver')
                ->icon('heroicon-o-arrow-left')
                ->url(FinancingPaymentResource::getUrl('index')),
        ];
    }
}
