<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Resumen de vencimientos</title>
</head>
<body style="font-family: Arial, sans-serif; color: #222; line-height: 1.5;">
    @if ($reminderType === 'three_days_overdue')
        <p>Estas financiaciones tienen cuotas que llevan 3 días vencidas y todavía registran saldo pendiente:</p>
    @else
        <p>Estas son las cuotas que vencen hoy, {{ $dueDate->format('d/m/Y') }}:</p>
    @endif

    <table style="width: 100%; border-collapse: collapse; margin: 20px 0;">
        <thead>
            <tr>
                <th style="border: 1px solid #ccc; padding: 8px; text-align: left;">Cliente</th>
                <th style="border: 1px solid #ccc; padding: 8px; text-align: left;">Operación</th>
                <th style="border: 1px solid #ccc; padding: 8px; text-align: left;">Cuota</th>
                <th style="border: 1px solid #ccc; padding: 8px; text-align: left;">Vencimiento</th>
                <th style="border: 1px solid #ccc; padding: 8px; text-align: right;">Saldo pendiente</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($installments as $installment)
                <tr>
                    <td style="border: 1px solid #ccc; padding: 8px;">{{ $installment['clientName'] }}</td>
                    <td style="border: 1px solid #ccc; padding: 8px;">{{ $installment['operationNumber'] }}</td>
                    <td style="border: 1px solid #ccc; padding: 8px;">{{ $installment['installmentNumber'] }}</td>
                    <td style="border: 1px solid #ccc; padding: 8px;">{{ $installment['dueDate']->format('d/m/Y') }}</td>
                    <td style="border: 1px solid #ccc; padding: 8px; text-align: right;">ARS {{ number_format($installment['remainingAmount'], 2, ',', '.') }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <p>Total de cuotas: {{ count($installments) }}</p>
    <p>Fisherton Rodados</p>
</body>
</html>
