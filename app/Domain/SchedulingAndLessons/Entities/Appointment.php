<?php

namespace App\Domain\SchedulingAndLessons\Entities;

use App\Domain\SchedulingAndLessons\Enums\AppointmentStatus;
use App\Domain\SchedulingAndLessons\Enums\AppointmentType;
use App\Domain\SchedulingAndLessons\ValueObjects\AppointmentPeriod;

final class Appointment
{
    private function __construct(
        public readonly ?int $id,
        public readonly int $tenantId,
        public readonly int $studentId,
        public readonly AppointmentType $type,
        public readonly AppointmentPeriod $period,
        public readonly AppointmentStatus $status,
    ) {
    }

    public static function schedule(
        int $tenantId,
        int $studentId,
        AppointmentType $type,
        AppointmentPeriod $period,
    ): self {
        return new self(null, $tenantId, $studentId, $type, $period, AppointmentStatus::SCHEDULED);
    }

    public static function reconstitute(
        int $id,
        int $tenantId,
        int $studentId,
        AppointmentType $type,
        AppointmentPeriod $period,
        AppointmentStatus $status,
    ): self {
        return new self($id, $tenantId, $studentId, $type, $period, $status);
    }
}
