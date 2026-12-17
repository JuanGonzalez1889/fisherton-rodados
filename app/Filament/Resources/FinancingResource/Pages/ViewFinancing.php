<?php

namespace App\Filament\Resources\FinancingResource\Pages;

use App\Filament\Resources\FinancingResource;
use Filament\Actions;
use Filament\Resources\Pages\ViewRecord;

class ViewFinancing extends ViewRecord
{
    protected static string $resource = FinancingResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('back')
                ->label('Volver')
                ->icon('heroicon-o-arrow-left')
                ->url(FinancingResource::getUrl('index')),
            Actions\EditAction::make()->label('Editar borrador'),
        ];
    }
}
