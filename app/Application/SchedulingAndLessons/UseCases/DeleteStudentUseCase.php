<?php

namespace App\Application\SchedulingAndLessons\UseCases;

use App\Domain\SchedulingAndLessons\Exceptions\StudentNotFoundException;
use App\Domain\SchedulingAndLessons\Ports\StudentRepositoryInterface;

final class DeleteStudentUseCase
{
    public function __construct(private readonly StudentRepositoryInterface $students)
    {
    }

    public function execute(int $tenantId, int $studentId): void
    {
        if ($this->students->findById($tenantId, $studentId) === null) {
            throw new StudentNotFoundException("Student {$studentId} not found.");
        }

        $this->students->delete($tenantId, $studentId);
    }
}
