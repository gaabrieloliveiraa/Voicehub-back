<?php

namespace App\Application\SchedulingAndLessons\UseCases;

use App\Application\SchedulingAndLessons\DTOs\CreateAppointmentDTO;
use App\Domain\SchedulingAndLessons\Entities\Appointment;
use App\Domain\SchedulingAndLessons\Enums\AppointmentType;
use App\Domain\SchedulingAndLessons\Exceptions\AppointmentConflictException;
use App\Domain\SchedulingAndLessons\Exceptions\InvalidStudentReferenceException;
use App\Domain\SchedulingAndLessons\Ports\AppointmentRepositoryInterface;
use App\Domain\SchedulingAndLessons\Ports\StudentRepositoryInterface;
use App\Domain\SchedulingAndLessons\Ports\TransactionManagerInterface;
use App\Domain\SchedulingAndLessons\ValueObjects\AppointmentPeriod;

final class CreateAppointmentUseCase
{
    public function __construct(
        private readonly AppointmentRepositoryInterface $appointments,
        private readonly StudentRepositoryInterface $students,
        private readonly TransactionManagerInterface $transactions,
    ) {
    }

    public function execute(CreateAppointmentDTO $dto): Appointment
    {
        return $this->transactions->run(function () use ($dto) {
            $student = $this->students->findById($dto->tenantId, $dto->studentId);

            if ($student === null) {
                throw new InvalidStudentReferenceException("Student {$dto->studentId} does not belong to this tenant.");
            }

            $type = AppointmentType::from($dto->type);
            $period = new AppointmentPeriod($dto->date, $dto->startTime, $dto->endTime);

            $conflicts = $this->appointments->findConflicting($dto->tenantId, $period);

            if (count($conflicts) > 0) {
                throw new AppointmentConflictException('This time slot conflicts with an existing appointment.');
            }

            $appointment = Appointment::schedule($dto->tenantId, $dto->studentId, $type, $period);

            return $this->appointments->save($appointment);
        });
    }
}
