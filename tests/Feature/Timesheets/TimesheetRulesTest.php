<?php

namespace Tests\Feature\Timesheets;

use App\Models\Client;
use App\Models\Project;
use App\Models\ProjectAssignment;
use App\Models\SystemConfig;
use App\Services\TimesheetRulesService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\MakesFixtures;
use Tests\TestCase;

class TimesheetRulesTest extends TestCase
{
    use RefreshDatabase, MakesFixtures;

    private Carbon $today;

    protected function setUp(): void
    {
        parent::setUp();
        $this->today = Carbon::parse('2026-11-18');
    }

    private function rules(): TimesheetRulesService
    {
        return new TimesheetRulesService();
    }

    private function project(array $attrs = []): Project
    {
        static $n = 0;
        $n++;

        $client = Client::forceCreate([
            'company_name' => "Client {$n}", 'registration_number' => "REG{$n}",
            'primary_contact_name' => 'Contact', 'primary_contact_email' => "c{$n}@example.test", 'primary_contact_phone' => '0110000000',
        ]);

        return Project::forceCreate(array_merge([
            'client_id' => $client->id, 'project_code' => "PRJ-{$n}", 'name' => "Project {$n}", 'status' => 'active',
        ], $attrs));
    }

    private function assign($user, Project $project, array $attrs = []): void
    {
        ProjectAssignment::forceCreate(array_merge([
            'project_id' => $project->id, 'user_id' => $user->id, 'assigned_date' => '2026-01-01', 'is_active' => true,
        ], $attrs));
    }

    private function row(Project $project, string $date, float $hours = 8): array
    {
        return ['work_date' => $date, 'project_id' => $project->id, 'hours_worked' => $hours];
    }

    public function test_an_assigned_project_in_the_past_is_fine(): void
    {
        $user = $this->makeUser();
        $project = $this->project();
        $this->assign($user, $project);

        $this->assertSame([], $this->rules()->problems($user, [$this->row($project, '2026-11-10')], $this->today));
    }

    public function test_a_project_the_user_is_not_assigned_to_is_refused(): void
    {
        $user = $this->makeUser();
        $project = $this->project();

        $problems = $this->rules()->problems($user, [$this->row($project, '2026-11-10')], $this->today);

        $this->assertCount(1, $problems);
        $this->assertStringContainsString('not assigned', $problems[0]);
    }

    public function test_the_primary_project_counts_as_assigned(): void
    {
        $project = $this->project();
        $user = $this->makeUser('employee', ['project_id' => $project->id]);

        $this->assertSame([], $this->rules()->problems($user, [$this->row($project, '2026-11-10')], $this->today));
    }

    public function test_assignment_dates_are_respected(): void
    {
        $user = $this->makeUser();
        $project = $this->project();
        $this->assign($user, $project, ['assigned_date' => '2026-11-12', 'end_date' => '2026-11-14', 'is_active' => false]);

        $rules = $this->rules();

        $this->assertNotEmpty($rules->problems($user, [$this->row($project, '2026-11-11')], $this->today));
        $this->assertSame([], $rules->problems($user, [$this->row($project, '2026-11-13')], $this->today));
        $this->assertNotEmpty($rules->problems($user, [$this->row($project, '2026-11-17')], $this->today));
    }

    public function test_an_open_assignment_that_was_switched_off_gives_no_access(): void
    {
        $user = $this->makeUser();
        $project = $this->project();
        $this->assign($user, $project, ['is_active' => false]);

        $this->assertNotEmpty($this->rules()->problems($user, [$this->row($project, '2026-11-10')], $this->today));
    }

    public function test_on_hold_and_archived_projects_and_project_dates_are_refused(): void
    {
        $user = $this->makeUser();
        $hold = $this->project(['status' => 'on_hold']);
        $ended = $this->project(['end_date' => '2026-11-05']);
        $notStarted = $this->project(['start_date' => '2026-11-15']);

        foreach ([$hold, $ended, $notStarted] as $p) {
            $this->assign($user, $p);
        }

        $rules = $this->rules();

        $this->assertStringContainsString('on hold', $rules->problems($user, [$this->row($hold, '2026-11-10')], $this->today)[0]);
        $this->assertStringContainsString('ended', $rules->problems($user, [$this->row($ended, '2026-11-10')], $this->today)[0]);
        $this->assertStringContainsString('starts', $rules->problems($user, [$this->row($notStarted, '2026-11-10')], $this->today)[0]);
    }

    public function test_future_dates_are_refused_unless_allowed(): void
    {
        $user = $this->makeUser();
        $project = $this->project();
        $this->assign($user, $project);

        $rules = $this->rules();

        $this->assertSame([], $rules->problems($user, [$this->row($project, '2026-11-18')], $this->today));
        $this->assertStringContainsString('future', $rules->problems($user, [$this->row($project, '2026-11-19')], $this->today)[0]);

        SystemConfig::forceCreate(['config_key' => 'timesheet.allow_future_entries', 'config_value' => '1', 'config_type' => 'boolean']);
        $this->assertSame([], $rules->problems($user, [$this->row($project, '2026-11-19')], $this->today));
    }

    public function test_the_daily_cap_counts_every_row_for_the_date(): void
    {
        $user = $this->makeUser();
        $a = $this->project();
        $b = $this->project();
        $this->assign($user, $a);
        $this->assign($user, $b);

        $rules = $this->rules();

        $this->assertSame([], $rules->problems($user, [$this->row($a, '2026-11-10', 4), $this->row($b, '2026-11-10', 4)], $this->today));
        $this->assertStringContainsString('has 9 standard hours', $rules->problems($user, [$this->row($a, '2026-11-10', 4), $this->row($b, '2026-11-10', 5)], $this->today)[0]);
    }

    public function test_rows_without_hours_are_ignored(): void
    {
        $user = $this->makeUser();
        $project = $this->project();   // not assigned, but no hours so nothing to check

        $this->assertSame([], $this->rules()->problems($user, [$this->row($project, '2026-12-30', 0)], $this->today));
    }

    public function test_deadline_is_capped_at_the_end_of_short_months(): void
    {
        $rules = $this->rules();

        $this->assertSame('2026-11-29', $rules->deadline(Carbon::parse('2026-11-01'))->format('Y-m-d'));
        $this->assertSame('2027-02-28', $rules->deadline(Carbon::parse('2027-02-01'))->format('Y-m-d'));
    }

    public function test_lateness(): void
    {
        $rules = $this->rules();
        $month = Carbon::parse('2026-11-01');

        $this->assertSame([false, 0], $rules->lateness($month, Carbon::parse('2026-11-29 17:00')));
        $this->assertSame([true, 2], $rules->lateness($month, Carbon::parse('2026-12-01 09:00')));
    }

    public function test_a_month_closes_only_when_configured(): void
    {
        $rules = $this->rules();
        $month = Carbon::parse('2026-10-01');

        $this->assertNull($rules->closedReason($month, Carbon::parse('2026-12-20')));

        SystemConfig::forceCreate(['config_key' => 'timesheet.close_after_days', 'config_value' => '15', 'config_type' => 'integer']);
        $this->assertNull($rules->closedReason($month, Carbon::parse('2026-11-15')));
        $this->assertStringContainsString('closed', $rules->closedReason($month, Carbon::parse('2026-11-20')));
    }

    public function test_reminder_stages_follow_the_deadline(): void
    {
        $rules = $this->rules();
        $month = Carbon::parse('2026-11-01');   // due 29 Nov

        $stage = fn (string $day) => $rules->reminderStage(Carbon::parse($day), $month);

        $this->assertNull($stage('2026-11-20'));
        $this->assertSame('upcoming', $stage('2026-11-26'));
        $this->assertSame('upcoming', $stage('2026-11-28'));
        $this->assertSame('due', $stage('2026-11-29'));
        $this->assertSame('late1', $stage('2026-11-30'));
        $this->assertSame('late3', $stage('2026-12-02'));
        $this->assertSame('late7', $stage('2026-12-06'));
        $this->assertNull($stage('2026-12-10'));
    }

    public function test_only_employees_who_still_owe_a_timesheet_are_reminded(): void
    {
        $month = Carbon::parse('2026-11-01');

        $owes = $this->makeUser('employee', ['employee_type' => 'pr', 'hire_date' => '2020-01-01']);
        $draft = $this->makeUser('employee', ['employee_type' => 'pr', 'hire_date' => '2020-01-01']);
        $submitted = $this->makeUser('employee', ['employee_type' => 'pr', 'hire_date' => '2020-01-01']);
        $newHire = $this->makeUser('employee', ['employee_type' => 'pr', 'hire_date' => '2026-12-01']);
        $left = $this->makeUser('employee', ['employee_type' => 'pr', 'hire_date' => '2020-01-01', 'termination_date' => '2026-10-15']);

        $this->makeTimesheet($draft, '2026-11-01', 'draft');
        $this->makeTimesheet($submitted, '2026-11-01', 'pending_l1');

        $ids = $this->rules()->unsubmittedEmployees($month)->pluck('id')->all();

        $this->assertEqualsCanonicalizing([$owes->id, $draft->id], $ids);   // a draft still owes; new hire, leaver and submitter do not
    }
}
