<?php

namespace App\Application\SchedulingAndLessons\UseCases;

use App\Application\SchedulingAndLessons\DTOs\UpdateStudentDTO;
use App\Domain\SchedulingAndLessons\Entities\Student;
use App\Domain\SchedulingAndLessons\Exceptions\StudentNotFoundException;
use App\Domain\SchedulingAndLessons\Ports\StudentRepositoryInterface;

final class UpdateStudentUseCase
{
    public function __construct(private readonly StudentRepositoryInterface $students)
    {
    }

    public function execute(UpdateStudentDTO $dto): Student
    {
        $existing = $this->students->findById($dto->tenantId, $dto->studentId);

        if ($existing === null) {
            throw new StudentNotFoundException("Student {$dto->studentId} not found.");
        }

        return $this->students->update($existing->withUpdatedDetails($dto->name, $dto->email, $dto->phone));
    }
}
