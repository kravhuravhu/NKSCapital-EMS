<?php

use App\Http\Controllers\API\ClientTimesheetDraftController;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Illuminate\Database\Eloquent\ModelNotFoundException;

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
DB::statement('CREATE TABLE users (id INTEGER PRIMARY KEY)');
DB::statement('CREATE TABLE clients (id INTEGER PRIMARY KEY, company_name TEXT, is_active INTEGER, status TEXT, template_id INTEGER)');
DB::statement('CREATE TABLE audit_chain_locks (id INTEGER PRIMARY KEY)');
Schema::create('audit_logs', function (Blueprint $table) {
    $table->id();
    foreach ((new AuditLog)->getFillable() as $column) {
        $table->text($column)->nullable();
    }
    $table->timestamps();
});
DB::statement("INSERT INTO clients VALUES (1,'QA-Alpha',1,'active',75),(2,'QA-Beta',1,'active',NULL),(3,'QA-Suspended',1,'suspended',NULL)");
DB::statement('INSERT INTO users VALUES (1),(2)');
$migration = require __DIR__.'/../database/migrations/2026_12_14_000021_create_client_timesheet_drafts.php';
$migration->up();
$migration->down();
$migration->up();
$check(Schema::hasTable('client_timesheet_drafts'), 'Empty migration rollback and reinstall');
foreach (['GET', 'PUT'] as $verb) {
    $route = app('router')->getRoutes()->match(Request::create('/api/v1/client/1/timesheet-draft', $verb));
    $check(in_array('auth:sanctum', $route->gatherMiddleware(), true), "$verb requires authentication");
}
$api = new ClientTimesheetDraftController();
$password = bin2hex(random_bytes(12));
$hash = Hash::make($password, ['rounds' => 4]);
$call = function ($method, $role, $id, $data = [], $expected = 200) use ($api, $hash) {
    $user = (new User)->setRawAttributes(['id' => $role === 'super_admin' ? 2 : 1, 'password' => $hash, 'role' => $role]);
    $user->setRelation('roles', collect());
    $request = Request::create('/api/v1/client/'.$id.'/timesheet-draft', $method === 'show' ? 'GET' : 'PUT', $data);
    $request->setUserResolver(fn () => $user);
    try {
        $response = $api->$method($request, $id);
        $status = $response->getStatusCode();
    } catch (HttpException $e) {
        $status = $e->getStatusCode();
    } catch (ValidationException $e) {
        $status = 422;
    } catch (ModelNotFoundException $e) {
        $status = 404;
    }
    if ($expected !== $status) {
        throw new RuntimeException("$method $role $id expected $expected, got $status");
    }
    return isset($response) ? $response->getData(true)['data'] : null;
};
foreach (['employee','manager','director','operational_manager','recruiter'] as $role) {
    $call('show', $role, 1, [], 403);
    $call('save', $role, 1, [], 403);
    $check(true, "$role cannot read or save");
}
$call('show', 'admin', 99, [], 404);
$draft = $call('show', 'admin', 1);
$check($draft['revision'] === 0 && count($draft['settings']['columns']) === 9
    && DB::table('client_timesheet_drafts')->count() === 0, 'Defaults are read-only and client-specific');
$body = ['password' => $password, 'revision' => 0, 'schema_version' => 1, 'settings' => $draft['settings']];
$body['settings']['header']['align'] = 'right';
$body['settings']['watermark']['type'] = 'text';
$body['settings']['watermark']['text'] = 'QA-Confidential';
$body['settings']['footer']['text'] = 'QA-Alpha only';
$call('save', 'admin', 3, $body, 409);
$call('save', 'admin', 1, ['password' => 'wrong'] + $body, 422);
$call('save', 'admin', 1, ['client_id' => 2] + $body, 422);
$call('save', 'admin', 1, ['schema_version' => 2] + $body, 422);
$check(true, 'Suspended client, incorrect password, ownership override and unknown version rejected');
foreach (['header.align' => 'top', 'header.file_path' => 'QA-file', 'watermark.opacity_percent' => 101,
    'watermark.x_percent' => -1, 'watermark.text' => null, 'columns.1' => 'date',
    'columns.2' => 'salary', 'columns' => ['date','day'], 'footer.page_numbers' => 'maybe'] as $key => $value) {
    $bad = $body;
    data_set($bad, 'settings.'.$key, $value);
    $call('save', 'admin', 1, $bad, 422);
}
$check(DB::table('client_timesheet_drafts')->count() === 0, 'Invalid settings leave no draft');
$first = $call('save', 'admin', 1, $body);
$check($first['revision'] === 1 && $first['settings'] == $body['settings'], 'Admin saves branding and layout');
$call('save', 'admin', 1, $body, 409);
$body['revision'] = 1;
$body['settings']['orientation'] = 'landscape';
$second = $call('save', 'super_admin', 1, $body);
$check($second['revision'] === 2 && $second['updated_by'] === 2, 'Stale writes rejected and super admin update accepted');
$other = $call('show', 'super_admin', 2);
$check($other['settings']['header']['text'] === 'QA-Beta' && $other['revision'] === 0
    && DB::table('clients')->where('id', 1)->value('template_id') === 75, 'Clients isolated and uploaded template unchanged');
$check(AuditLog::where('action', 'TIMESHEET_DRAFT_SAVED')->count() === 2
    && !str_contains(AuditLog::all()->toJson(), $password), 'Audited saves without password');
try {
    $migration->down();
} catch (RuntimeException $e) {
    if (!str_starts_with($e->getMessage(), 'Drafts exist')) {
        throw $e;
    }
}
$check(DB::table('client_timesheet_drafts')->count() === 1, 'Populated rollback protected');
