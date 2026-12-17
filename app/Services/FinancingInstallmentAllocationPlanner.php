<?php

namespace App\Services;

class FinancingInstallmentAllocationPlanner
{
    /**
     * @param  array<int, int>  $availableBalances
     * @param  array<int, int>  $selectedInstallmentIds
     * @return array<int, int>
     */
    public static function balancesForSelection(array $availableBalances, array $selectedInstallmentIds): array
    {
        $selectedInstallmentIds = array_values(array_unique(array_map('intval', $selectedInstallmentIds)));
        $selectedCount = \count($selectedInstallmentIds);

        if ($selectedCount === 0) {
            return [];
        }

        if ($selectedCount === 1) {
            $installmentId = $selectedInstallmentIds[0];

            return isset($availableBalances[$installmentId])
                ? [$installmentId => $availableBalances[$installmentId]]
                : [];
        }

        return \array_slice($availableBalances, -$selectedCount, null, true);
    }
}
