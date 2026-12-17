<?php

namespace App\Filament\Resources\FinancingResource\Pages;

use App\Filament\Resources\FinancingResource;
use App\Models\FinanceClient;
use Filament\Resources\Pages\CreateRecord;

class CreateFinancing extends CreateRecord
{
    protected static string $resource = FinancingResource::class;

    protected ?bool $hasDatabaseTransactions = true;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $clientMode = $data['client_mode'] ?? 'new';
        $newClientData = $data['new_client'] ?? [];

        unset($data['client_mode'], $data['new_client']);

        if ($clientMode === 'new') {
            $client = FinanceClient::create($newClientData);
            $data['finance_client_id'] = $client->getKey();
        }

        return $data;
    }
}
