<?php

namespace App\Application\SchedulingAndLessons\DTOs;

final class CreateAppointmentDTO
{
    public function __construct(
        public readonly int $tenantId,
        public readonly int $studentId,
        public readonly string $type,
        public readonly string $date,
        public readonly string $startTime,
        public readonly string $endTime,
    ) {
    }
}
