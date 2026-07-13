<?php

namespace Tests\Unit\Application\SchedulingAndLessons;

use App\Application\SchedulingAndLessons\UseCases\ListAppointmentsUseCase;
use App\Domain\SchedulingAndLessons\Entities\Appointment;
use App\Domain\SchedulingAndLessons\Enums\AppointmentType;
use App\Domain\SchedulingAndLessons\ValueObjects\AppointmentPeriod;
use PHPUnit\Framework\TestCase;
use Tests\Support\SchedulingAndLessons\InMemoryAppointmentRepository;

class ListAppointmentsUseCaseTest extends TestCase
{
    public function test_delegates_to_repository_and_returns_its_result(): void
    {
        $appointments = new InMemoryAppointmentRepository();
        $appointments->stored[] = Appointment::reconstitute(
            1,
            1,
            5,
            AppointmentType::CANTO,
            new AppointmentPeriod('2026-09-15', '10:00', '11:00'),
            \App\Domain\SchedulingAndLessons\Enums\AppointmentStatus::SCHEDULED,
        );
        $useCase = new ListAppointmentsUseCase($appointments);

        $result = $useCase->execute(1, 2026, 9);

        $this->assertCount(1, $result);
        $this->assertSame(1, $result[0]->id);
    }

    public function test_returns_empty_array_when_nothing_matches(): void
    {
        $useCase = new ListAppointmentsUseCase(new InMemoryAppointmentRepository());

        $result = $useCase->execute(1, 2026, 9);

        $this->assertSame([], $result);
    }
}
