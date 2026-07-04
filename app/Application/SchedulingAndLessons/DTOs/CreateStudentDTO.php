<?php

namespace App\Application\SchedulingAndLessons\DTOs;

final class CreateStudentDTO
{
    public function __construct(
        public readonly int $tenantId,
        public readonly string $name,
        public readonly string $email,
        public readonly ?string $phone,
    ) {
    }
}
