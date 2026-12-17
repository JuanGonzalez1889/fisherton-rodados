<?php

namespace App\Mail;

use Carbon\CarbonImmutable;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class FinancingInstallmentSummary extends Mailable
{
    use Queueable, SerializesModels;

    /**
     * @param  array<int, array{clientName: string, operationNumber: string, installmentNumber: int, dueDate: mixed, remainingAmount: float}>  $installments
     */
    public function __construct(
        public string $reminderType,
        public CarbonImmutable $dueDate,
        public array $installments,
    ) {}

    public function build(): static
    {
        $subject = $this->reminderType === 'three_days_overdue'
            ? 'Resumen de cuotas vencidas - '.count($this->installments)
            : 'Vencimientos de hoy - '.count($this->installments);

        return $this->subject($subject)
            ->view('emails.financing-installment-summary');
    }
}
