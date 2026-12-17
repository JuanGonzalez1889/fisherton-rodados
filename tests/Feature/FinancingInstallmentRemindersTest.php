<?php

namespace Tests\Feature;

use App\Mail\FinancingInstallmentReminder;
use App\Mail\FinancingInstallmentSummary;
use App\Models\FinanceClient;
use App\Models\Financing;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class FinancingInstallmentRemindersTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_sends_client_reminders_and_one_grouped_admin_email_per_daily_summary(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 17)->setTime(9, 0));
        config(['financing.reminder_admin_email' => 'admin@example.test']);
        Mail::fake();

        User::query()->create([
            'name' => 'Administrador',
            'email' => 'admin@example.test',
            'password' => 'password',
            'role' => 'admin',
        ]);

        $this->createFinancingWithInstallment('cliente-hoy-1@example.test', '2026-12-17', 'FIN-1001');
        $this->createFinancingWithInstallment('cliente-hoy-2@example.test', '2026-12-17', 'FIN-1002');
        $this->createFinancingWithInstallment('cliente-mora@example.test', '2026-12-14', 'FIN-1003');
        $this->createFinancingWithInstallment('cliente-proximo@example.test', '2026-12-20', 'FIN-1004');

        Artisan::call('financings:send-installment-reminders');

        Mail::assertSent(FinancingInstallmentReminder::class, 4);
        Mail::assertSent(FinancingInstallmentSummary::class, 2);
        Mail::assertSent(
            FinancingInstallmentSummary::class,
            fn (FinancingInstallmentSummary $mail): bool => $mail->reminderType === 'due_today'
                && \count($mail->installments) === 2,
        );
        Mail::assertSent(
            FinancingInstallmentSummary::class,
            fn (FinancingInstallmentSummary $mail): bool => $mail->reminderType === 'three_days_overdue'
                && \count($mail->installments) === 1,
        );

        Artisan::call('financings:send-installment-reminders');

        Mail::assertSent(FinancingInstallmentReminder::class, 4);
        Mail::assertSent(FinancingInstallmentSummary::class, 2);
    }

    private function createFinancingWithInstallment(string $email, string $dueDate, string $operationNumber): void
    {
        $client = FinanceClient::query()->create([
            'first_name' => 'Cliente',
            'last_name' => $operationNumber,
            'email' => $email,
        ]);

        $financing = Financing::query()->create([
            'operation_number' => $operationNumber,
            'finance_client_id' => $client->getKey(),
            'granted_at' => '2026-01-01',
            'principal_amount' => 100_000,
            'financed_amount' => 100_000,
            'payment_frequency' => 'monthly',
            'status' => 'active',
        ]);

        $financing->installments()->create([
            'number' => 1,
            'due_date' => $dueDate,
            'amount' => 100_000,
        ]);
    }
}
