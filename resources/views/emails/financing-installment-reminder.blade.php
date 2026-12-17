<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Recordatorio de cuota</title>
</head>
<body style="font-family: Arial, sans-serif; color: #222; line-height: 1.5;">
    @php
        $clientName = $financing->client?->getFullNameAttribute() ?: 'cliente';
        $isOverdue = $reminderType === 'three_days_overdue';
    @endphp

    <p>Hola {{ $clientName }},</p>

    @if ($reminderType === 'three_days_before')
        <p>Te recordamos que dentro de 3 días vence una cuota de tu financiación.</p>
    @elseif ($reminderType === 'due_today')
        <p>Te recordamos que hoy vence una cuota de tu financiación.</p>
    @else
        <p>Te informamos que una cuota de tu financiación venció y todavía registra un saldo pendiente. Por favor, regularizá el pago.</p>
    @endif

    <table style="border-collapse: collapse; margin: 20px 0;">
        <tr><td style="padding: 6px 12px 6px 0;"><strong>Operación:</strong></td><td>{{ $financing->getAttribute('operation_number') }}</td></tr>
        <tr><td style="padding: 6px 12px 6px 0;"><strong>Cuota:</strong></td><td>{{ $installment->getAttribute('number') }}</td></tr>
        <tr><td style="padding: 6px 12px 6px 0;"><strong>Vencimiento:</strong></td><td>{{ $installment->getAttribute('due_date')->format('d/m/Y') }}</td></tr>
        <tr><td style="padding: 6px 12px 6px 0;"><strong>{{ $isOverdue ? 'Saldo pendiente' : 'Importe pendiente' }}:</strong></td><td>ARS {{ number_format($remainingAmount, 2, ',', '.') }}</td></tr>
    </table>

    <p>Si ya realizaste el pago, podés desestimar este mensaje. Ante cualquier consulta, comunicate con Fisherton Rodados.</p>
    <p>Saludos,<br>Fisherton Rodados</p>
</body>
</html>
