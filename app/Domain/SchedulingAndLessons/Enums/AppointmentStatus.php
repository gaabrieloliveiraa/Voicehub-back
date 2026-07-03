<?php

namespace App\Domain\SchedulingAndLessons\Enums;

enum AppointmentStatus: string
{
    case SCHEDULED = 'SCHEDULED';
    case COMPLETED = 'COMPLETED';
    case CANCELED = 'CANCELED';
}
