<?php

namespace App\Application\SchedulingAndLessons\UseCases;

use App\Domain\SchedulingAndLessons\Ports\StudentRepositoryInterface;

final class ListStudentsUseCase
{
    public function __construct(private readonly StudentRepositoryInterface $students)
    {
    }

    /** @return \App\Domain\SchedulingAndLessons\Entities\Student[] */
    public function execute(int $tenantId): array
    {
        return $this->students->findAll($tenantId);
    }
}
