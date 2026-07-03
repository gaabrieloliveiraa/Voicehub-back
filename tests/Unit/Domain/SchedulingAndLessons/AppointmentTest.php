<?php

namespace Tests\Unit\Domain\SchedulingAndLessons;

use App\Domain\SchedulingAndLessons\Entities\Appointment;
use App\Domain\SchedulingAndLessons\Enums\AppointmentStatus;
use App\Domain\SchedulingAndLessons\Enums\AppointmentType;
use App\Domain\SchedulingAndLessons\ValueObjects\AppointmentPeriod;
use PHPUnit\Framework\TestCase;

class AppointmentTest extends TestCase
{
    public function test_schedule_creates_appointment_with_scheduled_status(): void
    {
        $period = new AppointmentPeriod('2026-08-10', '10:00', '11:00');

        $appointment = Appointment::schedule(1, 2, AppointmentType::CANTO, $period);

        $this->assertNull($appointment->id);
        $this->assertSame(1, $appointment->tenantId);
        $this->assertSame(2, $appointment->studentId);
        $this->assertSame(AppointmentType::CANTO, $appointment->type);
        $this->assertSame(AppointmentStatus::SCHEDULED, $appointment->status);
        $this->assertSame($period, $appointment->period);
    }

    public function test_reconstitute_preserves_id_and_status(): void
    {
        $period = new AppointmentPeriod('2026-08-10', '10:00', '11:00');

        $appointment = Appointment::reconstitute(99, 1, 2, AppointmentType::FONO, $period, AppointmentStatus::COMPLETED);

        $this->assertSame(99, $appointment->id);
        $this->assertSame(AppointmentType::FONO, $appointment->type);
        $this->assertSame(AppointmentStatus::COMPLETED, $appointment->status);
    }

    public function test_appointment_type_only_accepts_canto_or_fono(): void
    {
        $this->expectException(\ValueError::class);

        AppointmentType::from('BALLET');
    }
}
