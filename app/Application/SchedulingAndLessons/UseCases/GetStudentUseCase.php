<?php

namespace App\Application\SchedulingAndLessons\UseCases;

use App\Domain\SchedulingAndLessons\Entities\Student;
use App\Domain\SchedulingAndLessons\Exceptions\StudentNotFoundException;
use App\Domain\SchedulingAndLessons\Ports\StudentRepositoryInterface;

final class GetStudentUseCase
{
    public function __construct(private readonly StudentRepositoryInterface $students)
    {
    }

    public function execute(int $tenantId, int $studentId): Student
    {
        $student = $this->students->findById($tenantId, $studentId);

        if ($student === null) {
            throw new StudentNotFoundException("Student {$studentId} not found.");
        }

        return $student;
    }
}
