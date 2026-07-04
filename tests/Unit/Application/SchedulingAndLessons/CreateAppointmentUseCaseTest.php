<?php

namespace Tests\Unit\Application\SchedulingAndLessons;

use App\Application\SchedulingAndLessons\DTOs\CreateAppointmentDTO;
use App\Application\SchedulingAndLessons\UseCases\CreateAppointmentUseCase;
use App\Domain\SchedulingAndLessons\Entities\Appointment;
use App\Domain\SchedulingAndLessons\Entities\Student;
use App\Domain\SchedulingAndLessons\Enums\AppointmentStatus;
use App\Domain\SchedulingAndLessons\Enums\AppointmentType;
use App\Domain\SchedulingAndLessons\Exceptions\AppointmentConflictException;
use App\Domain\SchedulingAndLessons\Exceptions\InvalidStudentReferenceException;
use App\Domain\SchedulingAndLessons\ValueObjects\AppointmentPeriod;
use PHPUnit\Framework\TestCase;
use Tests\Support\SchedulingAndLessons\InMemoryAppointmentRepository;
use Tests\Support\SchedulingAndLessons\InMemoryStudentRepository;
use Tests\Support\SchedulingAndLessons\PassthroughTransactionManager;

class CreateAppointmentUseCaseTest extends TestCase
{
    private function makeUseCase(InMemoryAppointmentRepository $appointments, InMemoryStudentRepository $students): CreateAppointmentUseCase
    {
        return new CreateAppointmentUseCase($appointments, $students, new PassthroughTransactionManager());
    }

    public function test_creates_appointment_when_no_conflict(): void
    {
        $students = new InMemoryStudentRepository();
        $students->stored[] = Student::reconstitute(5, 1, 'Ana', 'ana@example.com', null);
        $appointments = new InMemoryAppointmentRepository();
        $useCase = $this->makeUseCase($appointments, $students);

        $result = $useCase->execute(new CreateAppointmentDTO(1, 5, 'CANTO', '2026-09-01', '10:00', '11:00'));

        $this->assertSame(1, $result->id);
        $this->assertCount(1, $appointments->stored);
    }

    public function test_throws_when_student_does_not_belong_to_tenant(): void
    {
        $this->expectException(InvalidStudentReferenceException::class);

        $useCase = $this->makeUseCase(new InMemoryAppointmentRepository(), new InMemoryStudentRepository());

        $useCase->execute(new CreateAppointmentDTO(1, 999, 'CANTO', '2026-09-01', '10:00', '11:00'));
    }

    public function test_throws_when_time_slot_conflicts(): void
    {
        $students = new InMemoryStudentRepository();
        $students->stored[] = Student::reconstitute(5, 1, 'Ana', 'ana@example.com', null);
        $appointments = new InMemoryAppointmentRepository();
        $appointments->stored[] = Appointment::reconstitute(
            10,
            1,
            5,
            AppointmentType::CANTO,
            new AppointmentPeriod('2026-09-01', '10:00', '11:00'),
            AppointmentStatus::SCHEDULED,
        );
        $useCase = $this->makeUseCase($appointments, $students);

        $this->expectException(AppointmentConflictException::class);

        $useCase->execute(new CreateAppointmentDTO(1, 5, 'CANTO', '2026-09-01', '10:30', '11:30'));
    }

    public function test_does_not_conflict_with_other_tenants_appointments(): void
    {
        $students = new InMemoryStudentRepository();
        $students->stored[] = Student::reconstitute(5, 1, 'Ana', 'ana@example.com', null);
        $appointments = new InMemoryAppointmentRepository();
        $appointments->stored[] = Appointment::reconstitute(
            10,
            2,
            5,
            AppointmentType::CANTO,
            new AppointmentPeriod('2026-09-01', '10:00', '11:00'),
            AppointmentStatus::SCHEDULED,
        );
        $useCase = $this->makeUseCase($appointments, $students);

        $result = $useCase->execute(new CreateAppointmentDTO(1, 5, 'CANTO', '2026-09-01', '10:00', '11:00'));

        $this->assertNotNull($result->id);
    }
}
