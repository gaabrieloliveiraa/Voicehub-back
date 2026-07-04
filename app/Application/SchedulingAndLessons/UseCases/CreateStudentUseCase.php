<?php

namespace App\Application\SchedulingAndLessons\UseCases;

use App\Application\SchedulingAndLessons\DTOs\CreateStudentDTO;
use App\Domain\SchedulingAndLessons\Entities\Student;
use App\Domain\SchedulingAndLessons\Ports\StudentRepositoryInterface;

final class CreateStudentUseCase
{
    public function __construct(private readonly StudentRepositoryInterface $students)
    {
    }

    public function execute(CreateStudentDTO $dto): Student
    {
        return $this->students->save(Student::register($dto->tenantId, $dto->name, $dto->email, $dto->phone));
    }
}
