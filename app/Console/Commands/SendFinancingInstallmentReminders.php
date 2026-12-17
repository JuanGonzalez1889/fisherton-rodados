<?php

namespace App\Console\Commands;

use App\Mail\FinancingInstallmentReminder;
use App\Mail\FinancingInstallmentSummary;
use App\Models\FinancingInstallment;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

class SendFinancingInstallmentReminders extends Command
{
    protected $signature = 'financings:send-installment-reminders';

    protected $description = 'Envía recordatorios de cuotas a clientes y administradores';

    public function handle(): int
    {
        $today = CarbonImmutable::today(config('app.timezone'));
        $reminders = [
            'three_days_before' => $today->addDays(3),
            'due_today' => $today,
            'three_days_overdue' => $today->subDays(3),
        ];

        foreach ($reminders as $type => $dueDate) {
            $installments = $this->unpaidInstallmentsDueOn($dueDate);

            foreach ($installments as $installment) {
                $client = $installment->financing->client;
                $email = trim((string) $client?->getAttribute('email'));

                if ($email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
                    Log::warning('Se omitió un recordatorio de cuota porque el cliente no tiene un email válido.', [
                        'financing_installment_id' => $installment->getKey(),
                        'financing_id' => $installment->financing->getKey(),
                    ]);

                    continue;
                }

                $this->sendOnce(
                    "client:{$installment->getKey()}:{$type}",
                    fn () => Mail::to($email)->send(new FinancingInstallmentReminder(
                        $installment->financing,
                        $installment,
                        $type,
                        $this->remainingAmount($installment),
                    )),
                );
            }
        }

        $this->sendAdministratorSummary(
            'due_today',
            $today,
            $this->unpaidInstallmentsDueOn($today),
        );

        $this->sendAdministratorSummary(
            'three_days_overdue',
            $today->subDays(3),
            $this->unpaidInstallmentsDueOn($today->subDays(3)),
        );

        $this->info('Se procesaron los recordatorios de cuotas pendientes.');

        return self::SUCCESS;
    }

    /**
     * @return \Illuminate\Database\Eloquent\Collection<int, FinancingInstallment>
     */
    private function unpaidInstallmentsDueOn(CarbonImmutable $dueDate): \Illuminate\Database\Eloquent\Collection
    {
        return FinancingInstallment::query()
            ->whereDate('due_date', $dueDate->toDateString())
            ->whereHas('financing', fn (Builder $query): Builder => $query->where('status', 'active'))
            ->with(['financing.client'])
            ->withSum([
                'paymentAllocations as posted_payment_allocations_sum_amount' => fn (Builder $query): Builder => $query
                    ->whereHas('payment', fn (Builder $paymentQuery): Builder => $paymentQuery
                        ->where('status', 'posted')),
            ], 'amount')
            ->get()
            ->filter(fn (FinancingInstallment $installment): bool => $this->remainingAmount($installment) > 0)
            ->values();
    }

    private function remainingAmount(FinancingInstallment $installment): float
    {
        $amountCents = (int) round((float) $installment->getAttribute('amount') * 100);
        $paidCents = (int) round(
            (float) ($installment->getAttribute('posted_payment_allocations_sum_amount') ?? 0) * 100,
        );

        return max(0, $amountCents - $paidCents) / 100;
    }

    /**
     * @param  \Illuminate\Database\Eloquent\Collection<int, FinancingInstallment>  $installments
     */
    private function sendAdministratorSummary(
        string $type,
        CarbonImmutable $dueDate,
        \Illuminate\Database\Eloquent\Collection $installments,
    ): void {
        if ($installments->isEmpty()) {
            return;
        }

        $adminEmail = trim((string) config('financing.reminder_admin_email'));

        if ($adminEmail === '' || filter_var($adminEmail, FILTER_VALIDATE_EMAIL) === false) {
            Log::warning('No se pudo enviar el resumen de vencimientos porque falta configurar un email administrador válido.');

            return;
        }

        $isAdmin = User::query()
            ->where('role', 'admin')
            ->where('email', $adminEmail)
            ->exists();

        if (! $isAdmin) {
            Log::warning('No se pudo enviar el resumen de vencimientos porque el email configurado no pertenece a un usuario administrador.');

            return;
        }

        $rows = $installments->map(fn (FinancingInstallment $installment): array => [
            'clientName' => $installment->financing->client?->getFullNameAttribute() ?? 'Cliente sin nombre',
            'operationNumber' => $installment->financing->getAttribute('operation_number'),
            'installmentNumber' => $installment->getAttribute('number'),
            'dueDate' => $installment->getAttribute('due_date'),
            'remainingAmount' => $this->remainingAmount($installment),
        ])->all();

        $dateKey = $dueDate->toDateString();

        $this->sendOnce(
            "admin:{$type}:{$dateKey}",
            fn () => Mail::to($adminEmail)->send(new FinancingInstallmentSummary($type, $dueDate, $rows)),
        );
    }

    private function sendOnce(string $key, callable $send): void
    {
        $now = now();
        $inserted = DB::table('financing_reminder_deliveries')->insertOrIgnore([
            'deduplication_key' => $key,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        if (! $inserted) {
            $delivery = DB::table('financing_reminder_deliveries')
                ->where('deduplication_key', $key)
                ->first();

            if ($delivery === null || $delivery->sent_at !== null) {
                return;
            }

            if (CarbonImmutable::parse($delivery->updated_at)->greaterThan($now->subMinutes(30))) {
                return;
            }

            DB::table('financing_reminder_deliveries')
                ->where('deduplication_key', $key)
                ->update(['updated_at' => $now]);
        }

        try {
            $send();

            DB::table('financing_reminder_deliveries')
                ->where('deduplication_key', $key)
                ->update([
                    'sent_at' => now(),
                    'updated_at' => now(),
                ]);
        } catch (Throwable $exception) {
            DB::table('financing_reminder_deliveries')
                ->where('deduplication_key', $key)
                ->whereNull('sent_at')
                ->delete();

            throw $exception;
        }
    }
}
