<?php

namespace App\Mail;

use App\Models\Financing;
use App\Models\FinancingInstallment;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class FinancingInstallmentReminder extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public Financing $financing,
        public FinancingInstallment $installment,
        public string $reminderType,
        public float $remainingAmount,
    ) {}

    public function build(): static
    {
        $subject = match ($this->reminderType) {
            'three_days_before' => 'Recordatorio: tu cuota vence en 3 días',
            'due_today' => 'Recordatorio: tu cuota vence hoy',
            'three_days_overdue' => 'Aviso: tenés una cuota vencida',
            default => 'Recordatorio de cuota - Fisherton Rodados',
        };

        return $this->subject($subject)
            ->view('emails.financing-installment-reminder');
    }
}
