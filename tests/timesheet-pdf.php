<?php

use App\Services\TimesheetPublication as Publication;
use App\Services\ClientTimesheetPdf as Renderer;
use Illuminate\Support\Facades\DB;

require __DIR__.'/timesheet-document.php';

(require __DIR__.'/../database/migrations/2026_12_15_000028_create_client_timesheet_publications.php')->up();
(require __DIR__.'/../database/migrations/2026_12_15_000029_create_timesheet_layout_history.php')->up();
$rev = $layout['revision'] + 1;
$draft = Publication::draft(1, $rev);
$pdf = Renderer::sample($draft, $rev);
$check(str_starts_with($pdf, '%PDF-'), 'Render saved sample');
$check(!Publication::revisions([1]), 'Preview stays private');
Publication::publish(1, $rev, 1);
$check(Publication::revisions([1,2]) === [1=>$rev], 'Publication isolated by client');
$controller = new App\Http\Controllers\TimesheetDesignerController;
$attempt = function ($role, $method, $revision, $secret, $expected) use ($controller, $hash, $check) {
    $actor = (new App\Models\User)->setRawAttributes(['id'=>1, 'role'=>$role, 'password'=>$hash]);
    $actor->setRelation('roles', collect());
    $request = Illuminate\Http\Request::create('/', $method === 'publish' ? 'POST' : 'GET',
        ['revision'=>$revision, 'password'=>$secret, 'expected'=>Publication::history(1)[0]->id]);
    $request->setUserResolver(fn () => $actor);
    try {
        $status = $controller->$method($request, 1)->getStatusCode();
    } catch (Symfony\Component\HttpKernel\Exception\HttpException $e) {
        $status = $e->getStatusCode();
    }
    $check($status === $expected, "$method $role HTTP $expected");
};
$attempt('employee', 'preview', $rev, '', 403);
$attempt('manager', 'publish', $rev, $password, 403);
$attempt('admin', 'publish', $rev, 'invalid', 422);
$attempt('admin', 'publish', $rev-1, $password, 409);
$attempt('super_admin', 'preview', $rev, '', 200);
$attempt('admin', 'publish', $rev, $password, 200);
DB::table('client_timesheet_drafts')->where('client_id', 1)->update(['revision'=>$rev+1, 'settings'=>'{}']);
$check(DB::table(Publication::TABLE)->where('client_id', 1)->value('settings') === $draft->settings, 'Subsequent edits stay private');
$group = ['name'=>'QA-Alpha','client_id'=>1,'projects'=>['QA-Blue'],'published_revision'=>$rev];
$selection = ['groups'=>[1=>$group], 'error'=>null];
$employee = (new App\Models\User)->forceFill(['first_name'=>'QA-Test','last_name'=>'Employee','employee_number'=>'QA-123']);
$sheet = (new App\Models\PRTimesheet)->forceFill(['month_year'=>'2026-12-01', 'final_approval_level'=>'l1',
    'final_approver_name'=>'QA-Approver','final_approved_at'=>'2026-12-14 10:15:00','final_signature_png'=>$fixture(180,50,false)]);
$rows = [];
for ($i=1; $i<=31; $i++) {
    $rows[] = ['work_date'=>sprintf('2026-12-%02d',$i), 'project_id'=>1, 'project'=>['name'=>'QA-Blue'],
        'task_description'=>str_repeat('QA-Details ', 14).$i, 'hours_worked'=>8, 'hour_category'=>'standard'];
}
DB::statement('CREATE TABLE projects (id INTEGER PRIMARY KEY, client_id INTEGER, project_type TEXT, name TEXT)');
DB::statement("INSERT INTO projects VALUES (1,1,'client','QA-Blue')");
DB::statement('CREATE TABLE client_templates (id INTEGER PRIMARY KEY, client_id INTEGER, is_active INTEGER)');
DB::statement('INSERT INTO client_templates VALUES (75,1,1)');
$selection = App\Services\TimesheetTemplateSelection::resolve($employee, $rows, null);
$check($selection['groups'][1]['published_revision'] === $rev && !$selection['groups'][1]['template_id'], 'Published revision overrides upload');
$finalPdf = Publication::render($selection, $sheet, $employee, $rows);
$check(str_starts_with($finalPdf, '%PDF-') && substr_count($finalPdf, '/Type /Page') >= 4, 'Multi-page signed PR');
$ps = (new App\Models\PSTimesheet)->forceFill(['month_year'=>'2026-12-01']);
$externalPdf = Publication::render($selection, $ps, $employee, $rows);
$check(str_starts_with($externalPdf, '%PDF-'), 'PS without approval image');
$selection['groups'][2] = ['client_id'=>2];
$check(Publication::render($selection, $sheet, $employee, $rows) === null, 'No mixed client branding');
$plain = App\Services\ClientTimesheetLayout::defaults('QA-Plain');
$plain['watermark']['type'] = 'text';
$plain['watermark']['text'] = 'QA-Internal';
$plain['columns'] = ['date','description','total'];
$portrait = Renderer::sample((object)['company'=>'QA-Plain','settings'=>json_encode($plain)],1);
$check(str_starts_with($portrait, '%PDF-'), 'Portrait with text watermark and reduced columns');
