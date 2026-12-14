<?php

use App\Http\Middleware\RoleMiddleware;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Blade;

require __DIR__.'/client-timesheet-drafts.php';

foreach (['GET', 'POST'] as $verb) {
    $request = Request::create('/portal/admin/timesheet-designer/1', $verb);
    $request->headers->set('Accept', 'application/json');
    $route = app('router')->getRoutes()->match($request);
    $check(!array_diff(['web','auth','api.token','2fa.enrolled','role:admin,super_admin'], $route->gatherMiddleware()),
        "$verb uses the authenticated admin group");
    foreach (['employee','manager','director','operational_manager','recruiter','admin','super_admin'] as $role) {
        $actor = (new User)->setRawAttributes(['id' => 1, 'role' => $role]);
        Auth::setUser($actor->setRelation('roles', collect()));
        $response = (new RoleMiddleware)->handle($request, fn () => response('ok'), 'admin', 'super_admin');
        $check($response->status() === (in_array($role, ['admin','super_admin']) ? 200 : 403), "$verb $role access");
    }
}

// Render the actual Blade content in isolation from the portal shell and Vite.
$source = file_get_contents(__DIR__.'/../resources/views/admin/timesheet-designer.blade.php');
$fragment = substr($source, strpos($source, '<style>'), strpos($source, '@endsection') - strpos($source, '<style>'));
$render = fn ($draft, $error = null) => Blade::render($fragment, [
    'clients' => collect([1 => 'QA-Alpha', 2 => 'QA-Beta']),
    'clientId' => $draft ? 1 : null, 'draft' => $draft, 'error' => $error,
]);
$check(str_contains($render(null), 'Choose a client'), 'Client picker');
$check(!str_contains($render(null, 'Storage unavailable'), 'Save draft'), 'Missing storage blocks editor');
$loaded = $call('show', 'admin', 1);
$loaded['settings']['header']['text'] = 'QA-<script>alert(1)</script>';
$html = $render($loaded);
$check(!str_contains($html, '<script>alert(1)') && str_contains($html, 'timesheetDesigner(')
    && str_contains($html, '/portal/admin/timesheet-designer/1'), 'Escaped draft and client-specific save URL');
$check(str_contains($html, 'Live preview') && str_contains($html, 'Save draft'), 'Editor and sample preview');
$check(!str_contains($html, $password), 'No password included in rendered editor');

$check(str_contains($html, 'function timesheetDesigner(')
    && strpos($html, 'function timesheetDesigner(') < strpos($html, 'x-data="timesheetDesigner('),
    'Designer is defined before Alpine initializes');
$check(!str_contains($html, 'http://') && str_contains($html, 'value="/portal/admin/timesheet-designer/1"')
    && str_contains($html, "mode: 'same-origin'"), 'Designer stays on the current secure origin');
