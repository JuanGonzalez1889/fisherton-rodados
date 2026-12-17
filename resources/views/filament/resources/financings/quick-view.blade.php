<div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
    <div>
        <p class="text-sm text-gray-500 dark:text-gray-400">Cliente</p>
        <p class="font-medium text-gray-950 dark:text-white">{{ $record->client?->full_name ?? 'Sin cliente' }}</p>
    </div>
    <div>
        <p class="text-sm text-gray-500 dark:text-gray-400">Teléfono</p>
        <p class="font-medium text-gray-950 dark:text-white">
            {{ $record->client?->whatsapp ?: ($record->client?->phone ?: 'Sin informar') }}
        </p>
    </div>
    <div>
        <p class="text-sm text-gray-500 dark:text-gray-400">Operación</p>
        <p class="font-medium text-gray-950 dark:text-white">{{ $record->operation_number }}</p>
    </div>
    <div>
        <p class="text-sm text-gray-500 dark:text-gray-400">Fecha de otorgamiento</p>
        <p class="font-medium text-gray-950 dark:text-white">{{ $record->granted_at?->format('d/m/Y') ?? 'Sin informar' }}</p>
    </div>
    <div>
        <p class="text-sm text-gray-500 dark:text-gray-400">Capital</p>
        <p class="font-medium text-gray-950 dark:text-white">
            $ {{ number_format((float) $record->financed_amount, 2, ',', '.') }}
        </p>
    </div>
    <div>
        <p class="text-sm text-gray-500 dark:text-gray-400">Saldo pendiente</p>
        <p class="font-medium text-gray-950 dark:text-white">
            $ {{ number_format($record->remaining_balance, 2, ',', '.') }}
        </p>
    </div>
    <div>
        <p class="text-sm text-gray-500 dark:text-gray-400">Estado</p>
        <p class="font-medium text-gray-950 dark:text-white">{{ $record->displayStatus() }}</p>
    </div>
    @if ($installment)
        <div class="sm:col-span-2">
            <p class="text-sm text-gray-500 dark:text-gray-400">Próxima cuota pendiente</p>
            <p class="font-medium text-gray-950 dark:text-white">
                Cuota {{ $installment->number }} · Vence {{ $installment->due_date?->format('d/m/Y') }}
                · $ {{ number_format($installmentAmount, 2, ',', '.') }}
            </p>
        </div>
    @endif
</div>
