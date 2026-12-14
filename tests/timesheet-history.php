<?php

use App\Services\TimesheetPublication as History;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpKernel\Exception\HttpException;

require __DIR__.'/timesheet-pdf.php';

$old = History::history(1);
$check(count($old) === 1 && !isset($old[0]->settings), 'Duplicate publish ignored, no image bytes in list');
$expected = $old[0]->id;
$deny = function ($action, $code, $label) use ($check) {
    try {
        $action();
    } catch (HttpException $e) {
        $check($e->getStatusCode() === $code, $label);
        return;
    }
    throw new RuntimeException($label);
};
$deny(fn () => History::archived(2, $expected), 404, 'Foreign history inaccessible');
$settings = json_decode($draft->settings, true);
$settings['name'] = 'QA-Replacement';
$new = json_encode($settings);
DB::table('client_timesheet_drafts')->where('client_id',1)->update(['settings'=>$new]);
History::publish(1, $rev+1, 2, $expected);
$active = History::history(1)[0];
$check($active->revision === $rev+1 && $active->actor_id === 2, 'New publication and publisher');
$deny(fn () => History::publish(1, $rev+1, 1, $expected, $expected), 409, 'Reject stale tab');
$deny(fn () => History::publish(1, $rev, 1, $active->id, $expected), 409, 'Reject stale draft');
$deny(fn () => History::publish(1, $rev+1, 1, $active->id, 9999), 404, 'Reject nonexistent restore');
$check(History::revisions([1])[1] === $rev+1, 'Failed operations leave active layout intact');

$dir = sys_get_temp_dir().'/qa-history-'.bin2hex(random_bytes(12));
config(['filesystems.disks.local'=>['driver'=>'local','root'=>$dir]]);
Storage::forgetDisk('local');
$disk = Storage::disk('local');
$sheet->forceFill(['pdf_path'=>'pr-timesheets/final/qa.pdf','status'=>'approved',
    'user_id'=>9, 'pdf_hash'=>hash('sha256', $finalPdf)]);
$employee->id = 9;
$request = Illuminate\Http\Request::create('/');
$request->setUserResolver(fn () => $employee);
$read = function () use ($request, $sheet) {
    $response = (new App\Http\Controllers\API\PRTimesheetController)->approvedPdf($request, $sheet);
    ob_start();
    $response->sendContent();
    return ob_get_clean();
};
try {
    $disk->put($sheet->pdf_path, $finalPdf);
    $check($read() === $finalPdf, 'Original approved PDF downloads unchanged');
    History::publish(1, $rev+1, 1, $active->id, $expected);
    $history = History::history(1);
    $check(count($history) === 3 && $history[0]->restored_from === $expected, 'Rollback appends history');
    $check(History::revisions([1])[1] === $rev, 'Previous layout active');
    $check(History::draft(1,$rev+1)->settings === $new, 'Newer draft preserved');
    $check(History::archived(1,$history[0]->id)->settings === $draft->settings, 'Exact branding restored');
    $check($read() === $finalPdf && $sheet->isApproved(), 'Approved PDF byte-identical after rollback');
    $disk->put($sheet->pdf_path, 'QA-invalid');
    $deny($read, 409, 'Altered signed file refused');
} finally {
    $disk->delete($sheet->pdf_path);
    rmdir($dir.'/pr-timesheets/final');
    rmdir($dir.'/pr-timesheets');
    rmdir($dir);
}
DB::table(History::HISTORY)->where('id',$active->id)->update(['settings'=>'{}']);
$deny(fn () => History::publish(1,$rev+1,1,$history[0]->id,$active->id), 409, 'Corrupt snapshot rejected');
$check(DB::table('audit_logs')->where('action','TIMESHEET_LAYOUT_RESTORED')->count() === 1, 'Restore audited once');
$legacy = (array) DB::table(History::TABLE)->first();
$legacy['client_id'] = 2;
DB::table(History::TABLE)->insert($legacy);
$migration = require __DIR__.'/../database/migrations/2026_12_15_000029_create_timesheet_layout_history.php';
$migration->up();
$migration->up();
$check(count(History::history(2)) === 1 && History::history(2)[0]->revision === $rev, 'Seed existing publication exactly once');
$admin = (new App\Models\User)->setRawAttributes(['id'=>1,'password'=>$hash,'role'=>'admin']);
$admin->setRelation('roles',collect());
$preview = Illuminate\Http\Request::create('/', 'GET', ['event'=>$expected]);
$preview->setUserResolver(fn () => $admin);
$check(str_starts_with($controller->preview($preview,1)->getContent(),'%PDF-'), 'Admin archived preview');
$preview->setUserResolver(fn () => $employee->setRelation('roles',collect()));
$deny(fn () => $controller->preview($preview,1),403,'Employee denied archive preview');
$restore = Illuminate\Http\Request::create('/', 'POST', ['expected'=>$history[0]->id, 'restore'=>$expected,
    'revision'=>$rev+1, 'password'=>$password]);
$restore->setUserResolver(fn () => $employee);
$deny(fn () => $controller->publish($restore,1),403,'Employee denied restore');
$check(str_contains($layoutHtml,'Publication history') && str_contains($layoutHtml,'>Restore</button>'), 'History controls rendered');
