<?php

namespace Tests\Unit;

use App\Models\Financing;
use App\Services\FinancingDueStatus;
use Carbon\Carbon;
use Tests\TestCase;

class FinancingDueStatusTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-03-10 12:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_it_classifies_past_due_dates_as_overdue(): void
    {
        $this->assertSame(
            FinancingDueStatus::OVERDUE,
            FinancingDueStatus::categoryForDate(Carbon::parse('2026-03-09')),
        );
    }

    public function test_it_includes_today_and_the_seventh_day_in_upcoming(): void
    {
        $this->assertSame(
            FinancingDueStatus::UPCOMING,
            FinancingDueStatus::categoryForDate(Carbon::parse('2026-03-10')),
        );
        $this->assertSame(
            FinancingDueStatus::UPCOMING,
            FinancingDueStatus::categoryForDate(Carbon::parse('2026-03-17')),
        );
    }

    public function test_it_classifies_dates_after_seven_days_as_on_time(): void
    {
        $this->assertSame(
            FinancingDueStatus::ON_TIME,
            FinancingDueStatus::categoryForDate(Carbon::parse('2026-03-18')),
        );
    }

    public function test_it_builds_an_upcoming_filter_from_the_next_unpaid_installment(): void
    {
        $query = FinancingDueStatus::applyFilter(
            Financing::query(),
            FinancingDueStatus::UPCOMING,
        );

        $this->assertStringContainsString('financing_installments', $query->toSql());
        $this->assertSame([
            'active',
            '2026-03-10',
            '2026-03-17',
        ], $query->getBindings());
    }
}
