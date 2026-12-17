<?php

namespace App\Filament\Resources\FinancingResource\Pages;

use App\Filament\Resources\FinancingResource;
use App\Filament\Widgets\FinancingDueSummaryWidget;
use Filament\Actions;
use Filament\Resources\Pages\ListRecords;

class ListFinancings extends ListRecords
{
    protected static string $resource = FinancingResource::class;

    protected function getHeaderActions(): array
    {
        return [Actions\CreateAction::make()->label('Nueva financiación')];
    }

    protected function getHeaderWidgets(): array
    {
        return [FinancingDueSummaryWidget::class];
    }

    public function getHeaderWidgetsColumns(): int|string|array
    {
        return 1;
    }
}
