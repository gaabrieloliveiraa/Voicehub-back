<?php

namespace App\Domain\SchedulingAndLessons\ValueObjects;

use App\Domain\SchedulingAndLessons\Exceptions\InvalidPeriodException;
use DateTimeImmutable;

final class AppointmentPeriod
{
    private readonly DateTimeImmutable $date;
    private readonly DateTimeImmutable $startsAt;
    private readonly DateTimeImmutable $endsAt;
    private readonly string $startTime;
    private readonly string $endTime;

    public function __construct(string $date, string $startTime, string $endTime)
    {
        $this->date = new DateTimeImmutable($date);
        $this->startsAt = new DateTimeImmutable("{$date} {$startTime}");
        $this->endsAt = new DateTimeImmutable("{$date} {$endTime}");
        $this->startTime = $startTime;
        $this->endTime = $endTime;

        if ($this->endsAt <= $this->startsAt) {
            throw new InvalidPeriodException('End time must be after start time.');
        }
    }

    public function getDate(): string
    {
        return $this->date->format('Y-m-d');
    }

    public function getStartTime(): string
    {
        return $this->startTime;
    }

    public function getEndTime(): string
    {
        return $this->endTime;
    }

    public function overlaps(self $other): bool
    {
        if ($this->getDate() !== $other->getDate()) {
            return false;
        }

        return $this->startsAt < $other->endsAt && $other->startsAt < $this->endsAt;
    }
}
