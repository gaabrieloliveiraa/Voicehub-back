<?php

namespace Tests\Unit\Domain\SchedulingAndLessons;

use App\Domain\SchedulingAndLessons\Exceptions\InvalidPeriodException;
use App\Domain\SchedulingAndLessons\ValueObjects\AppointmentPeriod;
use PHPUnit\Framework\TestCase;

class AppointmentPeriodTest extends TestCase
{
    public function test_rejects_end_time_before_start_time(): void
    {
        $this->expectException(InvalidPeriodException::class);

        new AppointmentPeriod('2026-08-10', '11:00', '10:00');
    }

    public function test_rejects_equal_start_and_end_time(): void
    {
        $this->expectException(InvalidPeriodException::class);

        new AppointmentPeriod('2026-08-10', '10:00', '10:00');
    }

    public function test_exposes_date_and_times(): void
    {
        $period = new AppointmentPeriod('2026-08-10', '10:00', '11:00');

        $this->assertSame('2026-08-10', $period->getDate());
        $this->assertSame('10:00', $period->getStartTime());
        $this->assertSame('11:00', $period->getEndTime());
    }

    public function test_does_not_overlap_on_different_dates(): void
    {
        $a = new AppointmentPeriod('2026-08-10', '10:00', '11:00');
        $b = new AppointmentPeriod('2026-08-11', '10:00', '11:00');

        $this->assertFalse($a->overlaps($b));
    }

    public function test_does_not_overlap_when_adjacent(): void
    {
        $a = new AppointmentPeriod('2026-08-10', '10:00', '11:00');
        $b = new AppointmentPeriod('2026-08-10', '11:00', '12:00');

        $this->assertFalse($a->overlaps($b));
    }

    public function test_overlaps_when_partially_intersecting(): void
    {
        $a = new AppointmentPeriod('2026-08-10', '10:00', '11:00');
        $b = new AppointmentPeriod('2026-08-10', '10:30', '11:30');

        $this->assertTrue($a->overlaps($b));
    }

    public function test_overlaps_when_one_contains_the_other(): void
    {
        $a = new AppointmentPeriod('2026-08-10', '09:00', '12:00');
        $b = new AppointmentPeriod('2026-08-10', '10:00', '11:00');

        $this->assertTrue($a->overlaps($b));
    }
}
