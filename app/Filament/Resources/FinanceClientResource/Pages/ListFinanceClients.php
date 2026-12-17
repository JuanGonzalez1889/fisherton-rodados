<?php

namespace App\Filament\Resources\FinanceClientResource\Pages;

use App\Filament\Resources\FinanceClientResource;
use Filament\Resources\Pages\ListRecords;

class ListFinanceClients extends ListRecords
{
    protected static string $resource = FinanceClientResource::class;

    protected function getHeaderActions(): array
    {
        return [];
    }
}
