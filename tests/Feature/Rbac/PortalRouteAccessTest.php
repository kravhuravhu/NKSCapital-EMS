<?php

namespace Tests\Feature\Rbac;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\IsolatesSideEffects;
use Tests\Support\MakesFixtures;
use Tests\Support\PortalAccess;
use Tests\TestCase;

/**
 * Logs in as each role and opens every portal page once.
 *  - a page the role may use must come back 200 and must not show a PHP error
 *  - a page the role may not use must come back 403
 *  - a guest must be sent to the login page
 *
 * Failures are collected, so one run lists every problem instead of stopping at the first.
 */
class PortalRouteAccessTest extends TestCase
{
    use RefreshDatabase, MakesFixtures, IsolatesSideEffects;

    protected function setUp(): void
    {
        parent::setUp();

        $this->isolateSideEffects();
    }

    public function test_every_portal_page_is_listed_in_the_access_matrix(): void
    {
        $unlisted = [];

        foreach (array_keys(PortalAccess::portalPages()) as $name) {
            if (PortalAccess::allowedRoles($name) === null) {
                $unlisted[] = $name;
            }
        }

        $this->assertSame([], $unlisted, "New portal routes need an entry in tests/Support/PortalAccess.php:\n" . implode("\n", $unlisted));
    }

    public function test_guests_are_sent_to_the_login_page_for_every_portal_page(): void
    {
        $problems = [];

        foreach (PortalAccess::portalPages() as $name => $uri) {
            $response = $this->get('/' . $uri);

            if ($response->getStatusCode() !== 302 || ! str_contains((string) $response->headers->get('Location'), '/login')) {
                $problems[] = "{$name}: expected redirect to /login, got " . $response->getStatusCode();
            }
        }

        $this->assertSame([], $problems, implode("\n", $problems));
    }

    public function test_employee_access(): void
    {
        $this->assertRoleAccess('employee');
    }

    public function test_recruiter_access(): void
    {
        $this->assertRoleAccess('recruiter');
    }

    public function test_manager_access(): void
    {
        $this->assertRoleAccess('manager');
    }

    public function test_director_access(): void
    {
        $this->assertRoleAccess('director');
    }

    public function test_operational_manager_access(): void
    {
        $this->assertRoleAccess('operational_manager');
    }

    public function test_admin_access(): void
    {
        $this->assertRoleAccess('admin');
    }

    public function test_super_admin_access(): void
    {
        $this->assertRoleAccess('super_admin');
    }

    public function test_status_preview_is_for_admins_only(): void
    {
        foreach (PortalAccess::ROLES as $role) {
            $response = $this->actingAs($this->makeUser($role))->get(route('portal.status-preview', 404));

            if (in_array($role, ['admin', 'super_admin'], true)) {
                $this->assertNotSame(403, $response->getStatusCode(), "{$role} should be allowed to preview status pages");
            } else {
                $response->assertForbidden();
            }
        }
    }

    private function assertRoleAccess(string $role): void
    {
        $user = $this->makeUser($role);
        $problems = [];

        foreach (PortalAccess::portalPages() as $name => $uri) {
            $allowed = in_array($role, PortalAccess::allowedRoles($name) ?? [], true);
            $response = $this->actingAs($user)->get('/' . $uri);
            $status = $response->getStatusCode();

            if (! $allowed) {
                if ($status !== 403) {
                    $problems[] = "[ACCESS] {$role} must be blocked from {$name} (403) but got {$status}";
                }
                continue;
            }

            if ($status === 403) {
                $problems[] = "[ACCESS] {$role} must be allowed on {$name} but got 403";
            } elseif ($status !== 200) {
                $problems[] = "[RENDER] {$role} on {$name} returned {$status}" . $this->hint($response);
            } elseif (str_contains($response->getContent(), 'Undefined variable')) {
                $problems[] = "[RENDER] {$role} on {$name} shows an 'Undefined variable' error";
            }
        }

        $this->assertSame([], $problems, "\n" . implode("\n", $problems));
    }

    private function hint($response): string
    {
        $exception = $response->exception ?? null;

        return $exception ? ' - ' . get_class($exception) . ': ' . mb_substr($exception->getMessage(), 0, 160) : '';
    }
}
