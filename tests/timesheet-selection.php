<?php
use App\Services\TimesheetTemplateSelection as Selection;
use App\Models\PSTimesheet;
use App\Models\User;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
set_exception_handler(static function (Throwable $error): void {
    fwrite(STDERR, 'FAIL '.$error->getMessage().PHP_EOL);
    exit(1);
});
config(['database.default' => 'qa021', 'database.connections.qa021' => [
    'driver' => 'sqlite', 'database' => ':memory:', 'foreign_key_constraints' => true,
]]);
if (DB::connection()->getDatabaseName() !== ':memory:') {
    throw new RuntimeException('QA requires an isolated in-memory database.');
}
$check = function ($ok, $label) {
    if (! $ok) {
        throw new RuntimeException("FAIL $label");
    }
    echo "PASS $label\n";
};
DB::statement('CREATE TABLE clients (id INTEGER PRIMARY KEY, company_name TEXT, is_active INTEGER, status TEXT, template_id INTEGER)');
DB::statement("INSERT INTO clients VALUES (1,'QA-Alpha',1,'active',75),(2,'QA-Beta',1,'active',NULL),(3,'QA-Suspended',1,'suspended',NULL)");
DB::statement('CREATE TABLE projects (id INTEGER PRIMARY KEY, client_id INTEGER, project_type TEXT, name TEXT)');
DB::statement("INSERT INTO projects VALUES (10,1,'client','QA-A'),(11,1,'hybrid','QA-B'),(12,2,'client','QA-C'),(13,NULL,'internal','QA-D'),(14,3,'client','QA-E')");
DB::statement('CREATE TABLE client_templates (id INTEGER PRIMARY KEY, client_id INTEGER, is_active INTEGER, file_path TEXT)');
DB::statement("INSERT INTO client_templates VALUES (75,1,1,'private-test-path')");
DB::statement('CREATE TABLE audit_logs (id INTEGER PRIMARY KEY, action TEXT, table_name TEXT, record_id INTEGER, new_values TEXT)');
$user = (new User)->forceFill(['id'=>9,'client_id'=>2,'employee_type'=>'pr']);
$work = fn ($id) => ['project_id'=>$id,'hours_worked'=>8];
$preview = fn (...$rows) => Selection::resolve($user, $rows, [10,11,12,13,14]);
$a = $work(10);
$b = $work(12);
$other = $work('other');
$leave = ['entry_type'=>'leave','hours_worked'=>8];
$one = $preview($a, ['project_id'=>11,'overtime_hours'=>2], $a, $leave, ['project_id'=>12]);
$check(array_keys($one['groups']) === [1], 'Project overrides PR profile and ignores unused rows');
$check(count($one['groups'][1]['projects']) === 2, 'Group same-client overtime without duplicates');
$check($one['groups'][1]['template_id'] === 75, 'Select client upload');
$check(!str_contains(json_encode($one), 'private-test-path'), 'No file path or draft lookup');
$check(count($preview($a, ['project_id'=>12,'weekend_holiday_hours'=>1])['groups']) === 2, 'Separate weekend client');
$check($preview($b)['groups'][2]['template_id'] === null, 'Standard fallback');
$check(isset($preview($a,$other)['groups'][0]), 'PR Other stays internal');
$check($preview($work(14))['error'], 'Suspended client');
$check(!Selection::resolve($user, [$a], [12])['groups'], 'Injected project excluded');
$check($preview($work(99))['error'], 'Unknown project');
DB::table('client_templates')->update(['client_id'=>2]);
$check(!$preview($a)['groups'][1]['template_id'], 'Foreign template ignored');
DB::table('client_templates')->update(['client_id'=>1,'is_active'=>0]);
$check(!$preview($a)['groups'][1]['template_id'], 'Inactive template ignored');
$user->employee_type = 'ps';
$check($preview($a)['error'], 'Profile mismatch blocked');
$check($preview($a,$b)['error'], 'Mixed PS blocked');
$check($preview($work(13))['error'], 'Internal PS blocked');
$check(!$preview($b,$other)['error'], 'PS Other with profile project');
$check(!$preview($leave)['error'], 'PS leave-only fallback');
$sheet = (new PSTimesheet)->forceFill(['id'=>8,'user_id'=>9])->setRelation('details',collect([$b]));
$check(!Selection::external($user,$sheet,true)['error'], 'Legacy generation without snapshot');
DB::table('audit_logs')->insert(['action'=>'PS_TEMPLATE_GENERATED','table_name'=>'ps_timesheets','record_id'=>8,
    'new_values'=>json_encode(['selection'=>['client_id'=>1]])]);
$check(Selection::external($user,$sheet,true)['error'], 'Changed client blocked');
$sheet->user_id = 10;
$check(Selection::external($user,$sheet)['error'], 'Wrong owner blocked');
$check(Selection::resolve($user, [$b, ['project_id'=>10,'hours_worked'=>0]], null)['error'], 'Persisted zero-hour row cannot leak into PDF');
