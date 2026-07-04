<?php

namespace Tests\Support\SchedulingAndLessons;

use App\Domain\SchedulingAndLessons\Entities\Student;
use App\Domain\SchedulingAndLessons\Ports\StudentRepositoryInterface;

final class InMemoryStudentRepository implements StudentRepositoryInterface
{
    /** @var Student[] */
    public array $stored = [];

    public function save(Student $student): Student
    {
        $this->stored[] = $student;

        return $student;
    }

    public function findById(int $tenantId, int $id): ?Student
    {
        foreach ($this->stored as $student) {
            if ($student->tenantId === $tenantId && $student->id === $id) {
                return $student;
            }
        }

        return null;
    }

    public function findAll(int $tenantId): array
    {
        return array_values(array_filter($this->stored, fn (Student $s) => $s->tenantId === $tenantId));
    }

    public function update(Student $student): Student
    {
        foreach ($this->stored as $key => $existing) {
            if ($existing->id === $student->id) {
                $this->stored[$key] = $student;
            }
        }

        return $student;
    }

    public function delete(int $tenantId, int $id): void
    {
        $this->stored = array_values(array_filter(
            $this->stored,
            fn (Student $s) => !($s->tenantId === $tenantId && $s->id === $id),
        ));
    }
}
