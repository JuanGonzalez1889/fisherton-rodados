<?php

namespace App\Filament\Resources\FinanceClientResource\Pages;

use App\Filament\Resources\FinanceClientResource;
use Filament\Actions\Action;
use Filament\Resources\Pages\ViewRecord;

class ViewFinanceClient extends ViewRecord
{
    protected static string $resource = FinanceClientResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('back')
                ->label('Volver')
                ->icon('heroicon-o-arrow-left')
                ->url(FinanceClientResource::getUrl('index')),
        ];
    }
}
