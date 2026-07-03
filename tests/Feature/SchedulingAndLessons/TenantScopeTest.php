<?php

namespace Tests\Feature\SchedulingAndLessons;

use App\Infrastructure\SchedulingAndLessons\Persistence\Eloquent\Models\StudentModel;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class TenantScopeTest extends TestCase
{
    use RefreshDatabase;

    public function test_creating_a_model_auto_fills_tenant_id_from_authenticated_user(): void
    {
        $tenant = Tenant::factory()->create();
        $user = User::factory()->for($tenant)->create();
        Sanctum::actingAs($user);

        $student = StudentModel::create(['name' => 'Ana', 'email' => 'ana@example.com']);

        $this->assertSame($tenant->id, $student->tenant_id);
    }

    public function test_query_only_returns_rows_of_the_authenticated_tenant(): void
    {
        $tenantA = Tenant::factory()->create();
        $tenantB = Tenant::factory()->create();
        StudentModel::factory()->for($tenantA, 'tenant')->create(['name' => 'From A']);
        StudentModel::factory()->for($tenantB, 'tenant')->create(['name' => 'From B']);

        $userA = User::factory()->for($tenantA)->create();
        Sanctum::actingAs($userA);

        $names = StudentModel::all()->pluck('name')->all();

        $this->assertSame(['From A'], $names);
    }

    public function test_query_returns_nothing_when_unauthenticated(): void
    {
        $tenant = Tenant::factory()->create();
        StudentModel::factory()->for($tenant, 'tenant')->create();

        $this->assertCount(0, StudentModel::all());
    }
}
