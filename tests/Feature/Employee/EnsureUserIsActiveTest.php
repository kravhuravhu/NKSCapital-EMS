<?php

namespace Tests\Feature\Employees;

use App\Http\Middleware\EnsureUserIsActive;
use App\Support\Access;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Tests\Support\MakesFixtures;
use Tests\TestCase;

class EnsureUserIsActiveTest extends TestCase
{
    use RefreshDatabase, MakesFixtures;

    private function pass(?object $user, string $path = 'api/v1/anything')
    {
        $request = Request::create('/' . $path);
        $request->setUserResolver(fn () => $user);

        return (new EnsureUserIsActive())->handle($request, fn () => response('ok'));
    }

    public function test_a_deactivated_user_is_turned_away_on_api_requests(): void
    {
        $response = $this->pass($this->makeUser('employee', ['is_active' => false]));

        $this->assertSame(401, $response->getStatusCode());
    }

    public function test_active_and_anonymous_requests_pass(): void
    {
        $this->assertSame('ok', $this->pass($this->makeUser())->getContent());
        $this->assertSame('ok', $this->pass(null)->getContent());
    }

    public function test_only_a_super_admin_can_hand_out_admin_roles(): void
    {
        $admin = $this->makeUser('admin');
        $super = $this->makeUser('super_admin');

        $this->assertFalse(Access::canGrantRole($admin, 'admin'));
        $this->assertFalse(Access::canGrantRole($admin, 'super_admin'));
        $this->assertTrue(Access::canGrantRole($admin, 'manager'));
        $this->assertTrue(Access::canGrantRole($super, 'admin'));
        $this->assertFalse(Access::canGrantRole($this->makeUser('manager'), 'employee'));
    }
}
