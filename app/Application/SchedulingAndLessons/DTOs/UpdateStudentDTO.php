<?php

namespace App\Application\SchedulingAndLessons\DTOs;

final class UpdateStudentDTO
{
    public function __construct(
        public readonly int $tenantId,
        public readonly int $studentId,
        public readonly string $name,
        public readonly string $email,
        public readonly ?string $phone,
    ) {
    }
}
