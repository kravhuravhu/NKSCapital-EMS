<?php

namespace Tests\Feature\Auth;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\IsolatesSideEffects;
use Tests\Support\MakesFixtures;
use Tests\TestCase;

class SessionFlowTest extends TestCase
{
    use RefreshDatabase, MakesFixtures, IsolatesSideEffects;

    protected function setUp(): void
    {
        parent::setUp();

        $this->isolateSideEffects();
    }

    public function test_login_page_renders_for_guests(): void
    {
        $this->get('/login')->assertOk();
    }

    public function test_root_sends_guests_to_login_and_signed_in_users_to_the_portal(): void
    {
        $this->get('/')->assertRedirect(route('login'));

        $this->actingAs($this->makeUser('employee'))->get('/')->assertRedirect(route('portal.dashboard'));
    }

    public function test_legacy_dashboard_url_redirects(): void
    {
        $this->get('/dashboard')->assertRedirect(route('login'));

        $this->actingAs($this->makeUser('employee'))->get('/dashboard')->assertRedirect(route('portal.dashboard'));
    }

    public function test_portal_dashboard_sends_each_role_to_its_own_dashboard(): void
    {
        $expected = [
            'employee' => 'portal.employee.dashboard',
            'recruiter' => 'portal.recruiter.dashboard',
            'manager' => 'portal.manager.dashboard',
            'director' => 'portal.director.dashboard',
            'operational_manager' => 'portal.director.dashboard',
            'admin' => 'portal.admin.dashboard',
            'super_admin' => 'portal.admin.dashboard',
        ];

        foreach ($expected as $role => $route) {
            $this->actingAs($this->makeUser($role))
                ->get('/portal/dashboard')
                ->assertRedirect(route($route));
        }
    }

    public function test_a_deactivated_user_is_logged_out_on_the_next_request(): void
    {
        $user = $this->makeUser('employee', ['is_active' => false]);

        $this->actingAs($user)
            ->get(route('portal.employee.dashboard'))
            ->assertRedirect(route('login'));

        $this->assertGuest();
    }

    public function test_a_deactivated_user_gets_json_401_on_json_requests(): void
    {
        $user = $this->makeUser('employee', ['is_active' => false]);

        $this->actingAs($user)
            ->getJson(route('portal.employee.dashboard'))
            ->assertUnauthorized()
            ->assertJson(['status' => 'error', 'message' => 'Account is deactivated']);
    }

    public function test_an_active_user_is_not_logged_out(): void
    {
        $this->actingAs($this->makeUser('employee'))
            ->get(route('portal.employee.dashboard'));

        $this->assertAuthenticated();
    }

    public function test_an_api_token_is_issued_for_a_signed_in_portal_user(): void
    {
        $user = $this->makeUser('employee');

        $this->actingAs($user)->get(route('portal.employee.dashboard'));

        $this->assertSame(1, $user->tokens()->count());
    }
}
