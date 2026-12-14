<?php

use App\Services\ClientTimesheetLayout as Layout;

require __DIR__.'/timesheet-watermark.php';

$payload['revision'] = 10;
$payload['settings']['watermark']['type'] = 'image';
$original = $call('save', 'admin', 1, $payload + ['watermark_upload' => $jpeg]);
$check(!isset($original['settings']['header']['style']), 'Legacy drafts need no backfill');

$payload['revision'] = 11;
$payload['settings']['header']['style'] = array_replace(Layout::appearance('header'), [
    'font' => 'serif', 'size' => 22, 'colour' => '#135d62', 'italic' => true,
    'border' => 'dashed', 'border_width' => 3, 'spacing' => 14,
]);
$payload['settings']['header']['text'] = "[[client]]\n[[project]]";
$payload['settings']['footer']['style'] = array_replace(Layout::appearance('footer'), [
    'font' => 'mono', 'size' => 11, 'underline' => true, 'border' => 'dotted',
    'border_colour' => '#2468ac', 'spacing' => 18,
]);
$payload['settings']['footer']['text'] = '[[employee]] · [[employee_no]] · [[period]]';
$payload['settings']['footer']['page_format'] = 'fraction';
$payload['settings']['footer']['page_align'] = 'right';
foreach ([
    'header.style.font' => 'unknown', 'header.style.colour' => 'red;',
    'header.style.size' => 37, 'header.style.spacing' => -1, 'header.style.extra' => 1,
    'footer.style.border' => 'double', 'footer.style.border_width' => 6,
    'footer.style.border_colour' => '#123', 'footer.style.italic' => 'maybe',
    'footer.page_format' => 'unknown', 'footer.page_align' => 'top',
] as $key => $invalid) {
    $bad = $payload;
    data_set($bad, 'settings.'.$key, $invalid);
    $call('save', 'admin', 1, $bad, 422);
}
$check($call('show', 'admin', 1) == $original, 'Invalid styles leave the prior revision intact');
$styled = $call('save', 'admin', 1, $payload);
$check($styled['settings'] == $payload['settings'], 'Independent styles, field markers and page options saved');
$check($styled['logo_data'] === $original['logo_data'] && $styled['watermark_data'] === $original['watermark_data'], 'Both images preserved');
$check($call('show', 'super_admin', 1) == $styled, 'Reopened draft matches the saved layout');
$call('save', 'admin', 1, $payload, 409);
$call('save', 'employee', 1, $payload, 403);
$check($call('show', 'admin', 2)['revision'] === 0, 'Stale and unauthorized writes rejected, second client unchanged');
$styledHtml = $render($styled);
$check(substr_count($styledHtml, 'insertField(') >= 11 && str_contains($styledHtml, 'Page alignment'), 'Fields available in both sections');
$check(!isset($styled['settings']['samples']) && !str_contains(json_encode($styled['settings']), 'QA-Employee'), 'Preview values stay out of saved settings');
foreach (['full', 'short', 'fraction', 'number'] as $format) {
    $payload['revision'] = $styled['revision'];
    $payload['settings']['footer']['page_format'] = $format;
    $styled = $call('save', 'super_admin', 1, $payload);
    $check($styled['settings']['footer']['page_format'] === $format, "Page format $format");
}
