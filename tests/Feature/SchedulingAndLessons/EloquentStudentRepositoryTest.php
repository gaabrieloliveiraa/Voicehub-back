<?php

namespace Tests\Feature\SchedulingAndLessons;

use App\Domain\SchedulingAndLessons\Entities\Student;
use App\Infrastructure\SchedulingAndLessons\Persistence\Eloquent\Repositories\EloquentStudentRepository;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class EloquentStudentRepositoryTest extends TestCase
{
    use RefreshDatabase;

    public function test_save_persists_and_returns_domain_student_with_id(): void
    {
        $tenant = Tenant::factory()->create();
        Sanctum::actingAs(User::factory()->for($tenant)->create());
        $repository = new EloquentStudentRepository();

        $saved = $repository->save(Student::register($tenant->id, 'Ana Silva', 'ana@example.com', '11999990000'));

        $this->assertNotNull($saved->id);
        $this->assertDatabaseHas('students', ['id' => $saved->id, 'tenant_id' => $tenant->id, 'email' => 'ana@example.com']);
    }

    public function test_find_all_returns_only_the_tenants_students(): void
    {
        $tenant = Tenant::factory()->create();
        $otherTenant = Tenant::factory()->create();
        $repository = new EloquentStudentRepository();

        Sanctum::actingAs(User::factory()->for($tenant)->create());
        $repository->save(Student::register($tenant->id, 'From A', 'a@example.com'));

        Sanctum::actingAs(User::factory()->for($otherTenant)->create());
        $repository->save(Student::register($otherTenant->id, 'From B', 'b@example.com'));

        Sanctum::actingAs(User::factory()->for($tenant)->create());
        $students = $repository->findAll($tenant->id);

        $this->assertCount(1, $students);
        $this->assertSame('From A', $students[0]->name);
    }

    public function test_update_persists_new_values(): void
    {
        $tenant = Tenant::factory()->create();
        Sanctum::actingAs(User::factory()->for($tenant)->create());
        $repository = new EloquentStudentRepository();

        $saved = $repository->save(Student::register($tenant->id, 'Ana Silva', 'ana@example.com'));
        $updated = $repository->update($saved->withUpdatedDetails('Ana S.', 'ana2@example.com', '11988887777'));

        $this->assertSame('Ana S.', $updated->name);
        $this->assertDatabaseHas('students', ['id' => $saved->id, 'name' => 'Ana S.', 'email' => 'ana2@example.com']);
    }

    public function test_delete_removes_the_row(): void
    {
        $tenant = Tenant::factory()->create();
        Sanctum::actingAs(User::factory()->for($tenant)->create());
        $repository = new EloquentStudentRepository();

        $saved = $repository->save(Student::register($tenant->id, 'Ana Silva', 'ana@example.com'));
        $repository->delete($tenant->id, $saved->id);

        $this->assertDatabaseMissing('students', ['id' => $saved->id]);
    }

    public function test_find_by_id_returns_null_for_another_tenant(): void
    {
        $tenant = Tenant::factory()->create();
        $otherTenant = Tenant::factory()->create();
        Sanctum::actingAs(User::factory()->for($tenant)->create());
        $repository = new EloquentStudentRepository();
        $saved = $repository->save(Student::register($tenant->id, 'Ana Silva', 'ana@example.com'));

        Sanctum::actingAs(User::factory()->for($otherTenant)->create());

        $this->assertNull($repository->findById($otherTenant->id, $saved->id));
    }
}
