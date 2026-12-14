<?php

use App\Services\TimesheetDocumentLayout as Layout;

require __DIR__.'/timesheet-header-footer.php';

$payload['revision'] = $styled['revision'];
$payload['settings']['watermark']['type'] = 'image';
$doc = Layout::defaults();
$check(!isset($styled['settings']['document']), 'Legacy layout loads without a backfill');
$doc['margins']['left'] = 16;
$doc['table']['grid'] = true;
$doc['table']['striped'] = true;
$doc['widths']['description'] = 34;
$doc['totals']['label'] = 'QA-Hours';
$doc['arrangement'] = 'stacked';
$doc['page_break'] = 'new';
$doc['order'] = ['l1', 'employee', 'client', 'l2'];
$doc['blocks']['employee']['align'] = 'center';
$doc['blocks']['l1']['position'] = 'totals';
$doc['blocks']['l2']['visible'] = true;
$doc['blocks']['client']['visible'] = true;
$doc['blocks']['client']['format'] = 'd/m/Y';
$doc['blocks']['client']['position'] = 'bottom';
$doc['blocks']['client']['label'] = 'QA-Acceptance';
$doc['blocks']['client']['width'] = 75;
$payload['settings']['document'] = $doc;
$call('save', 'employee', 1, $payload, 403);
$call('save', 'manager', 1, $payload, 403);
$call('save', 'director', 1, $payload, 403);
$check(true, 'Signatory roles do not gain designer permissions');
foreach ([
    'order' => ['l1','l1','employee','client'],
    'order.3' => 'custom',
    'blocks.employee.signature_png' => 'QA-invalid',
    'blocks.l1.approved_at' => '2026-12-14',
    'blocks.client.name' => 'QA-not-a-boolean',
    'blocks.l2.signer_id' => 1,
    'blocks.client.width' => 101,
    'blocks.l1.align' => 'bottom',
    'blocks.l2.position' => 'custom',
    'blocks.l2.format' => 'unknown',
    'blocks.employee.label' => '',
    'table.heading' => 'red',
    'table.padding' => -1,
    'margins.left' => 36,
    'widths.date' => 0,
    'totals.label' => '',
    'page_break' => 'unknown',
] as $key => $invalid) {
    $bad = $payload;
    data_set($bad, 'settings.document.'.$key, $invalid);
    $call('save', 'admin', 1, $bad, 422);
}
$bad = $payload;
unset($bad['settings']['document']['blocks']['l2']);
$call('save', 'admin', 1, $bad, 422);
$check($call('show', 'admin', 1) == $styled, 'Invalid settings and approval data rejected without writing');
$layout = $call('save', 'admin', 1, $payload);
$check($layout['settings']['document'] == $doc, 'Independent slot properties and ordering round-trip');
$check($layout['watermark_data'] === $styled['watermark_data'] && $layout['logo_data'] === $styled['logo_data'], 'Both images survive changes');
$check($call('show', 'super_admin', 1) == $layout, 'Reopen with super admin');
$call('save', 'admin', 1, $payload, 409);
$check($call('show', 'admin', 2)['revision'] === 0, 'Stale save denied and unrelated client unchanged');
$layoutHtml = $render($layout);
$check(str_contains($layoutHtml, 'SAMPLE ONLY') && str_contains($layoutHtml, 'Start signatures on a new page'), 'Labelled placeholders and pagination controls rendered');
$check(!str_contains(json_encode($layout['settings']), 'QA-Manager'), 'Preview names stay outside the saved layout');
$payload['revision'] = $layout['revision'];
$payload['settings']['document']['blocks']['client']['visible'] = '0';
$payload['settings']['document']['table']['height'] = '32';
$normalized = $call('save', 'super_admin', 1, $payload)['settings']['document'];
$check($normalized['blocks']['client']['visible'] === false && $normalized['table']['height'] === 32, 'Browser form values normalized');
