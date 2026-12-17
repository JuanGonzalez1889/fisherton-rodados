<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\FinancingResource;
use App\Models\Financing;
use App\Services\FinancingDueStatus;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class FinancingDueSummaryWidget extends StatsOverviewWidget
{
    protected function getStats(): array
    {
        return [
            Stat::make('Todas', Financing::query()->count())
                ->description('Todas las financiaciones')
                ->icon('heroicon-o-clipboard-document-list')
                ->url(FinancingResource::getUrl('index')),
            Stat::make('Vencidos', FinancingDueStatus::count(FinancingDueStatus::OVERDUE))
                ->description('Cuota pendiente vencida')
                ->color('danger')
                ->icon('heroicon-o-exclamation-triangle')
                ->url($this->filterUrl(FinancingDueStatus::OVERDUE)),
            Stat::make('Próximos a vencer', FinancingDueStatus::count(FinancingDueStatus::UPCOMING))
                ->description('Vencen hoy o en los próximos 7 días')
                ->color('warning')
                ->icon('heroicon-o-clock')
                ->url($this->filterUrl(FinancingDueStatus::UPCOMING)),
            Stat::make('Al día', FinancingDueStatus::count(FinancingDueStatus::ON_TIME))
                ->description('Próximo vencimiento en más de 7 días')
                ->color('success')
                ->icon('heroicon-o-check-circle')
                ->url($this->filterUrl(FinancingDueStatus::ON_TIME)),
        ];
    }

    private function filterUrl(string $status): string
    {
        return FinancingResource::getUrl('index', [
            'tableFilters' => [
                'due_status' => ['value' => $status],
            ],
        ]);
    }
}
