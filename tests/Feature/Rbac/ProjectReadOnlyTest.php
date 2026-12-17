<?php

namespace Tests\Feature\Rbac;

use App\Livewire\Admin\Projects;
use App\Livewire\Manager\Projects as ManagerProjects;
use App\Support\Access;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Support\IsolatesSideEffects;
use Tests\Support\MakesFixtures;
use Tests\TestCase;

class ProjectReadOnlyTest extends TestCase
{
    use RefreshDatabase, MakesFixtures, IsolatesSideEffects;

    protected function setUp(): void
    {
        parent::setUp();
        $this->isolateSideEffects();
    }

    public function test_executives_can_read_projects_but_cannot_write_through_either_api(): void
    {
        $employee = $this->makeUser();
        foreach (['director', 'operational_manager'] as $role) {
            app('auth')->forgetGuards();
            $this->actingAs($this->makeUser($role));
            $this->get(route('portal.admin.projects'))->assertOk();
            $this->getJson('/api/v1/project/list')->assertOk();
            foreach (['create', 'archive/1', 'assign-employee', 'remove-employee', 'assign-manager'] as $action) {
                $this->postJson('/api/v1/project/'.$action)->assertForbidden();
            }
            $this->putJson('/api/v1/project/update/1')->assertForbidden();
            $this->postJson('/api/v1/employee/project/assign')->assertForbidden();
            $this->putJson('/api/v1/employee/update-full/'.$employee->id, ['project_id' => 123])->assertForbidden();
            $this->assertNull($employee->fresh()->project_id);
        }
    }

    public function test_executives_cannot_invoke_hidden_livewire_actions(): void
    {
        foreach (['director', 'operational_manager'] as $role) {
            app('auth')->forgetGuards();
            $this->actingAs($this->makeUser($role));
            foreach ([
                Projects::class => ['Create'=>[], 'Edit'=>[1], 'Archive'=>[1], 'AssignManager'=>[1],
                    'AssignEmployee'=>[1], 'RemoveEmployee'=>[1, 2, 'QA-Test']],
                ManagerProjects::class => ['Assign'=>[], 'Remove'=>[2, 'QA-Test']],
            ] as $class => $actions) {
                foreach ($actions as $name => $args) {
                    foreach (['open'.$name => $args, 'submit'.$name => []] as $method => $params) {
                        try {
                            (new $class())->$method(...$params);
                            $this->fail("$role could invoke $class::$method");
                        } catch (HttpException $e) {
                            $this->assertSame(403, $e->getStatusCode());
                        }
                    }
                }
            }
        }
    }

    public function test_project_admin_and_manager_scopes_are_distinct(): void
    {
        foreach (['admin', 'super_admin', 'manager', 'director', 'operational_manager', 'employee', 'recruiter'] as $role) {
            $actor = $this->makeUser($role);
            $admin = in_array($role, ['admin', 'super_admin'], true);
            $this->assertSame($admin, Access::canAdministerProjects($actor));
            $this->assertSame($admin || $role === 'manager', Access::canManageOwnProjects($actor));
            if ($admin) {
                app('auth')->forgetGuards();
                $this->actingAs($actor)->postJson('/api/v1/project/create')->assertStatus(422);
            }
        }
    }
}
