<?php

namespace App\Filament\Resources;

use App\Filament\Resources\FinancingResource\Pages;
use App\Models\FinanceClient;
use App\Models\Financing;
use App\Models\User;
use App\Services\FinancingCalculator;
use App\Services\FinancingDueStatus;
use Carbon\CarbonImmutable;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Forms\Set;
use Filament\Infolists;
use Filament\Infolists\Infolist;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Columns\TextColumn\TextColumnSize;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class FinancingResource extends Resource
{
    protected static ?string $model = Financing::class;

    protected static ?string $navigationIcon = 'heroicon-o-banknotes';

    protected static ?string $navigationLabel = 'Créditos y financiaciones';

    protected static ?string $modelLabel = 'Financiación';

    protected static ?string $pluralModelLabel = 'Financiaciones';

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
        return $record instanceof Financing
            && (auth()->user()?->isFinancingOwner() ?? false)
            && $record->getAttribute('status') === 'draft';
    }

    public static function canView(Model $record): bool
    {
        return $record instanceof Financing && (auth()->user()?->isFinancingOwner() ?? false);
    }

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Section::make('Cliente')
                ->schema([
                    Forms\Components\ToggleButtons::make('client_mode')
                        ->label('Cómo cargar el cliente')
                        ->options([
                            'new' => 'Nuevo cliente',
                            'existing' => 'Cliente existente',
                        ])
                        ->default('new')
                        ->inline()
                        ->live()
                        ->disabled(fn (?Financing $record): bool => $record?->exists ?? false),
                    Forms\Components\Select::make('finance_client_id')
                        ->label('Buscar cliente existente')
                        ->relationship(
                            'client',
                            'last_name',
                            modifyQueryUsing: fn (Builder $query): Builder => $query->whereNull('archived_at'),
                        )
                        ->getOptionLabelFromRecordUsing(fn (FinanceClient $record): string => $record->getFullNameAttribute())
                        ->searchable(['first_name', 'last_name', 'dni'])
                        ->visible(fn (Get $get): bool => $get('client_mode') === 'existing')
                        ->required(fn (Get $get): bool => $get('client_mode') === 'existing')
                        ->dehydrated(fn (Get $get): bool => $get('client_mode') === 'existing')
                        ->columnSpanFull(),
                    Forms\Components\Group::make(FinanceClientResource::clientCreationFormSchema())
                        ->statePath('new_client')
                        ->visible(fn (Get $get): bool => $get('client_mode') === 'new')
                        ->dehydrated(fn (Get $get): bool => $get('client_mode') === 'new')
                        ->columnSpanFull(),
                ])->columns(2),
            Forms\Components\Section::make('Operación')
                ->schema([
                    Forms\Components\TextInput::make('operation_number')
                        ->label('Número de operación')
                        ->default(fn (): string => Financing::generateOperationNumber())
                        ->required()
                        ->unique(ignoreRecord: true)
                        ->validationMessages(['unique' => 'Ese número de operación ya está registrado.'])
                        ->maxLength(40)
                        ->helperText('Se genera automáticamente y podés modificarlo si necesitás.'),
                    Forms\Components\DatePicker::make('granted_at')
                        ->label('Fecha de otorgamiento')
                        ->displayFormat('d/m/Y')
                        ->required()
                        ->default(now()),
                    Forms\Components\Select::make('responsible_user_id')
                        ->label('Responsable')
                        ->options(User::query()->orderBy('name')->pluck('name', 'id'))
                        ->searchable()
                        ->nullable(),
                    Forms\Components\TextInput::make('concept')
                        ->label('Concepto')
                        ->maxLength(255),
                    Forms\Components\Select::make('status')
                        ->label('Estado')
                        ->options(['draft' => 'Borrador', 'active' => 'Activa'])
                        ->default('draft')
                        ->required(),
                    Forms\Components\Textarea::make('observations')
                        ->label('Observaciones')
                        ->columnSpanFull(),
                ])->columns(2),
            Forms\Components\Section::make('Condiciones pactadas')
                ->description('El porcentaje se aplica completo sobre el monto financiado. El plazo define la frecuencia y cantidad de cuotas.')
                ->schema([
                    Forms\Components\TextInput::make('currency')
                        ->label('Moneda (código ISO)')
                        ->default('ARS')
                        ->length(3)
                        ->required(),
                    Forms\Components\TextInput::make('principal_amount')
                        ->label('Capital otorgado')
                        ->numeric()
                        ->minValue(0)
                        ->prefix('$')
                        ->required(),
                    Forms\Components\TextInput::make('down_payment_amount')
                        ->label('Anticipo')
                        ->numeric()
                        ->minValue(0)
                        ->default(0)
                        ->prefix('$'),
                    Forms\Components\TextInput::make('financed_amount')
                        ->label('Monto financiado')
                        ->numeric()
                        ->minValue(0)
                        ->prefix('$')
                        ->required()
                        ->live(onBlur: true)
                        ->afterStateUpdated(function (Get $get, Set $set): void {
                            self::refreshCalculatedSchedule($get, $set);
                        }),
                    Forms\Components\TextInput::make('interest_rate')
                        ->label('Interés anual (%)')
                        ->numeric()
                        ->minValue(0)
                        ->suffix('%')
                        ->datalist([75, 80])
                        ->required()
                        ->live(onBlur: true)
                        ->afterStateUpdated(function (Get $get, Set $set): void {
                            self::refreshCalculatedSchedule($get, $set);
                        })
                        ->helperText('Editable; se aplica completo, sin prorratear según el plazo.'),
                    Forms\Components\Select::make('payment_frequency')
                        ->label('Frecuencia')
                        ->options([
                            'weekly' => 'Semanal',
                            'fortnightly' => 'Quincenal',
                            'monthly' => 'Mensual',
                        ])
                        ->required()
                        ->live()
                        ->afterStateUpdated(function (Get $get, Set $set): void {
                            $maximum = self::maximumInstallments($get('payment_frequency'));

                            if ((int) $get('installment_count') > $maximum) {
                                $set('installment_count', null);
                            }

                            self::refreshCalculatedSchedule($get, $set);
                        }),
                    Forms\Components\Select::make('installment_count')
                        ->label('Plazo (cuotas)')
                        ->options(fn (Get $get): array => self::installmentCountOptions($get))
                        ->required()
                        ->live()
                        ->dehydrated(false)
                        ->afterStateUpdated(function (Get $get, Set $set): void {
                            self::refreshCalculatedSchedule($get, $set);
                        }),
                    Forms\Components\TextInput::make('installment_amount')
                        ->label('Importe por cuota')
                        ->numeric()
                        ->minValue(0)
                        ->prefix('$')
                        ->readOnly()
                        ->required()
                        ->helperText('La última cuota puede ajustarse por centavos para alcanzar el total exacto.'),
                    Forms\Components\DatePicker::make('first_due_date')
                        ->label('Primer vencimiento')
                        ->displayFormat('d/m/Y')
                        ->required()
                        ->live()
                        ->afterStateUpdated(function (Get $get, Set $set): void {
                            self::refreshCalculatedSchedule($get, $set);
                        }),
                    Forms\Components\DatePicker::make('estimated_end_date')
                        ->label('Finalización estimada')
                        ->displayFormat('d/m/Y')
                        ->readOnly(),
                    Forms\Components\TextInput::make('agreed_total')
                        ->label('Total pactado')
                        ->numeric()
                        ->minValue(0)
                        ->prefix('$')
                        ->readOnly()
                        ->required()
                        ->helperText('Monto financiado más el interés calculado.'),
                ])->columns(2),
            Forms\Components\Section::make('Vehículo de la operación (carga manual)')
                ->collapsed()
                ->schema([
                    Forms\Components\TextInput::make('vehicle_brand')->label('Marca registrada en la operación'),
                    Forms\Components\TextInput::make('vehicle_model')->label('Modelo registrado en la operación'),
                    Forms\Components\TextInput::make('vehicle_year')->label('Año')->numeric()->minValue(1900)->maxValue(2100),
                    Forms\Components\TextInput::make('vehicle_domain')->label('Dominio / patente'),
                    Forms\Components\TextInput::make('vehicle_operation_value')->label('Valor de la operación')->numeric()->minValue(0)->prefix('$'),
                ])->columns(2),
            Forms\Components\Section::make('Vehículo entregado (opcional)')
                ->collapsed()
                ->schema([
                    Forms\Components\TextInput::make('trade_in_brand')->label('Marca'),
                    Forms\Components\TextInput::make('trade_in_model')->label('Modelo'),
                    Forms\Components\TextInput::make('trade_in_year')->label('Año')->numeric()->minValue(1900)->maxValue(2100),
                    Forms\Components\TextInput::make('trade_in_domain')->label('Dominio'),
                    Forms\Components\TextInput::make('trade_in_value')->label('Valor tomado')->numeric()->minValue(0)->prefix('$'),
                    Forms\Components\TextInput::make('trade_in_registration_debt')->label('Deuda de patente')->numeric()->minValue(0)->prefix('$'),
                    Forms\Components\TextInput::make('trade_in_fines_debt')->label('Deuda de multas')->numeric()->minValue(0)->prefix('$'),
                    Forms\Components\TextInput::make('trade_in_other_debts')->label('Otras deudas')->numeric()->minValue(0)->prefix('$'),
                    Forms\Components\Textarea::make('trade_in_observations')->label('Observaciones')->columnSpanFull(),
                ])->columns(2)->collapsible(),
            Forms\Components\Section::make('Cronograma de cuotas')
                ->description('Cronograma generado según el porcentaje, la frecuencia, el plazo y el primer vencimiento.')
                ->collapsed()
                ->schema([
                    Forms\Components\Repeater::make('installments')
                        ->label('Cuotas')
                        ->relationship()
                        ->collapsible()
                        ->collapsed()
                        ->defaultItems(0)
                        ->reorderable(false)
                        ->addable(false)
                        ->deletable(false)
                        ->schema([
                            Forms\Components\TextInput::make('number')
                                ->label('N.º')
                                ->numeric()
                                ->minValue(1)
                                ->required()
                                ->readOnly(),
                            Forms\Components\DatePicker::make('due_date')
                                ->label('Vencimiento')
                                ->displayFormat('d/m/Y')
                                ->required()
                                ->readOnly(),
                            Forms\Components\TextInput::make('amount')
                                ->label('Importe')
                                ->numeric()
                                ->minValue(0)
                                ->prefix('$')
                                ->required()
                                ->readOnly(),
                            Forms\Components\TextInput::make('interest_rate')
                                ->label('Interés pactado')
                                ->numeric()
                                ->minValue(0)
                                ->suffix('%')
                                ->formatStateUsing(fn ($state): ?string => filled($state)
                                    ? self::formatPercentage((float) $state)
                                    : null)
                                ->readOnly()
                                ->dehydrated(),
                            Forms\Components\Textarea::make('observations')
                                ->label('Observaciones')
                                ->columnSpanFull(),
                        ])
                        ->columns(3)
                        ->itemLabel(fn (array $state): ?string => isset($state['number'])
                            ? 'Cuota '.$state['number'].' — '.(filled($state['due_date'] ?? null)
                                ? CarbonImmutable::parse($state['due_date'])->format('d/m/Y')
                                : 'sin vencimiento')
                            : null),
                    Forms\Components\Placeholder::make('schedule_preview')
                        ->label('Resumen del plan')
                        ->content(function (Get $get): string {
                            $installments = collect($get('installments') ?? []);
                            $total = $installments->sum(fn (array $row): float => (float) ($row['amount'] ?? 0));

                            return $installments->count().' cuotas — Total programado: $'.number_format($total, 2, ',', '.');
                        }),
                ]),
        ]);
    }

    public static function infolist(Infolist $infolist): Infolist
    {
        return $infolist->schema([
            Infolists\Components\Section::make('Operación')
                ->schema([
                    Infolists\Components\TextEntry::make('operation_number')->label('Número de operación'),
                    Infolists\Components\TextEntry::make('client.full_name')->label('Cliente'),
                    Infolists\Components\TextEntry::make('granted_at')->label('Fecha de otorgamiento')->date('d/m/Y'),
                    Infolists\Components\TextEntry::make('responsible.name')->label('Gestor')->placeholder('Sin asignar'),
                    Infolists\Components\TextEntry::make('status')
                        ->label('Estado')
                        ->formatStateUsing(fn (Financing $record): string => $record->displayStatus())
                        ->badge()
                        ->color(fn (Financing $record): string => $record->displayStatus() === 'Activo' ? 'success' : 'warning'),
                    Infolists\Components\TextEntry::make('observations')->label('Observaciones')->columnSpanFull(),
                ])->columns(2),
            Infolists\Components\Section::make('Condiciones pactadas')
                ->schema([
                    Infolists\Components\TextEntry::make('currency')->label('Moneda'),
                    Infolists\Components\TextEntry::make('principal_amount')->label('Capital otorgado')->money('ARS'),
                    Infolists\Components\TextEntry::make('down_payment_amount')->label('Anticipo')->money('ARS'),
                    Infolists\Components\TextEntry::make('financed_amount')->label('Monto financiado')->money('ARS'),
                    Infolists\Components\TextEntry::make('interest_rate')->label('Interés anual')->suffix('%'),
                    Infolists\Components\TextEntry::make('agreed_total')->label('Total pactado')->money('ARS')->placeholder('Sin informar'),
                    Infolists\Components\TextEntry::make('installment_amount')->label('Importe por cuota')->money('ARS')->placeholder('Sin informar'),
                    Infolists\Components\TextEntry::make('payment_frequency')
                        ->label('Frecuencia')
                        ->formatStateUsing(fn (?string $state): string => match ($state) {
                            'weekly' => 'Semanal',
                            'fortnightly' => 'Quincenal',
                            'monthly' => 'Mensual',
                            default => 'Sin informar',
                        }),
                    Infolists\Components\TextEntry::make('remaining_balance')
                        ->label('Saldo total pendiente')
                        ->money('ARS'),
                ])->columns(2),
            Infolists\Components\Section::make('Vehículo de la operación')
                ->schema([
                    Infolists\Components\TextEntry::make('vehicle_brand')->label('Marca')->placeholder('Sin informar'),
                    Infolists\Components\TextEntry::make('vehicle_model')->label('Modelo')->placeholder('Sin informar'),
                    Infolists\Components\TextEntry::make('vehicle_year')->label('Año')->placeholder('Sin informar'),
                    Infolists\Components\TextEntry::make('vehicle_domain')->label('Dominio / patente')->placeholder('Sin informar'),
                    Infolists\Components\TextEntry::make('vehicle_operation_value')->label('Valor de la operación')->money('ARS')->placeholder('Sin informar'),
                ])->columns(2),
            Infolists\Components\Section::make('Plan de cuotas')
                ->schema([
                    Infolists\Components\RepeatableEntry::make('installments')
                        ->label('')
                        ->schema([
                            Infolists\Components\TextEntry::make('number')->label('Cuota'),
                            Infolists\Components\TextEntry::make('due_date')->label('Vencimiento')->date('d/m/Y'),
                            Infolists\Components\TextEntry::make('amount')->label('Importe')->money('ARS'),
                            Infolists\Components\TextEntry::make('interest_rate')
                                ->label('Interés pactado')
                                ->formatStateUsing(fn ($state): string => filled($state)
                                    ? self::formatPercentage((float) $state).'%'
                                    : 'Sin informar'),
                            Infolists\Components\TextEntry::make('payment_status')
                                ->label('Estado')
                                ->badge()
                                ->color(fn (string $state): string => match ($state) {
                                    'PAGADA' => 'success',
                                    'CANCELADA ANTICIPADA' => 'info',
                                    default => 'warning',
                                }),
                        ])->columns(5),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('operation_number')
                    ->label('Operación')
                    ->size(TextColumnSize::Small)
                    ->searchable()
                    ->sortable(),
                Tables\Columns\TextColumn::make('client.full_name')
                    ->label('Cliente')
                    ->searchable(query: fn (Builder $query, string $search): Builder => $query
                        ->whereHas('client', fn (Builder $clientQuery): Builder => $clientQuery
                            ->where('first_name', 'like', "%{$search}%")
                            ->orWhere('last_name', 'like', "%{$search}%")
                            ->orWhere('dni', 'like', "%{$search}%"))),
                Tables\Columns\TextColumn::make('financed_amount')
                    ->label('Capital')
                    ->formatStateUsing(fn ($state): string => self::formatTableCurrency($state))
                    ->size(TextColumnSize::Small),
                Tables\Columns\TextColumn::make('interest_rate')
                    ->label('Interés %')
                    ->formatStateUsing(fn ($state): string => filled($state)
                        ? self::formatPercentage((float) $state).'%'
                        : 'Sin informar'),
                Tables\Columns\TextColumn::make('agreed_total')
                    ->label('Capital c/interés')
                    ->formatStateUsing(fn ($state): string => self::formatTableCurrency($state))
                    ->size(TextColumnSize::Small),
                Tables\Columns\TextColumn::make('remaining_balance')
                    ->label('Saldo a pagar')
                    ->formatStateUsing(fn ($state): string => self::formatTableCurrency($state))
                    ->size(TextColumnSize::Small),
                Tables\Columns\TextColumn::make('next_installment_number')
                    ->label('Cuota a pagar')
                    ->formatStateUsing(fn ($state): string => $state === null ? 'Finalizada' : (string) $state)
                    ->size(TextColumnSize::Small),
                Tables\Columns\TextColumn::make('next_installment_due_date')
                    ->label('Fecha Vto')
                    ->getStateUsing(fn (Financing $record) => $record->nextUnpaidInstallment()?->getAttribute('due_date'))
                    ->date('d/m/Y')
                    ->placeholder('—')
                    ->badge()
                    ->color(fn (Financing $record): string => match (FinancingDueStatus::categoryForDate(
                        $record->nextUnpaidInstallment()?->getAttribute('due_date'),
                    )) {
                        FinancingDueStatus::OVERDUE => 'danger',
                        FinancingDueStatus::UPCOMING => 'warning',
                        FinancingDueStatus::ON_TIME => 'success',
                        default => 'gray',
                    })
                    ->extraHeaderAttributes(['class' => 'financing-due-date-highlight'])
                    ->extraCellAttributes(['class' => 'financing-due-date-highlight']),
                Tables\Columns\TextColumn::make('status')
                    ->label('Estado')
                    ->getStateUsing(fn (Financing $record): string => $record->displayStatus())
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'Activo' => 'success',
                        'Finalizado' => 'warning',
                        default => 'gray',
                    }),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('due_status')
                    ->label('Vencimiento')
                    ->options([
                        FinancingDueStatus::OVERDUE => 'Vencidos',
                        FinancingDueStatus::UPCOMING => 'Próximos a vencer',
                        FinancingDueStatus::ON_TIME => 'Al día',
                    ])
                    ->query(fn (Builder $query, array $data): Builder => FinancingDueStatus::applyFilter(
                        $query,
                        $data['value'] ?? null,
                    )),
            ])
            ->defaultSort(fn (Builder $query): Builder => $query
                ->orderByRaw('CASE WHEN next_installment_due_date IS NULL THEN 1 ELSE 0 END')
                ->orderBy('next_installment_due_date'))
            ->actions([
                Tables\Actions\Action::make('more_actions')
                    ->label('Más acciones')
                    ->icon('heroicon-o-ellipsis-vertical')
                    ->iconButton()
                    ->tooltip('Más acciones')
                    ->modalHeading('Ficha rápida')
                    ->modalContent(function (Financing $record) {
                        $installment = $record->nextUnpaidInstallment();

                        return view('filament.resources.financings.quick-view', [
                            'record' => $record,
                            'installment' => $installment,
                            'installmentAmount' => $installment === null
                                ? null
                                : max(
                                    0,
                                    (float) $installment->getAttribute('amount')
                                        - (float) $installment->getAttribute('posted_payment_allocations_sum_amount'),
                                ),
                        ]);
                    })
                    ->modalWidth('2xl')
                    ->modalSubmitAction(false)
                    ->modalCancelAction(false)
                    ->modalFooterActions(fn (Financing $record): array => [
                        \Filament\Actions\Action::make('view_more')
                            ->label('Ver más')
                            ->icon('heroicon-o-eye')
                            ->url(self::getUrl('view', [
                                'record' => $record->getKey(),
                            ])),
                        \Filament\Actions\Action::make('send_whatsapp')
                            ->label('Enviar WhatsApp')
                            ->icon(view('icons.whatsapp'))
                            ->color('success')
                            ->url(fn (Financing $record): ?string => self::whatsAppReminderUrl($record))
                            ->openUrlInNewTab()
                            ->disabled(fn (Financing $record): bool => ! self::canSendWhatsAppReminder($record))
                            ->tooltip(fn (Financing $record): ?string => self::canSendWhatsAppReminder($record)
                                ? null
                                : 'Se necesita una cuota pendiente y un teléfono válido.'),
                        \Filament\Actions\Action::make('register_payment')
                            ->label('Registrar cobranza')
                            ->icon('heroicon-o-banknotes')
                            ->url(FinancingPaymentResource::getUrl('create', [
                                'financing_id' => $record->getKey(),
                            ]))
                            ->disabled(fn (Financing $record): bool => ! $record->isCollectible()),
                    ]),
                Tables\Actions\EditAction::make()->label('Editar borrador'),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListFinancings::route('/'),
            'create' => Pages\CreateFinancing::route('/create'),
            'view' => Pages\ViewFinancing::route('/{record}'),
            'edit' => Pages\EditFinancing::route('/{record}/edit'),
        ];
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->addSelect([
                'next_installment_due_date' => FinancingDueStatus::nextUnpaidDueDateSubquery(),
            ])
            ->with([
                'client',
                'installments' => fn ($query) => $query->withSum([
                    'paymentAllocations as posted_payment_allocations_sum_amount' => fn (Builder $allocationQuery): Builder => $allocationQuery
                        ->whereHas('payment', fn (Builder $paymentQuery): Builder => $paymentQuery->where('status', 'posted')),
                ], 'amount')
                    ->addSelect([
                        'has_earlier_unpaid_installment' => \App\Models\FinancingInstallment::earlierUnpaidInstallmentSubquery(),
                    ]),
            ])
            ->withSum([
                'payments as posted_payments_sum_amount' => fn (Builder $query): Builder => $query
                    ->where('status', 'posted'),
            ], 'amount');
    }

    private static function canSendWhatsAppReminder(Financing $record): bool
    {
        $client = $record->client;
        $phone = $client?->getAttribute('whatsapp') ?: $client?->getAttribute('phone');
        $number = preg_replace('/\D+/', '', (string) $phone);

        return $record->isCollectible()
            && $record->nextUnpaidInstallment() !== null
            && filled($phone)
            && \is_string($number)
            && $number !== '';
    }

    private static function whatsAppReminderUrl(Financing $record): ?string
    {
        $client = $record->client;
        $installment = $record->nextUnpaidInstallment();
        $phone = $client?->getAttribute('whatsapp') ?: $client?->getAttribute('phone');

        if (! $record->isCollectible() || $client === null || $installment === null || blank($phone)) {
            return null;
        }

        $number = preg_replace('/\D+/', '', (string) $phone);
        if (! \is_string($number) || $number === '') {
            return null;
        }

        if (! str_starts_with($number, '549')) {
            $number = str_starts_with($number, '54')
                ? '549'.substr($number, 2)
                : '549'.ltrim($number, '0');
        }

        $installmentAmount = max(
            0,
            (float) $installment->getAttribute('amount')
                - (float) $installment->getAttribute('posted_payment_allocations_sum_amount'),
        );
        $dueDate = $installment->getAttribute('due_date');
        $duePhrase = $dueDate->isBefore(today()) ? 'venció el' : 'vence el';
        $message = \sprintf(
            'Hola %s, te recordamos que la cuota %d de tu financiación %s %s. El importe pendiente es $ %s. ¡Gracias!',
            $client->getAttribute('full_name'),
            (int) $installment->getAttribute('number'),
            $duePhrase,
            $dueDate->format('d/m/Y'),
            number_format($installmentAmount, 2, ',', '.'),
        );

        return 'https://wa.me/'.$number.'?text='.rawurlencode($message);
    }

    private static function installmentCountOptions(Get $get): array
    {
        $maximum = self::maximumInstallments($get('payment_frequency'));

        return collect(range(1, $maximum))
            ->mapWithKeys(fn (int $count): array => [$count => "{$count} cuotas"])
            ->all();
    }

    private static function maximumInstallments(?string $frequency): int
    {
        return match ($frequency) {
            'weekly' => 48,
            'fortnightly' => 24,
            default => 12,
        };
    }

    private static function formatPercentage(float $percentage): string
    {
        return rtrim(rtrim(number_format($percentage, 4, '.', ''), '0'), '.');
    }

    private static function formatTableCurrency(mixed $amount): string
    {
        return '$ '.number_format((float) $amount, 2, '.', ',');
    }

    private static function refreshCalculatedSchedule(Get $get, Set $set): void
    {
        $financedAmount = $get('financed_amount');
        $interestRate = $get('interest_rate');
        $installmentCount = (int) $get('installment_count');
        $frequency = $get('payment_frequency');
        $firstDueDate = $get('first_due_date');

        if ($financedAmount === null || $financedAmount === '' || $interestRate === null || $interestRate === '') {
            $set('agreed_total', null);
            $set('installment_amount', null);
            $set('estimated_end_date', null);
            $set('installments', []);

            return;
        }

        $calculation = app(FinancingCalculator::class)->calculate(
            (float) $financedAmount,
            (float) $interestRate,
            max(1, $installmentCount),
        );

        $set('agreed_total', number_format($calculation['agreed_total'], 2, '.', ''));

        $maximum = self::maximumInstallments($frequency);
        if ($installmentCount < 1 || $installmentCount > $maximum) {
            $set('installment_amount', null);
            $set('estimated_end_date', null);
            $set('installments', []);

            return;
        }

        $set('installment_amount', number_format($calculation['installment_amount'], 2, '.', ''));

        if (! \in_array($frequency, ['weekly', 'fortnightly', 'monthly'], true) || ! $firstDueDate) {
            $set('estimated_end_date', null);
            $set('installments', []);

            return;
        }

        $firstDueDate = CarbonImmutable::parse($firstDueDate);
        $installments = [];

        foreach ($calculation['installment_amounts'] as $index => $amount) {
            $dueDate = match ($frequency) {
                'weekly' => $firstDueDate->addWeeks($index),
                'fortnightly' => $firstDueDate->addDays($index * 15),
                default => $firstDueDate->addMonthsNoOverflow($index),
            };

            $installments[(string) \Illuminate\Support\Str::uuid()] = [
                'number' => $index + 1,
                'due_date' => $dueDate->toDateString(),
                'amount' => number_format($amount, 2, '.', ''),
                'interest_rate' => self::formatPercentage((float) $interestRate),
            ];
        }

        $set('estimated_end_date', $dueDate->toDateString());
        $set('installments', $installments);
    }
}
