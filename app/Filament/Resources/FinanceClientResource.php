<?php

namespace App\Filament\Resources;

use App\Filament\Resources\FinanceClientResource\Pages;
use App\Filament\Resources\FinanceClientResource\RelationManagers\FinancingsRelationManager;
use App\Models\FinanceClient;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Infolists;
use Filament\Infolists\Infolist;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class FinanceClientResource extends Resource
{
    protected static ?string $model = FinanceClient::class;

    protected static ?string $navigationIcon = 'heroicon-o-identification';

    protected static ?string $navigationLabel = 'Clientes financieros';

    protected static ?string $modelLabel = 'Cliente financiero';

    protected static ?string $pluralModelLabel = 'Clientes financieros';

    protected static ?string $navigationGroup = 'Financiaciones y Cobranzas';

    public static function shouldRegisterNavigation(): bool
    {
        return auth()->user()?->isFinancingOwner() ?? false;
    }

    public static function canViewAny(): bool
    {
        return auth()->user()?->isFinancingOwner() ?? false;
    }

    public static function canCreate(): bool
    {
        return auth()->user()?->isFinancingOwner() ?? false;
    }

    public static function canEdit(Model $record): bool
    {
        return $record instanceof FinanceClient && (auth()->user()?->isFinancingOwner() ?? false);
    }

    public static function canView(Model $record): bool
    {
        return $record instanceof FinanceClient && (auth()->user()?->isFinancingOwner() ?? false);
    }

    public static function form(Form $form): Form
    {
        return $form->schema(self::clientCreationFormSchema());
    }

    public static function clientCreationFormSchema(): array
    {
        return [
            Forms\Components\Grid::make(2)->schema([
                Forms\Components\TextInput::make('first_name')->label('Nombre')->required()->maxLength(255),
                Forms\Components\TextInput::make('last_name')->label('Apellido')->required()->maxLength(255),
                Forms\Components\TextInput::make('dni')->label('DNI')->maxLength(20),
                Forms\Components\TextInput::make('tax_id')->label('CUIT/CUIL')->maxLength(20),
                Forms\Components\TextInput::make('phone')->label('Teléfono')->tel()->maxLength(40),
                Forms\Components\TextInput::make('whatsapp')->label('WhatsApp')->tel()->maxLength(40),
                Forms\Components\TextInput::make('alternate_phone')->label('Teléfono alternativo')->tel()->maxLength(40),
                Forms\Components\TextInput::make('email')->label('Correo electrónico')->email()->maxLength(255),
                Forms\Components\TextInput::make('address')->label('Domicilio')->maxLength(255),
                Forms\Components\TextInput::make('city')->label('Localidad')->maxLength(255),
                Forms\Components\TextInput::make('province')->label('Provincia')->maxLength(255),
                Forms\Components\TextInput::make('postal_code')->label('Código postal')->maxLength(20),
                Forms\Components\Select::make('status')
                    ->label('Estado')
                    ->options(['active' => 'Activo', 'inactive' => 'Inactivo'])
                    ->default('active')
                    ->required(),
                Forms\Components\Toggle::make('communication_consent')
                    ->label('Autorizó comunicaciones')
                    ->default(false),
                Forms\Components\Textarea::make('notes')->label('Observaciones')->columnSpanFull(),
            ]),
        ];
    }

    public static function infolist(Infolist $infolist): Infolist
    {
        return $infolist->schema([
            Infolists\Components\Section::make('Datos personales')
                ->schema([
                    Infolists\Components\TextEntry::make('full_name')->label('Cliente'),
                    Infolists\Components\TextEntry::make('dni')->label('DNI')->placeholder('Sin informar'),
                    Infolists\Components\TextEntry::make('tax_id')->label('CUIT/CUIL')->placeholder('Sin informar'),
                    Infolists\Components\TextEntry::make('status')
                        ->label('Estado')
                        ->formatStateUsing(fn (string $state): string => $state === 'active' ? 'Activo' : 'Inactivo')
                        ->badge(),
                    Infolists\Components\TextEntry::make('archived_at')
                        ->label('Archivado')
                        ->dateTime('d/m/Y H:i')
                        ->placeholder('No'),
                ])->columns(2),
            Infolists\Components\Section::make('Contacto y domicilio')
                ->schema([
                    Infolists\Components\TextEntry::make('phone')->label('Teléfono')->placeholder('Sin informar'),
                    Infolists\Components\TextEntry::make('whatsapp')->label('WhatsApp')->placeholder('Sin informar'),
                    Infolists\Components\TextEntry::make('alternate_phone')->label('Teléfono alternativo')->placeholder('Sin informar'),
                    Infolists\Components\TextEntry::make('email')->label('Correo electrónico')->placeholder('Sin informar'),
                    Infolists\Components\TextEntry::make('address')->label('Domicilio')->placeholder('Sin informar'),
                    Infolists\Components\TextEntry::make('city')->label('Localidad')->placeholder('Sin informar'),
                    Infolists\Components\TextEntry::make('province')->label('Provincia')->placeholder('Sin informar'),
                    Infolists\Components\TextEntry::make('postal_code')->label('Código postal')->placeholder('Sin informar'),
                    Infolists\Components\TextEntry::make('communication_consent')
                        ->label('Autorizó comunicaciones')
                        ->formatStateUsing(fn (bool $state): string => $state ? 'Sí' : 'No'),
                    Infolists\Components\TextEntry::make('notes')
                        ->label('Observaciones')
                        ->placeholder('Sin observaciones')
                        ->columnSpanFull(),
                ])->columns(2),
        ]);
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->withCount([
            'financings',
            'financings as active_financings_count' => fn (Builder $query): Builder => $query
                ->where('status', 'active')
                ->whereRaw("COALESCE(financings.agreed_total, 0) > COALESCE((SELECT SUM(financing_payments.amount) FROM financing_payments WHERE financing_payments.financing_id = financings.id AND financing_payments.status = 'posted'), 0)"),
            'financings as draft_financings_count' => fn (Builder $query): Builder => $query->where('status', 'draft'),
            'financings as finished_financings_count' => fn (Builder $query): Builder => $query
                ->where(function (Builder $query): Builder {
                    return $query
                        ->whereIn('status', ['finished', 'completed'])
                        ->orWhere(function (Builder $query): Builder {
                            return $query
                                ->where('status', 'active')
                                ->whereRaw("COALESCE(financings.agreed_total, 0) <= COALESCE((SELECT SUM(financing_payments.amount) FROM financing_payments WHERE financing_payments.financing_id = financings.id AND financing_payments.status = 'posted'), 0)");
                        });
                }),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('full_name')
                    ->label('Cliente')
                    ->searchable(query: fn (Builder $query, string $search): Builder => $query
                        ->where(fn (Builder $query): Builder => $query
                            ->where('first_name', 'like', "%{$search}%")
                            ->orWhere('last_name', 'like', "%{$search}%")
                            ->orWhere('dni', 'like', "%{$search}%")))
                    ->sortable(['last_name', 'first_name']),
                Tables\Columns\TextColumn::make('dni')->label('DNI')->searchable(),
                Tables\Columns\TextColumn::make('phone')->label('Teléfono')->searchable(),
                Tables\Columns\TextColumn::make('city')->label('Localidad')->toggleable(),
                Tables\Columns\TextColumn::make('financings_count')->label('Créditos'),
                Tables\Columns\TextColumn::make('portfolio_status')
                    ->label('Situación')
                    ->getStateUsing(function (FinanceClient $record): string {
                        $total = (int) $record->getAttribute('financings_count');

                        if ($total === 0) {
                            return 'Sin financiaciones';
                        }

                        if ((int) $record->getAttribute('active_financings_count') > 0) {
                            return 'Con financiación activa';
                        }

                        if ((int) $record->getAttribute('draft_financings_count') > 0) {
                            return 'Con financiación en borrador';
                        }

                        if ((int) $record->getAttribute('finished_financings_count') === $total) {
                            return 'Finalizado';
                        }

                        return 'Histórico';
                    })
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'Con financiación activa' => 'success',
                        'Finalizado' => 'warning',
                        default => 'gray',
                    }),
                Tables\Columns\IconColumn::make('archived_at')
                    ->label('Archivado')
                    ->boolean()
                    ->getStateUsing(fn (FinanceClient $record): bool => $record->isArchived()),
            ])
            ->filters([
                Tables\Filters\TernaryFilter::make('archived_at')
                    ->label('Archivo')
                    ->queries(
                        true: fn (Builder $query): Builder => $query->whereNotNull('archived_at'),
                        false: fn (Builder $query): Builder => $query->whereNull('archived_at'),
                        blank: fn (Builder $query): Builder => $query,
                    ),
            ])
            ->actions([Tables\Actions\ViewAction::make()->label('Ver ficha')]);
    }

    public static function getRelations(): array
    {
        return [FinancingsRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListFinanceClients::route('/'),
            'view' => Pages\ViewFinanceClient::route('/{record}'),
        ];
    }
}
