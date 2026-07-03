<?php

namespace App\Domain\SchedulingAndLessons\Ports;

use App\Domain\SchedulingAndLessons\Entities\Student;

interface StudentRepositoryInterface
{
    public function save(Student $student): Student;

    public function findById(int $tenantId, int $id): ?Student;

    /**
     * @return Student[]
     */
    public function findAll(int $tenantId): array;

    public function update(Student $student): Student;

    public function delete(int $tenantId, int $id): void;
}
