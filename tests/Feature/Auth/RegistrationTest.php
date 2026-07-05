<?php

namespace Tests\Feature\Auth;

use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_registration_creates_a_tenant_and_user(): void
    {
        $response = $this->postJson('/register', [
            'name' => 'Ana Silva',
            'email' => 'ana@example.com',
            'password' => 'Str0ng!Passw0rd',
            'password_confirmation' => 'Str0ng!Passw0rd',
        ]);

        // Fortify v1.37.2's default RegisterResponse returns 201 for JSON
        // requests (see vendor/laravel/fortify/src/Http/Responses/RegisterResponse.php),
        // not 204 as originally planned. No custom response binding exists in
        // this codebase, and the frontend AuthContext treats any 2xx as
        // success regardless of code, so 201 is asserted here to match the
        // installed library's verified behavior instead of the plan's assumption.
        $response->assertStatus(201);
        $this->assertDatabaseCount('tenants', 1);

        $user = User::where('email', 'ana@example.com')->first();
        $this->assertNotNull($user);

        $tenant = Tenant::first();
        $this->assertSame($tenant->id, $user->tenant_id);
    }

    public function test_registration_rejects_duplicate_email(): void
    {
        $tenant = Tenant::factory()->create();
        User::factory()->for($tenant)->create(['email' => 'ana@example.com']);

        $response = $this->postJson('/register', [
            'name' => 'Ana Silva',
            'email' => 'ana@example.com',
            'password' => 'Str0ng!Passw0rd',
            'password_confirmation' => 'Str0ng!Passw0rd',
        ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['email']);
    }

    public function test_registration_rejects_weak_password(): void
    {
        $response = $this->postJson('/register', [
            'name' => 'Ana Silva',
            'email' => 'ana@example.com',
            'password' => '123',
            'password_confirmation' => '123',
        ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['password']);
    }

    public function test_registration_rejects_mismatched_password_confirmation(): void
    {
        $response = $this->postJson('/register', [
            'name' => 'Ana Silva',
            'email' => 'ana@example.com',
            'password' => 'Str0ng!Passw0rd',
            'password_confirmation' => 'DifferentPassw0rd!',
        ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['password']);
    }

    public function test_registration_rejects_missing_required_fields(): void
    {
        $response = $this->postJson('/register', []);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['name', 'email', 'password']);
    }

    public function test_registration_stores_free_text_name_verbatim(): void
    {
        $response = $this->postJson('/register', [
            'name' => '<script>alert(1)</script>',
            'email' => 'ana@example.com',
            'password' => 'Str0ng!Passw0rd',
            'password_confirmation' => 'Str0ng!Passw0rd',
        ]);

        // See note above: Fortify's installed default RegisterResponse returns 201 for JSON.
        $response->assertStatus(201);
        $this->assertDatabaseHas('users', ['name' => '<script>alert(1)</script>']);
    }

    public function test_registration_rejects_sql_injection_payload_in_email_field(): void
    {
        $response = $this->postJson('/register', [
            'name' => 'Ana Silva',
            'email' => "not-an-email' OR 1=1 --",
            'password' => 'Str0ng!Passw0rd',
            'password_confirmation' => 'Str0ng!Passw0rd',
        ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['email']);
    }

    public function test_registration_rejects_oversized_name(): void
    {
        $response = $this->postJson('/register', [
            'name' => str_repeat('a', 256),
            'email' => 'ana@example.com',
            'password' => 'Str0ng!Passw0rd',
            'password_confirmation' => 'Str0ng!Passw0rd',
        ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['name']);
    }
}
