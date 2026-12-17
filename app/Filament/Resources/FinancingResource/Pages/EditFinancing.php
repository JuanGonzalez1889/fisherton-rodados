<?php

namespace App\Filament\Resources\FinancingResource\Pages;

use App\Filament\Resources\FinancingResource;
use App\Models\Financing;
use Filament\Resources\Pages\EditRecord;

class EditFinancing extends EditRecord
{
    protected static string $resource = FinancingResource::class;

    protected ?bool $hasDatabaseTransactions = true;

    protected function mutateFormDataBeforeFill(array $data): array
    {
        $data['client_mode'] = 'existing';
        $data['installment_count'] = Financing::query()
            ->findOrFail($this->record->getKey())
            ->installments()
            ->count() ?: null;

        return $data;
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        unset($data['client_mode'], $data['new_client'], $data['installment_count']);

        return $data;
    }
}
