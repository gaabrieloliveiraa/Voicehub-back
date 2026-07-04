<?php

namespace Tests\Feature\SchedulingAndLessons;

use App\Infrastructure\SchedulingAndLessons\Persistence\Eloquent\Models\StudentModel;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class StudentControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_creates_a_student(): void
    {
        $tenant = Tenant::factory()->create();
        Sanctum::actingAs(User::factory()->for($tenant)->create());

        $response = $this->postJson('/api/students', [
            'name' => 'Ana Silva',
            'email' => 'ana@example.com',
            'phone' => '11999990000',
        ]);

        $response->assertStatus(201);
        $response->assertJsonPath('data.name', 'Ana Silva');
        $this->assertDatabaseHas('students', ['tenant_id' => $tenant->id, 'email' => 'ana@example.com']);
    }

    public function test_rejects_missing_required_fields(): void
    {
        Sanctum::actingAs(User::factory()->for(Tenant::factory()->create())->create());

        $response = $this->postJson('/api/students', []);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['name', 'email']);
    }

    public function test_rejects_oversized_name(): void
    {
        Sanctum::actingAs(User::factory()->for(Tenant::factory()->create())->create());

        $response = $this->postJson('/api/students', [
            'name' => str_repeat('a', 10001),
            'email' => 'ana@example.com',
        ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['name']);
    }

    public function test_stores_and_returns_free_text_fields_verbatim(): void
    {
        Sanctum::actingAs(User::factory()->for(Tenant::factory()->create())->create());

        $response = $this->postJson('/api/students', [
            'name' => '<script>alert(1)</script>',
            'email' => 'ana@example.com',
        ]);

        $response->assertStatus(201);
        $response->assertJsonPath('data.name', '<script>alert(1)</script>');
    }

    public function test_lists_only_students_of_the_authenticated_tenant(): void
    {
        $tenant = Tenant::factory()->create();
        $otherTenant = Tenant::factory()->create();
        StudentModel::factory()->for($tenant, 'tenant')->create(['name' => 'From A']);
        StudentModel::factory()->for($otherTenant, 'tenant')->create(['name' => 'From B']);

        Sanctum::actingAs(User::factory()->for($tenant)->create());

        $response = $this->getJson('/api/students');

        $response->assertStatus(200);
        $response->assertJsonCount(1, 'data');
        $response->assertJsonPath('data.0.name', 'From A');
    }

    public function test_returns_404_for_student_of_another_tenant(): void
    {
        $otherTenant = Tenant::factory()->create();
        $otherStudent = StudentModel::factory()->for($otherTenant, 'tenant')->create();
        Sanctum::actingAs(User::factory()->for(Tenant::factory()->create())->create());

        $response = $this->getJson("/api/students/{$otherStudent->id}");

        $response->assertStatus(404);
    }

    public function test_prevents_updating_a_student_of_another_tenant(): void
    {
        $otherTenant = Tenant::factory()->create();
        $otherStudent = StudentModel::factory()->for($otherTenant, 'tenant')->create(['name' => 'Original']);
        Sanctum::actingAs(User::factory()->for(Tenant::factory()->create())->create());

        $response = $this->putJson("/api/students/{$otherStudent->id}", [
            'name' => 'Hacked',
            'email' => 'hacked@example.com',
        ]);

        $response->assertStatus(404);
        $this->assertDatabaseHas('students', ['id' => $otherStudent->id, 'name' => 'Original']);
    }

    public function test_prevents_deleting_a_student_of_another_tenant(): void
    {
        $otherTenant = Tenant::factory()->create();
        $otherStudent = StudentModel::factory()->for($otherTenant, 'tenant')->create();
        Sanctum::actingAs(User::factory()->for(Tenant::factory()->create())->create());

        $response = $this->deleteJson("/api/students/{$otherStudent->id}");

        $response->assertStatus(404);
        $this->assertDatabaseHas('students', ['id' => $otherStudent->id]);
    }

    public function test_rejects_unauthenticated_requests(): void
    {
        $this->getJson('/api/students')->assertStatus(401);
        $this->postJson('/api/students', ['name' => 'Ana', 'email' => 'a@example.com'])->assertStatus(401);
    }
}
