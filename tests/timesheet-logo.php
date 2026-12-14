<?php

use App\Http\Middleware\AuditLogMiddleware;
use App\Models\AuditLog;

require __DIR__.'/timesheet-designer.php';

if (! function_exists('imagecreatetruecolor')) {
    throw new RuntimeException('Enable PHP GD with PNG and JPEG support for the logo tests.');
}
$fixture = function ($width, $height, $jpg = false) {
    $img = imagecreatetruecolor($width, $height);
    imagealphablending($img, false);
    imagesavealpha($img, true);
    imagefill($img, 0, 0, imagecolorallocatealpha($img, 20, 60, 120, 127));
    imagefilledrectangle($img, 0, 0, 4, 4, imagecolorallocate($img, 10, 40, 60));
    ob_start();
    $jpg ? imagejpeg($img) : imagepng($img);
    return ob_get_clean();
};
$png = base64_encode($fixture(1600, 400).'QA-trailing-data');
$jpeg = base64_encode($fixture(200, 60, true));
$payload = ['password' => $password, 'schema_version' => 1, 'revision' => 2, 'settings' => $loaded['settings']];
$payload['settings']['header']['text'] = 'QA-Alpha';
$payload['settings']['header']['logo_align'] = 'right';
$payload['settings']['header']['logo_width_percent'] = 35;
$check($loaded['logo_data'] === null, 'Text-only draft loads without a logo');
foreach (['not-base64', base64_encode('<svg/>'), base64_encode($fixture(2049, 1)),
    base64_encode(str_repeat('a', 1048577)), base64_encode(substr(base64_decode($png), 0, 40))] as $invalid) {
    $call('save', 'admin', 1, $payload + ['logo_upload' => $invalid], 422);
}
$call('save', 'admin', 1, $payload + ['logo_upload' => $png, 'remove_logo' => true], 422);
$call('save', 'admin', 1, $payload + ['logo_data' => 'https://example.invalid'], 422);
foreach (['logo_align' => 'bottom','logo_width_percent' => 101, 'logo_path' => 'other-client.png'] as $key => $value) {
    $bad = $payload;
    $bad['settings']['header'][$key] = $value;
    $call('save', 'admin', 1, $bad, 422);
}
$call('save', 'employee', 1, $payload + ['logo_upload' => $png], 403);
$call('save', 'admin', 1, ['password' => 'wrong'] + $payload + ['logo_upload' => $png], 422);
$check($call('show', 'admin', 1)['revision'] === 2, 'Invalid uploads, unauthorized edits and invalid settings leave revision unchanged');
$withLogo = $call('save', 'admin', 1, $payload + ['logo_upload' => $png]);
$bytes = base64_decode(explode(',', $withLogo['logo_data'])[1]);
$decoded = imagecreatefromstring($bytes);
$check(imagesx($decoded) === 1024 && imagesy($decoded) === 256, 'Proportional resizing');
$check((imagecolorat($decoded, 500, 100) >> 24) === 127, 'PNG transparency retained');
$check(!str_contains($bytes, 'QA-trailing-data'), 'Only decoded pixels are retained');
$check($withLogo['settings'] === $payload['settings'] && $withLogo['revision'] === 3, 'Logo and text settings saved together');
$check($call('show', 'super_admin', 1)['logo_data'] === $withLogo['logo_data'], 'Logo survives reopen');
$check($call('show', 'admin', 2)['logo_data'] === null, 'Other client has no logo');
$check(str_contains($render($withLogo), 'data-logo="data:image/png;base64,') && str_contains($render($withLogo), 'Remove logo'), 'Rendered designer restores the logo');
$call('save', 'admin', 1, $payload + ['remove_logo' => true], 409);
$payload['revision'] = 3;
$payload['settings']['header']['type'] = 'none';
$payload['settings']['header']['text'] = null;
$alone = $call('save', 'admin', 1, $payload);
$check($alone['logo_data'] === $withLogo['logo_data'], 'Stale removal rejected and logo-only save retains image');
$payload['revision'] = 4;
$replaced = $call('save', 'super_admin', 1, $payload + ['logo_upload' => $jpeg]);
$check(str_starts_with($replaced['logo_data'], 'data:image/jpeg;base64,'), 'JPEG replacement');
$payload['revision'] = 5;
$removed = $call('save', 'admin', 1, $payload + ['remove_logo' => true]);
$check($removed['logo_data'] === null && $removed['revision'] === 6, 'Explicit removal');
$mask = new class extends AuditLogMiddleware {
    public function testMask(array $data): array { return $this->maskSensitive($data); }
};
$masked = $mask->testMask(['logo_upload' => $png, 'data' => ['logo_data' => $withLogo['logo_data']]]);
$check($masked['logo_upload'] === '***MASKED***' && $masked['data']['logo_data'] === '***MASKED***'
    && !str_contains(AuditLog::all()->toJson(), $png), 'Image payloads excluded from audit entries');
