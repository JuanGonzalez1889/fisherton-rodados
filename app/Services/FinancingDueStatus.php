<?php

namespace App\Services;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;

class FinancingDueStatus
{
    public const OVERDUE = 'overdue';

    public const UPCOMING = 'upcoming';

    public const ON_TIME = 'on_time';

    public static function applyFilter(Builder $query, ?string $status): Builder
    {
        if (! \in_array($status, [self::OVERDUE, self::UPCOMING, self::ON_TIME], true)) {
            return $query;
        }

        $dueDate = self::nextUnpaidDueDateSql();
        $today = now()->toDateString();
        $cutoff = now()->addDays(7)->toDateString();

        $query->where('financings.status', 'active');

        return match ($status) {
            self::OVERDUE => $query->whereRaw("{$dueDate} < ?", [$today]),
            self::UPCOMING => $query
                ->whereRaw("{$dueDate} >= ?", [$today])
                ->whereRaw("{$dueDate} <= ?", [$cutoff]),
            self::ON_TIME => $query->whereRaw("{$dueDate} > ?", [$cutoff]),
        };
    }

    public static function count(string $status): int
    {
        $query = \App\Models\Financing::query();

        self::applyFilter($query, $status);

        return $query->count();
    }

    public static function categoryForDate(?CarbonInterface $dueDate): ?string
    {
        if ($dueDate === null) {
            return null;
        }

        $date = $dueDate->toDateString();

        if ($date < now()->toDateString()) {
            return self::OVERDUE;
        }

        if ($date <= now()->addDays(7)->toDateString()) {
            return self::UPCOMING;
        }

        return self::ON_TIME;
    }

    public static function nextUnpaidDueDateSubquery(): QueryBuilder
    {
        return DB::table('financing_installments as due_installment')
            ->select('due_installment.due_date')
            ->whereColumn('due_installment.financing_id', 'financings.id')
            ->whereRaw(
                "due_installment.amount > COALESCE((
                    SELECT SUM(due_allocation.amount)
                    FROM financing_payment_allocations AS due_allocation
                    INNER JOIN financing_payments AS due_payment
                        ON due_payment.id = due_allocation.financing_payment_id
                    WHERE due_allocation.financing_installment_id = due_installment.id
                        AND due_payment.status = 'posted'
                ), 0)",
            )
            ->orderBy('due_installment.number')
            ->limit(1);
    }

    private static function nextUnpaidDueDateSql(): string
    {
        return '('.self::nextUnpaidDueDateSubquery()->toSql().')';
    }
}
