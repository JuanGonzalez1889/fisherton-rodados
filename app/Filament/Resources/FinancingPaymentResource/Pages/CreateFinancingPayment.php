<?php

namespace App\Filament\Resources\FinancingPaymentResource\Pages;

use App\Filament\Resources\FinancingPaymentResource;
use App\Models\User;
use App\Services\RegisterFinancingPayment;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateFinancingPayment extends CreateRecord
{
    protected static string $resource = FinancingPaymentResource::class;

    protected ?bool $hasDatabaseTransactions = true;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $selectedInstallments = $data['selected_installments'] ?? [];
        $selectedInstallments = \is_array($selectedInstallments) ? $selectedInstallments : [];

        $hasMultipleInstallments = \count($selectedInstallments) > 1;
        $hasSingleUnmodifiedInstallment = \count($selectedInstallments) === 1
            && empty($data['amount_manually_adjusted']);

        if ($hasMultipleInstallments || $hasSingleUnmodifiedInstallment) {
            $totalCents = FinancingPaymentResource::getSelectedInstallmentsTotalCents(
                (int) ($data['financing_id'] ?? 0),
                $selectedInstallments,
            );
            $data['amount'] = number_format($totalCents / 100, 2, '.', '');
        }

        unset($data['amount_manually_adjusted']);

        return $data;
    }

    protected function handleRecordCreation(array $data): Model
    {
        $user = auth()->user();
        abort_unless($user instanceof User && $user->isFinancingOwner(), 403);

        return app(RegisterFinancingPayment::class)->handle($data, $user);
    }
}
