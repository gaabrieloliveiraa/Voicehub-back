<?php

namespace Tests\Feature\Auth;

use Illuminate\Routing\Router;
use Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful;
use Tests\TestCase;

class StatefulCorsConfigTest extends TestCase
{
    public function test_cors_supports_credentials(): void
    {
        $this->assertTrue(config('cors.supports_credentials'));
    }

    public function test_cors_allows_the_frontend_dev_origins(): void
    {
        $this->assertContains('http://localhost:5173', config('cors.allowed_origins'));
        $this->assertContains('http://localhost:5174', config('cors.allowed_origins'));
    }

    public function test_cors_does_not_allow_wildcard_origin(): void
    {
        $this->assertNotContains('*', config('cors.allowed_origins'));
    }

    public function test_sanctum_stateful_middleware_is_registered_for_api(): void
    {
        $middlewareGroups = app(Router::class)->getMiddlewareGroups();

        $this->assertContains(EnsureFrontendRequestsAreStateful::class, $middlewareGroups['api']);
    }
}
