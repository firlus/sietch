<?php

namespace Tests\Unit;

use App\Enums\RecurrenceMode;
use App\Support\Recurrence;
use Carbon\CarbonImmutable;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class RecurrenceTest extends TestCase
{
    public function test_presets_and_rrules_are_normalized(): void
    {
        $this->assertSame('FREQ=WEEKLY;BYDAY=MO,TU,WE,TH,FR', Recurrence::normalize('weekdays'));
        $this->assertSame('FREQ=WEEKLY;BYDAY=MO', Recurrence::normalize('RRULE:freq=weekly;byday=MO'));
        $this->assertFalse(Recurrence::isValid('manchmal'));
    }

    public function test_rules_without_future_occurrences_are_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Recurrence::normalize('FREQ=DAILY;COUNT=1');
    }

    public function test_fixed_mode_follows_the_schedule_from_the_due_date(): void
    {
        $next = Recurrence::nextDate('FREQ=WEEKLY;BYDAY=MO', RecurrenceMode::Fixed, CarbonImmutable::parse('2026-12-07'), CarbonImmutable::parse('2026-12-08'), CarbonImmutable::parse('2026-12-08'));

        $this->assertSame('2026-12-14', $next->format('Y-m-d'));
    }

    public function test_fixed_mode_skips_occurrences_in_the_past(): void
    {
        $next = Recurrence::nextDate('FREQ=DAILY', RecurrenceMode::Fixed, CarbonImmutable::parse('2026-11-01'), CarbonImmutable::parse('2026-12-08'), CarbonImmutable::parse('2026-12-08'));

        $this->assertSame('2026-12-08', $next->format('Y-m-d'));
    }

    public function test_after_completion_counts_from_the_completion_day(): void
    {
        $next = Recurrence::nextDate('FREQ=WEEKLY;INTERVAL=2', RecurrenceMode::AfterCompletion, CarbonImmutable::parse('2026-11-01'), CarbonImmutable::parse('2026-12-08'), CarbonImmutable::parse('2026-12-08'));

        $this->assertSame('2026-12-22', $next->format('Y-m-d'));
    }

    public function test_monthly_rules_handle_month_ends(): void
    {
        $next = Recurrence::nextDate('FREQ=MONTHLY;BYMONTHDAY=-1', RecurrenceMode::Fixed, CarbonImmutable::parse('2027-01-31'), CarbonImmutable::parse('2027-01-31'), CarbonImmutable::parse('2027-01-31'));

        $this->assertSame('2027-02-28', $next->format('Y-m-d'));
    }

    public function test_rules_are_described_in_german(): void
    {
        $this->assertSame('Wöchentlich', Recurrence::describe('FREQ=WEEKLY'));
        $this->assertNull(Recurrence::describe(null));
    }
}
