<?php

namespace Tests\Feature\Access;

use App\Models\User;
use Tests\TestCase;

class PortalSessionTest extends TestCase
{
    public function test_manager_portal_navigation_is_private_and_requires_a_session(): void
    {
        $manager = new User;
        $manager->forceFill(['id' => 1, 'role' => 'manager', 'is_active' => true]);
        $manager->setRelation('roles', collect());

        $response = $this->actingAs($manager)
            ->withSession(['api_token' => 'test-session-token'])
            ->get(route('portal.dashboard'));

        $response->assertRedirect(route('portal.manager.dashboard'));
        $this->assertTrue($response->baseResponse->headers->hasCacheControlDirective('private'));
        $this->assertTrue($response->baseResponse->headers->hasCacheControlDirective('no-store'));

        $this->post(route('logout'))->assertRedirect(route('login'));
        $this->assertGuest('web');
        $this->get(route('portal.manager.dashboard'))->assertRedirect(route('login'));
    }
}
