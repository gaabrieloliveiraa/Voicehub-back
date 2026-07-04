<?php

namespace Tests\Unit\Application\SchedulingAndLessons;

use App\Application\SchedulingAndLessons\DTOs\CreateStudentDTO;
use App\Application\SchedulingAndLessons\DTOs\UpdateStudentDTO;
use App\Application\SchedulingAndLessons\UseCases\CreateStudentUseCase;
use App\Application\SchedulingAndLessons\UseCases\DeleteStudentUseCase;
use App\Application\SchedulingAndLessons\UseCases\GetStudentUseCase;
use App\Application\SchedulingAndLessons\UseCases\ListStudentsUseCase;
use App\Application\SchedulingAndLessons\UseCases\UpdateStudentUseCase;
use App\Domain\SchedulingAndLessons\Exceptions\StudentNotFoundException;
use PHPUnit\Framework\TestCase;
use Tests\Support\SchedulingAndLessons\InMemoryStudentRepository;

class StudentUseCasesTest extends TestCase
{
    public function test_create_student_use_case_registers_and_saves(): void
    {
        $repository = new InMemoryStudentRepository();
        $useCase = new CreateStudentUseCase($repository);

        $student = $useCase->execute(new CreateStudentDTO(1, 'Ana Silva', 'ana@example.com', null));

        $this->assertSame('Ana Silva', $student->name);
        $this->assertCount(1, $repository->stored);
    }

    public function test_list_students_use_case_filters_by_tenant(): void
    {
        $repository = new InMemoryStudentRepository();
        $create = new CreateStudentUseCase($repository);
        $create->execute(new CreateStudentDTO(1, 'From Tenant 1', 'a@example.com', null));
        $create->execute(new CreateStudentDTO(2, 'From Tenant 2', 'b@example.com', null));

        $students = (new ListStudentsUseCase($repository))->execute(1);

        $this->assertCount(1, $students);
        $this->assertSame('From Tenant 1', $students[0]->name);
    }

    public function test_get_student_use_case_throws_when_not_found(): void
    {
        $this->expectException(StudentNotFoundException::class);

        (new GetStudentUseCase(new InMemoryStudentRepository()))->execute(1, 999);
    }

    public function test_update_student_use_case_updates_existing_student(): void
    {
        $repository = new InMemoryStudentRepository();
        $created = (new CreateStudentUseCase($repository))->execute(new CreateStudentDTO(1, 'Ana Silva', 'ana@example.com', null));
        $repository->stored[0] = \App\Domain\SchedulingAndLessons\Entities\Student::reconstitute(5, 1, 'Ana Silva', 'ana@example.com', null);

        $updated = (new UpdateStudentUseCase($repository))->execute(new UpdateStudentDTO(1, 5, 'Ana S.', 'ana2@example.com', null));

        $this->assertSame('Ana S.', $updated->name);
    }

    public function test_update_student_use_case_throws_when_not_found(): void
    {
        $this->expectException(StudentNotFoundException::class);

        (new UpdateStudentUseCase(new InMemoryStudentRepository()))->execute(new UpdateStudentDTO(1, 999, 'X', 'x@example.com', null));
    }

    public function test_delete_student_use_case_removes_existing_student(): void
    {
        $repository = new InMemoryStudentRepository();
        $repository->stored[] = \App\Domain\SchedulingAndLessons\Entities\Student::reconstitute(5, 1, 'Ana Silva', 'ana@example.com', null);

        (new DeleteStudentUseCase($repository))->execute(1, 5);

        $this->assertCount(0, $repository->stored);
    }

    public function test_delete_student_use_case_throws_when_not_found(): void
    {
        $this->expectException(StudentNotFoundException::class);

        (new DeleteStudentUseCase(new InMemoryStudentRepository()))->execute(1, 999);
    }
}
