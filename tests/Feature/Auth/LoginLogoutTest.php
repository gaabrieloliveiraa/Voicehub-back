<?php

namespace Tests\Feature\Auth;

use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class LoginLogoutTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_with_valid_credentials_establishes_a_session(): void
    {
        $tenant = Tenant::factory()->create();
        User::factory()->for($tenant)->create([
            'email' => 'ana@example.com',
            'password' => Hash::make('Str0ng!Passw0rd'),
        ]);

        $response = $this->postJson('/login', [
            'email' => 'ana@example.com',
            'password' => 'Str0ng!Passw0rd',
        ]);

        // Fortify v1.37.2's default LoginResponse returns response()->json(['two_factor' => false])
        // for JSON requests (see vendor/laravel/fortify/src/Http/Responses/LoginResponse.php), which
        // defaults to HTTP 200, not 204 as originally planned. LogoutResponse, by contrast, explicitly
        // returns `new JsonResponse('', 204)`, so 204 there was correct. 200 is asserted here to match
        // the installed library's verified behavior instead of the plan's assumption.
        $response->assertStatus(200);
        $this->assertAuthenticated();
    }

    public function test_login_with_wrong_password_is_rejected(): void
    {
        $tenant = Tenant::factory()->create();
        User::factory()->for($tenant)->create([
            'email' => 'ana@example.com',
            'password' => Hash::make('Str0ng!Passw0rd'),
        ]);

        $response = $this->postJson('/login', [
            'email' => 'ana@example.com',
            'password' => 'WrongPassword!',
        ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['email']);
        $this->assertGuest();
    }

    public function test_wrong_password_and_nonexistent_email_return_the_identical_message(): void
    {
        $tenant = Tenant::factory()->create();
        User::factory()->for($tenant)->create([
            'email' => 'exists@example.com',
            'password' => Hash::make('Str0ng!Passw0rd'),
        ]);

        $wrongPassword = $this->postJson('/login', [
            'email' => 'exists@example.com',
            'password' => 'WrongPassword!',
        ]);

        $nonexistentEmail = $this->postJson('/login', [
            'email' => 'does-not-exist@example.com',
            'password' => 'WrongPassword!',
        ]);

        $wrongPassword->assertStatus(422);
        $nonexistentEmail->assertStatus(422);
        $this->assertSame(
            $wrongPassword->json('errors.email.0'),
            $nonexistentEmail->json('errors.email.0'),
        );
    }

    public function test_logout_invalidates_the_session(): void
    {
        $tenant = Tenant::factory()->create();
        $user = User::factory()->for($tenant)->create();

        $this->actingAs($user)->postJson('/logout')->assertStatus(204);

        $this->assertGuest();
    }

    public function test_repeated_failed_logins_trigger_rate_limiting(): void
    {
        $tenant = Tenant::factory()->create();
        User::factory()->for($tenant)->create([
            'email' => 'ana@example.com',
            'password' => Hash::make('Str0ng!Passw0rd'),
        ]);

        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/login', [
                'email' => 'ana@example.com',
                'password' => 'WrongPassword!',
            ])->assertStatus(422);
        }

        $response = $this->postJson('/login', [
            'email' => 'ana@example.com',
            'password' => 'WrongPassword!',
        ]);

        $response->assertStatus(429);
    }

    public function test_protected_route_rejects_unauthenticated_request(): void
    {
        $this->getJson('/api/user')->assertStatus(401);
    }

    public function test_protected_route_accepts_authenticated_session(): void
    {
        $tenant = Tenant::factory()->create();
        $user = User::factory()->for($tenant)->create();

        $this->actingAs($user)->getJson('/api/user')->assertStatus(200);
    }
}
