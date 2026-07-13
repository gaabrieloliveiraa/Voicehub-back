<?php

namespace Tests\Feature\SchedulingAndLessons;

use App\Infrastructure\SchedulingAndLessons\Persistence\Eloquent\Models\StudentModel;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AppointmentControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_creates_appointment_successfully(): void
    {
        $tenant = Tenant::factory()->create();
        $user = User::factory()->for($tenant)->create();
        $student = StudentModel::factory()->for($tenant, 'tenant')->create();
        Sanctum::actingAs($user);

        $response = $this->postJson('/api/appointments', [
            'student_id' => $student->id,
            'type' => 'CANTO',
            'date' => '2026-09-01',
            'start_time' => '10:00',
            'end_time' => '11:00',
        ]);

        $response->assertStatus(201);
        $response->assertJsonPath('data.type', 'CANTO');
        $this->assertDatabaseHas('appointments', ['tenant_id' => $tenant->id, 'student_id' => $student->id]);
    }

    public function test_rejects_conflicting_time_slot(): void
    {
        $tenant = Tenant::factory()->create();
        $student = StudentModel::factory()->for($tenant, 'tenant')->create();
        Sanctum::actingAs(User::factory()->for($tenant)->create());

        $this->postJson('/api/appointments', [
            'student_id' => $student->id,
            'type' => 'CANTO',
            'date' => '2026-09-01',
            'start_time' => '10:00',
            'end_time' => '11:00',
        ])->assertStatus(201);

        $response = $this->postJson('/api/appointments', [
            'student_id' => $student->id,
            'type' => 'FONO',
            'date' => '2026-09-01',
            'start_time' => '10:30',
            'end_time' => '11:30',
        ]);

        $response->assertStatus(409);
    }

    public function test_rejects_invalid_type(): void
    {
        $tenant = Tenant::factory()->create();
        $student = StudentModel::factory()->for($tenant, 'tenant')->create();
        Sanctum::actingAs(User::factory()->for($tenant)->create());

        $response = $this->postJson('/api/appointments', [
            'student_id' => $student->id,
            'type' => '<script>alert(1)</script>',
            'date' => '2026-09-01',
            'start_time' => '10:00',
            'end_time' => '11:00',
        ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['type']);
    }

    public function test_rejects_missing_required_fields(): void
    {
        Sanctum::actingAs(User::factory()->for(Tenant::factory()->create())->create());

        $response = $this->postJson('/api/appointments', []);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['student_id', 'type', 'date', 'start_time', 'end_time']);
    }

    public function test_rejects_end_time_before_start_time(): void
    {
        $tenant = Tenant::factory()->create();
        $student = StudentModel::factory()->for($tenant, 'tenant')->create();
        Sanctum::actingAs(User::factory()->for($tenant)->create());

        $response = $this->postJson('/api/appointments', [
            'student_id' => $student->id,
            'type' => 'CANTO',
            'date' => '2026-09-01',
            'start_time' => '11:00',
            'end_time' => '10:00',
        ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['end_time']);
    }

    public function test_rejects_unauthenticated_request(): void
    {
        $response = $this->postJson('/api/appointments', [
            'student_id' => 1,
            'type' => 'CANTO',
            'date' => '2026-09-01',
            'start_time' => '10:00',
            'end_time' => '11:00',
        ]);

        $response->assertStatus(401);
    }

    public function test_rejects_student_id_from_another_tenant(): void
    {
        $otherTenant = Tenant::factory()->create();
        $otherStudent = StudentModel::factory()->for($otherTenant, 'tenant')->create();
        Sanctum::actingAs(User::factory()->for(Tenant::factory()->create())->create());

        $response = $this->postJson('/api/appointments', [
            'student_id' => $otherStudent->id,
            'type' => 'CANTO',
            'date' => '2026-09-01',
            'start_time' => '10:00',
            'end_time' => '11:00',
        ]);

        $response->assertStatus(422);
        $this->assertDatabaseMissing('appointments', ['student_id' => $otherStudent->id]);
    }

    public function test_rejects_sql_injection_payload_in_date_field(): void
    {
        $tenant = Tenant::factory()->create();
        $student = StudentModel::factory()->for($tenant, 'tenant')->create();
        Sanctum::actingAs(User::factory()->for($tenant)->create());

        $response = $this->postJson('/api/appointments', [
            'student_id' => $student->id,
            'type' => 'CANTO',
            'date' => "2026-09-01' OR 1=1 --",
            'start_time' => '10:00',
            'end_time' => '11:00',
        ]);

        $response->assertStatus(422);
        $this->assertDatabaseCount('appointments', 0);
    }

    public function test_lists_only_appointments_in_requested_month_for_authenticated_tenant(): void
    {
        $tenant = Tenant::factory()->create();
        $otherTenant = Tenant::factory()->create();
        $student = StudentModel::factory()->for($tenant, 'tenant')->create();
        $otherStudent = StudentModel::factory()->for($otherTenant, 'tenant')->create();
        Sanctum::actingAs(User::factory()->for($tenant)->create());

        $this->postJson('/api/appointments', [
            'student_id' => $student->id,
            'type' => 'CANTO',
            'date' => '2026-09-15',
            'start_time' => '10:00',
            'end_time' => '11:00',
        ])->assertStatus(201);
        $this->postJson('/api/appointments', [
            'student_id' => $student->id,
            'type' => 'CANTO',
            'date' => '2026-08-15',
            'start_time' => '10:00',
            'end_time' => '11:00',
        ])->assertStatus(201);

        Sanctum::actingAs(User::factory()->for($otherTenant)->create());
        $this->postJson('/api/appointments', [
            'student_id' => $otherStudent->id,
            'type' => 'CANTO',
            'date' => '2026-09-15',
            'start_time' => '12:00',
            'end_time' => '13:00',
        ])->assertStatus(201);

        Sanctum::actingAs(User::factory()->for($tenant)->create());
        $response = $this->getJson('/api/appointments?year=2026&month=9');

        $response->assertStatus(200);
        $response->assertJsonCount(1, 'data');
        $response->assertJsonPath('data.0.date', '2026-09-15');
    }

    public function test_list_rejects_unauthenticated_request(): void
    {
        $response = $this->getJson('/api/appointments?year=2026&month=9');

        $response->assertStatus(401);
    }

    public function test_list_rejects_missing_year_or_month(): void
    {
        Sanctum::actingAs(User::factory()->for(Tenant::factory()->create())->create());

        $response = $this->getJson('/api/appointments');

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['year', 'month']);
    }

    public function test_list_rejects_out_of_range_month(): void
    {
        Sanctum::actingAs(User::factory()->for(Tenant::factory()->create())->create());

        $response = $this->getJson('/api/appointments?year=2026&month=13');

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['month']);
    }
}
