<?php

namespace Tests\Unit\Domain\SchedulingAndLessons;

use App\Domain\SchedulingAndLessons\Entities\Student;
use App\Domain\SchedulingAndLessons\Exceptions\InvalidStudentDataException;
use PHPUnit\Framework\TestCase;

class StudentTest extends TestCase
{
    public function test_register_creates_student_without_id(): void
    {
        $student = Student::register(1, 'Ana Silva', 'ana@example.com', '11999990000');

        $this->assertNull($student->id);
        $this->assertSame(1, $student->tenantId);
        $this->assertSame('Ana Silva', $student->name);
        $this->assertSame('ana@example.com', $student->email);
        $this->assertSame('11999990000', $student->phone);
    }

    public function test_register_allows_null_phone(): void
    {
        $student = Student::register(1, 'Ana Silva', 'ana@example.com');

        $this->assertNull($student->phone);
    }

    public function test_register_rejects_empty_name(): void
    {
        $this->expectException(InvalidStudentDataException::class);

        Student::register(1, '   ', 'ana@example.com');
    }

    public function test_register_rejects_empty_email(): void
    {
        $this->expectException(InvalidStudentDataException::class);

        Student::register(1, 'Ana Silva', '   ');
    }

    public function test_with_updated_details_preserves_id_and_tenant(): void
    {
        $student = Student::reconstitute(5, 1, 'Ana Silva', 'ana@example.com', null);

        $updated = $student->withUpdatedDetails('Ana S. Silva', 'ana2@example.com', '11988887777');

        $this->assertSame(5, $updated->id);
        $this->assertSame(1, $updated->tenantId);
        $this->assertSame('Ana S. Silva', $updated->name);
        $this->assertSame('ana2@example.com', $updated->email);
        $this->assertSame('11988887777', $updated->phone);
    }
}
