<?php

namespace App\Domain\SchedulingAndLessons\Entities;

use App\Domain\SchedulingAndLessons\Exceptions\InvalidStudentDataException;

final class Student
{
    private function __construct(
        public readonly ?int $id,
        public readonly int $tenantId,
        public readonly string $name,
        public readonly string $email,
        public readonly ?string $phone,
    ) {
    }

    public static function register(int $tenantId, string $name, string $email, ?string $phone = null): self
    {
        $name = trim($name);
        $email = trim($email);

        if ($name === '') {
            throw new InvalidStudentDataException('Name is required.');
        }

        if ($email === '') {
            throw new InvalidStudentDataException('Email is required.');
        }

        return new self(null, $tenantId, $name, $email, $phone);
    }

    public static function reconstitute(int $id, int $tenantId, string $name, string $email, ?string $phone): self
    {
        return new self($id, $tenantId, $name, $email, $phone);
    }

    public function withUpdatedDetails(string $name, string $email, ?string $phone): self
    {
        $draft = self::register($this->tenantId, $name, $email, $phone);

        return new self($this->id, $this->tenantId, $draft->name, $draft->email, $phone);
    }
}
