<?php

namespace App\Filament\Resources;

use App\Filament\Resources\FinancingPaymentResource\Pages;
use App\Models\Financing;
use App\Models\FinancingInstallment;
use App\Models\FinancingPayment;
use App\Models\User;
use App\Services\FinancingInstallmentAllocationPlanner;
use App\Services\ReverseFinancingPayment;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Infolists;
use Filament\Infolists\Infolist;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\RawJs;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class FinancingPaymentResource extends Resource
{
    protected static ?string $model = FinancingPayment::class;

    protected static ?string $navigationIcon = 'heroicon-o-banknotes';

    protected static ?string $navigationLabel = 'Cobranzas';

    protected static ?string $modelLabel = 'Cobranza';

    protected static ?string $pluralModelLabel = 'Cobranzas';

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

    public static function canView(Model $record): bool
    {
        return $record instanceof FinancingPayment && (auth()->user()?->isFinancingOwner() ?? false);
    }

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Hidden::make('idempotency_key')
                ->default(fn (): string => (string) Str::uuid())
                ->required(),
            Forms\Components\Hidden::make('amount_manually_adjusted')
                ->default(false),
            Forms\Components\Select::make('financing_id')
                ->label('Financiación')
                ->relationship(
                    'financing',
                    'operation_number',
                    modifyQueryUsing: fn (Builder $query): Builder => $query
                        ->with('client')
                        ->where('status', 'active'),
                )
                ->getOptionLabelFromRecordUsing(fn (Financing $record): string => self::formatFinancingOption($record))
                ->searchable()
                ->preload()
                ->getSearchResultsUsing(function (?string $search): array {
                    $query = Financing::query()
                        ->with('client')
                        ->where('status', 'active');

                    if (filled($search)) {
                        $term = '%'.trim($search).'%';
                        $query->where(function (Builder $query) use ($term): void {
                            $query->where('operation_number', 'like', $term)
                                ->orWhereHas('client', fn (Builder $clientQuery): Builder => $clientQuery
                                    ->where('first_name', 'like', $term)
                                    ->orWhere('last_name', 'like', $term)
                                    ->orWhere('dni', 'like', $term));
                        });
                    }

                    $financings = $query
                        ->orderByDesc('granted_at')
                        ->limit(50)
                        ->get();
                    $options = [];

                    foreach ($financings as $financing) {
                        $options[(int) data_get($financing, 'id')] = self::formatFinancingOption($financing);
                    }

                    return $options;
                })
                ->getOptionLabelUsing(function ($value): ?string {
                    $record = Financing::query()->with('client')->find($value);

                    return $record ? self::formatFinancingOption($record) : null;
                })
                ->default(fn (): mixed => request()->query('financing_id'))
                ->required()
                ->live()
                ->afterStateUpdated(function (Forms\Set $set): void {
                    $set('selected_installments', []);
                    $set('amount', null);
                    $set('amount_manually_adjusted', false);
                }),
            Forms\Components\DatePicker::make('paid_at')
                ->label('Fecha de pago')
                ->displayFormat('d/m/Y')
                ->default(now())
                ->required(),
            Forms\Components\TextInput::make('reference')
                ->label('Referencia / comprobante')
                ->maxLength(255),
            Forms\Components\CheckboxList::make('selected_installments')
                ->label('Aplicación a cuotas')
                ->helperText('Seleccioná la cantidad de cuotas a cancelar. Si seleccionás varias, se aplican desde las últimas del plan hacia atrás para acortar el plazo y mantener la próxima fecha de vencimiento. Para un pago parcial, seleccioná una sola cuota.')
                ->options(function (Get $get): array {
                    $balances = self::getAvailableInstallmentBalances((int) $get('financing_id'));

                    return array_map(
                        static fn (array $balance): string => $balance['label'],
                        $balances,
                    );
                })
                ->columns(2)
                ->extraAttributes(function (Get $get): array {
                    $financingId = (int) $get('financing_id');
                    $balances = self::getAvailableInstallmentBalances($financingId);
                    $installmentAmounts = array_map(
                        static fn (array $balance): int => (int) round((float) $balance['amount'] * 100),
                        $balances,
                    );
                    $reverseInstallmentAmounts = array_values($installmentAmounts);
                    $remainingBalanceCents = self::getFinancingRemainingBalanceCents($financingId);

                    return [
                        'x-data' => '{ installmentAmounts: '.json_encode($installmentAmounts, JSON_THROW_ON_ERROR)
                            .', reverseInstallmentAmounts: '.json_encode($reverseInstallmentAmounts, JSON_THROW_ON_ERROR)
                            .', remainingBalanceCents: '.$remainingBalanceCents.' }',
                        'x-on:change.debounce.500ms' => '
                            const selectedIds = Array.from(
                                $el.querySelectorAll("input[type=checkbox]:checked"),
                                (checkbox) => checkbox.value,
                            );
                            const totalCents = selectedIds.length > 1
                                ? reverseInstallmentAmounts.slice(-selectedIds.length).reduce(
                                    (total, amount) => total + amount,
                                    0,
                                )
                                : selectedIds.reduce(
                                    (total, id) => total + (installmentAmounts[id] || 0),
                                    0,
                                );
                            $wire.$set("data.selected_installments", selectedIds, false);
                            $wire.$set("data.amount", (totalCents / 100).toFixed(2), false);
                            $wire.$set("data.amount_manually_adjusted", false, false);

                            const amountInput = $el.closest("form")?.querySelector(\'[wire\\\\:model="data.amount"]\');
                            if (amountInput) {
                                amountInput.readOnly = selectedIds.length > 1;
                                amountInput.value = new Intl.NumberFormat("es-AR", {
                                    minimumFractionDigits: 2,
                                    maximumFractionDigits: 2,
                                }).format(totalCents / 100);
                            }

                            const summary = document.getElementById("financing-payment-allocation-summary");
                            if (summary) {
                                const formatAmount = (cents) => new Intl.NumberFormat("es-AR", {
                                    minimumFractionDigits: 2,
                                    maximumFractionDigits: 2,
                                }).format(cents / 100);
                                const advanceDescription = selectedIds.length > 1
                                    ? " — aplicadas desde el final del plan"
                                    : "";
                                summary.textContent = `${selectedIds.length} cuotas seleccionadas${advanceDescription} — Importe: $${formatAmount(totalCents)} — Saldo total pendiente: $${formatAmount(remainingBalanceCents)}`;
                            }
                        ',
                    ];
                })
                ->required()
                ->columnSpanFull(),
            Forms\Components\Placeholder::make('allocation_summary')
                ->label('Resumen de aplicación')
                ->content(function (Get $get): string {
                    $financingId = (int) $get('data.financing_id', true);
                    $selectedInstallments = array_map(
                        'intval',
                        $get('data.selected_installments', true) ?? [],
                    );
                    $selectedCount = \count($selectedInstallments);
                    $totalCents = self::getSelectedInstallmentsTotalCents(
                        $financingId,
                        $selectedInstallments,
                    );
                    $remainingBalanceCents = self::getFinancingRemainingBalanceCents($financingId);
                    $advanceDescription = $selectedCount > 1 ? ' — aplicadas desde el final del plan' : '';

                    return $selectedCount.' cuotas seleccionadas'.$advanceDescription.' — Importe: $'.number_format($totalCents / 100, 2, ',', '.')
                        .' — Saldo total pendiente: $'.number_format($remainingBalanceCents / 100, 2, ',', '.');
                })
                ->extraAttributes(['id' => 'financing-payment-allocation-summary'])
                ->columnSpanFull(),
            Forms\Components\Textarea::make('observations')
                ->label('Observaciones')
                ->columnSpanFull(),
            Forms\Components\TextInput::make('amount')
                ->label('Importe recibido')
                ->mask(RawJs::make('$money($input, \',\', \'.\')'))
                ->stripCharacters('.')
                ->mutateStateForValidationUsing(fn ($state) => \is_string($state) ? str_replace(',', '.', $state) : $state)
                ->mutateDehydratedStateUsing(fn ($state) => \is_string($state) ? str_replace(',', '.', $state) : $state)
                ->numeric()
                ->minValue(0.01)
                ->prefix('$')
                ->helperText('Se calcula según la aplicación desde el final del plan cuando son varias cuotas. Para un pago parcial, seleccioná una sola cuota y modificá el importe.')
                ->readOnly(fn (Get $get): bool => \count($get('selected_installments') ?? []) > 1)
                ->extraInputAttributes([
                    'x-on:input' => '$wire.$set("data.amount_manually_adjusted", true, false)',
                ])
                ->required(),
            Forms\Components\Select::make('payment_method')
                ->label('Medio de pago')
                ->options([
                    'cash' => 'Efectivo',
                    'transfer' => 'Transferencia',
                    'debit_card' => 'Tarjeta de débito',
                    'credit_card' => 'Tarjeta de crédito',
                    'check' => 'Cheque',
                    'other' => 'Otro',
                ])
                ->required(),
        ])->columns(2);
    }

    public static function infolist(Infolist $infolist): Infolist
    {
        return $infolist->schema([
            Infolists\Components\Section::make('Comprobante')
                ->schema([
                    Infolists\Components\TextEntry::make('payment_number')->label('Número de cobranza'),
                    Infolists\Components\TextEntry::make('financing.operation_number')->label('Operación'),
                    Infolists\Components\TextEntry::make('financing.client.full_name')->label('Cliente'),
                    Infolists\Components\TextEntry::make('paid_at')->label('Fecha de pago')->date('d/m/Y'),
                    Infolists\Components\TextEntry::make('amount')->label('Importe recibido')->money('ARS'),
                    Infolists\Components\TextEntry::make('payment_method')
                        ->label('Medio de pago')
                        ->formatStateUsing(fn (string $state): string => match ($state) {
                            'cash' => 'Efectivo',
                            'transfer' => 'Transferencia',
                            'debit_card' => 'Tarjeta de débito',
                            'credit_card' => 'Tarjeta de crédito',
                            'check' => 'Cheque',
                            default => 'Otro',
                        }),
                    Infolists\Components\TextEntry::make('reference')->label('Referencia')->placeholder('Sin informar'),
                    Infolists\Components\TextEntry::make('recordedBy.name')->label('Registrado por')->placeholder('Usuario eliminado'),
                    Infolists\Components\TextEntry::make('status')
                        ->label('Estado')
                        ->formatStateUsing(fn (string $state): string => match ($state) {
                            'posted' => 'Registrada',
                            'reversed' => 'Anulada',
                            default => $state,
                        })
                        ->badge(),
                    Infolists\Components\TextEntry::make('observations')->label('Observaciones')->placeholder('Sin observaciones')->columnSpanFull(),
                ])->columns(2),
            Infolists\Components\Section::make('Aplicación a cuotas')
                ->schema([
                    Infolists\Components\RepeatableEntry::make('allocations')
                        ->label('')
                        ->schema([
                            Infolists\Components\TextEntry::make('installment.number')->label('Cuota'),
                            Infolists\Components\TextEntry::make('installment.due_date')->label('Vencimiento')->date('d/m/Y'),
                            Infolists\Components\TextEntry::make('amount')->label('Importe aplicado')->money('ARS'),
                        ])->columns(3),
                ]),
            Infolists\Components\Section::make('Anulación')
                ->schema([
                    Infolists\Components\TextEntry::make('reversed_at')->label('Anulada el')->dateTime('d/m/Y H:i'),
                    Infolists\Components\TextEntry::make('reversedBy.name')->label('Anulada por'),
                    Infolists\Components\TextEntry::make('reversal_reason')->label('Motivo')->columnSpanFull(),
                ])
                ->visible(fn (FinancingPayment $record): bool => $record->isReversed()),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('paid_at', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('payment_number')->label('Cobranza')->searchable(),
                Tables\Columns\TextColumn::make('financing.operation_number')->label('Operación')->searchable(),
                Tables\Columns\TextColumn::make('financing.client.full_name')->label('Cliente')->searchable(),
                Tables\Columns\TextColumn::make('paid_at')->label('Fecha')->date('d/m/Y')->sortable(),
                Tables\Columns\TextColumn::make('amount')->label('Importe')->money('ARS')->sortable(),
                Tables\Columns\TextColumn::make('payment_method')
                    ->label('Medio')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        'cash' => 'Efectivo',
                        'transfer' => 'Transferencia',
                        'debit_card' => 'Débito',
                        'credit_card' => 'Crédito',
                        'check' => 'Cheque',
                        default => 'Otro',
                    }),
                Tables\Columns\TextColumn::make('status')
                    ->label('Estado')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => $state === 'reversed' ? 'Anulada' : 'Registrada'),
            ])
            ->actions([
                Tables\Actions\ViewAction::make()->label('Ver'),
                Tables\Actions\Action::make('reverse')
                    ->label('Anular')
                    ->color('danger')
                    ->icon('heroicon-o-no-symbol')
                    ->visible(fn (FinancingPayment $record): bool => ! $record->isReversed())
                    ->form([
                        Forms\Components\Textarea::make('reason')
                            ->label('Motivo de anulación')
                            ->required()
                            ->maxLength(2000),
                    ])
                    ->action(function (FinancingPayment $record, array $data): void {
                        $user = auth()->user();
                        abort_unless($user instanceof User && $user->isFinancingOwner(), 403);

                        app(ReverseFinancingPayment::class)->handle($record, $user, $data['reason']);

                        Notification::make()
                            ->title('Cobranza anulada')
                            ->success()
                            ->send();
                    }),
            ])
            ->bulkActions([]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListFinancingPayments::route('/'),
            'create' => Pages\CreateFinancingPayment::route('/create'),
            'view' => Pages\ViewFinancingPayment::route('/{record}'),
        ];
    }

    private static function formatFinancingOption(mixed $record): string
    {
        return data_get($record, 'operation_number').' — '.data_get($record, 'client.full_name');
    }

    /**
     * @return array<int, array{label: string, amount: string}>
     */
    private static function getAvailableInstallmentBalances(int $financingId): array
    {
        if ($financingId < 1) {
            return [];
        }

        $installments = FinancingInstallment::query()
            ->where('financing_id', $financingId)
            ->orderBy('number')
            ->get();

        $paidAmounts = DB::table('financing_payment_allocations as allocations')
            ->join('financing_payments as payments', 'payments.id', '=', 'allocations.financing_payment_id')
            ->whereIn('allocations.financing_installment_id', $installments->modelKeys())
            ->where('payments.status', 'posted')
            ->groupBy('allocations.financing_installment_id')
            ->select('allocations.financing_installment_id')
            ->selectRaw('SUM(allocations.amount) as paid_amount')
            ->get()
            ->pluck('paid_amount', 'financing_installment_id');

        $balances = [];

        foreach ($installments as $installment) {
            $installmentId = (int) $installment->getKey();
            $paidCents = (int) round((float) ($paidAmounts->get($installmentId) ?? 0) * 100);
            $totalCents = (int) round((float) $installment->getAttribute('amount') * 100);
            $balanceCents = max(0, $totalCents - $paidCents);

            if ($balanceCents === 0) {
                continue;
            }

            $balance = number_format($balanceCents / 100, 2, '.', '');
            $balances[$installmentId] = [
                'label' => \sprintf(
                    'Cuota %d — vence %s — saldo $%s',
                    $installment->getAttribute('number'),
                    $installment->getAttribute('due_date')->format('d/m/Y'),
                    number_format($balanceCents / 100, 2, ',', '.'),
                ),
                'amount' => $balance,
            ];
        }

        return $balances;
    }

    public static function getSelectedInstallmentsTotalCents(int $financingId, array $selectedInstallments): int
    {
        $balances = self::getAvailableInstallmentBalances($financingId);
        $balancesInCents = [];

        foreach ($balances as $installmentId => $balance) {
            $balancesInCents[$installmentId] = (int) round((float) $balance['amount'] * 100);
        }

        return array_sum(FinancingInstallmentAllocationPlanner::balancesForSelection(
            $balancesInCents,
            array_map('intval', $selectedInstallments),
        ));
    }

    public static function getFinancingRemainingBalanceCents(int $financingId): int
    {
        if ($financingId < 1) {
            return 0;
        }

        $financing = Financing::query()->find($financingId);

        if (! $financing) {
            return 0;
        }

        $paidCents = (int) round(
            (float) $financing->payments()->where('status', 'posted')->sum('amount') * 100,
        );
        $agreedTotalCents = (int) round((float) $financing->getAttribute('agreed_total') * 100);

        return max(0, $agreedTotalCents - $paidCents);
    }
}
