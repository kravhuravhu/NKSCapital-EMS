<?php

namespace Tests\Feature\Rbac;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route;
use Laravel\Sanctum\Sanctum;
use Tests\Support\IsolatesSideEffects;
use Tests\Support\MakesFixtures;
use Tests\TestCase;

/**
 * Walks the API route table. Only GET routes without URL parameters are exercised, and only
 * to check that the door is locked: guests get JSON 401, and an employee gets JSON 403 on
 * anything restricted to other roles. Controllers behind those doors are never reached.
 */
class ApiAccessTest extends TestCase
{
    use RefreshDatabase, MakesFixtures, IsolatesSideEffects;

    protected function setUp(): void
    {
        parent::setUp();

        $this->isolateSideEffects();
    }

    public function test_guest_gets_401_json_not_a_login_redirect(): void
    {
        $this->getJson('/api/user')->assertUnauthorized();
        $this->getJson('/api/v1/auth/permissions')->assertUnauthorized();
    }

    public function test_every_protected_api_get_route_rejects_guests_with_401(): void
    {
        $problems = [];

        foreach ($this->apiGetRoutes() as $route) {
            if (! in_array('auth:sanctum', $route->gatherMiddleware(), true)) {
                continue;
            }

            $status = $this->getJson('/' . $route->uri())->getStatusCode();

            if ($status !== 401) {
                $problems[] = "GET /{$route->uri()} returned {$status} for a guest, expected 401";
            }
        }

        $this->assertSame([], $problems, "\n" . implode("\n", $problems));
    }

    public function test_employee_gets_403_on_every_api_route_restricted_to_other_roles(): void
    {
        Sanctum::actingAs($this->makeUser('employee'), ['*']);

        $problems = [];
        $checked = 0;

        foreach ($this->apiGetRoutes() as $route) {
            $roles = $this->rolesFor($route);

            if ($roles === null || in_array('employee', $roles, true)) {
                continue;
            }

            $checked++;
            $status = $this->getJson('/' . $route->uri())->getStatusCode();

            if ($status !== 403) {
                $problems[] = "GET /{$route->uri()} is limited to [" . implode(', ', $roles) . "] but an employee got {$status}";
            }
        }

        $this->assertGreaterThan(0, $checked, 'No role-restricted API routes were found to check');
        $this->assertSame([], $problems, "\n" . implode("\n", $problems));
    }

    public function test_deactivated_users_token_is_rejected(): void
    {
        $user = $this->makeUser('employee', ['is_active' => false]);

        Sanctum::actingAs($user, ['*']);

        $this->getJson('/api/v1/auth/permissions')
            ->assertUnauthorized()
            ->assertJson(['message' => 'Account is deactivated']);
    }

    /** @return list<Route> */
    private function apiGetRoutes(): array
    {
        return collect(app('router')->getRoutes()->getRoutes())
            ->filter(fn (Route $r) => str_starts_with($r->uri(), 'api/')
                && in_array('GET', $r->methods(), true)
                && ! str_contains($r->uri(), '{'))
            ->values()
            ->all();
    }

    /** The roles named in a route's `role:` middleware, or null when it has none. */
    private function rolesFor(Route $route): ?array
    {
        foreach ($route->gatherMiddleware() as $middleware) {
            if (is_string($middleware) && str_starts_with($middleware, 'role:')) {
                return array_map('trim', explode(',', substr($middleware, 5)));
            }
        }

        return null;
    }
}
