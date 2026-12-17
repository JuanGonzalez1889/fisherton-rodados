<?php

namespace App\Filament\Resources\FinanceClientResource\RelationManagers;

use App\Filament\Resources\FinancingResource;
use App\Models\Financing;
use Filament\Forms\Form;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables;
use Filament\Tables\Table;

class FinancingsRelationManager extends RelationManager
{
    protected static string $relationship = 'financings';

    protected static ?string $title = 'Historial de financiaciones';

    public function form(Form $form): Form
    {
        return $form->schema([]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('operation_number')->label('Operación')->searchable(),
                Tables\Columns\TextColumn::make('granted_at')->label('Fecha')->date('d/m/Y')->sortable(),
                Tables\Columns\TextColumn::make('financed_amount')->label('Monto financiado')->money('ARS'),
                Tables\Columns\TextColumn::make('installments_count')
                    ->label('Cuotas')
                    ->counts('installments'),
                Tables\Columns\TextColumn::make('status')
                    ->label('Estado')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        'draft' => 'Borrador',
                        'active' => 'Activa',
                        'finished', 'completed' => 'Finalizada',
                        'refinanced' => 'Refinanciada',
                        'cancelled' => 'Cancelada',
                        default => $state,
                    }),
            ])
            ->actions([
                Tables\Actions\Action::make('view')
                    ->label('Ver financiación')
                    ->icon('heroicon-o-eye')
                    ->url(fn (Financing $record): string => FinancingResource::getUrl('view', ['record' => $record])),
            ])
            ->headerActions([])
            ->bulkActions([]);
    }
}
