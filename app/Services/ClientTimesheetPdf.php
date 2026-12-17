<?php

namespace App\Services;

use Dompdf\Adapter\CPDF;
use Dompdf\Dompdf;
use Illuminate\Validation\ValidationException;

final class ClientTimesheetPdf
{
    private CPDF $pdf;
    private Dompdf $engine;
    private array $files = [], $doc, $layout, $tokens;
    private float $x, $y, $width, $limit, $top;
    private string $sample;

    public static function sample(object $draft, int $revision, bool $published = false): string
    {
        $rows = [];
        foreach ([[11, 'standard', 8], [11, 'overtime', 2], [13, 'weekend_holiday', 3], [14, 'standard', 8]] as [$day, $kind, $hours]) {
            $rows[] = ['work_date' => "2026-12-$day", 'project_id' => $day === 11 ? 2 : 1,
                'project' => ['name' => $day === 11 ? 'QA-Training' : 'QA-Project'],
                'entry_type' => $day === 14 ? 'leave' : 'work', 'task_description' => match ($day) {
                    11 => 'Documentation', 13 => 'Review', default => 'Annual leave',
                }, 'hour_category' => $kind, 'hours_worked' => $hours, 'is_wfh' => $day === 13];
        }

        return (new self)->generate($draft->settings, ['client' => $draft->company, 'employee' => 'QA-Employee',
            'employee_no' => 'QA-001', 'project' => 'QA-Project', 'period' => 'December 2026'],
            $rows, 'QA-Notes · Monthly work summary', null, "SAMPLE ONLY · ".($published ? 'Published' : 'Draft')." revision $revision");
    }

    public function generate(string $json, array $fields, iterable $entries, ?string $notes, $approval = null, string $sample = ''): string
    {
        $raw = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        unset($this->y);
        $this->files = [];
        $this->sample = $sample;
        $this->tokens = [];
        foreach ($fields as $key => $value) {
            $this->tokens["[[$key]]"] = (string) $value;
        }
        $this->layout = ClientTimesheetLayout::validate(['revision' => 1, 'settings' =>
            array_diff_key($raw, array_flip(['_header_logo', '_watermark_image']))])['settings'];
        $this->doc = $this->layout['document'] ?? TimesheetDocumentLayout::defaults();
        $this->engine = new Dompdf();
        $this->pdf = new CPDF('a4', $this->layout['orientation'], $this->engine);
        $m = array_map(fn ($v) => $v * 72 / 25.4, $this->doc['margins']);
        $this->x = $m['left'];
        $this->width = $this->pdf->get_width() - $this->x - $m['right'];
        $this->top = $m['top'];
        $this->limit = $this->pdf->get_height() - $m['bottom'];
        try {
            $this->image('logo', $raw['_header_logo'] ?? null);
            if ($raw['watermark']['type'] === 'image') {
                $this->image('mark', $raw['_watermark_image'] ?? null);
            }
            if ($approval) {
                $this->image('signed', 'data:image/png;base64,'.base64_encode($approval->final_signature_png));
            }
            $this->footer();
            $this->page();
            $info = implode(' · ', array_filter([$fields['employee'], $fields['employee_no'], $fields['period']]));
            $employee = fn () => $this->paragraph($info, $this->doc['employee_align']);
            $note = fn () => $this->paragraph((string) $notes, $this->doc['notes_align']);
            if ($this->doc['employee'] === 'above') {
                $employee();
            }
            $this->paragraph(ClientTimesheetLayout::title($this->layout['name'], $fields['period']), 'center', 13, true);
            if ($this->doc['employee'] === 'below') {
                $employee();
            }
            if ($this->doc['notes'] === 'before') {
                $note();
            }
            $this->table(TimesheetPresentation::table($entries));
            if ($this->doc['employee'] === 'after') {
                $employee();
            }
            $this->signatures($approval, $note);

            $this->pdf->page_script($this->footerCallback);
            return $this->pdf->output();
        } finally {
            foreach ($this->files as [$file]) {
                unlink($file);
            }
        }
    }

    private function image(string $key, ?string $data): void
    {
        if (!$data) {
            return;
        }
        $bytes = base64_decode(explode(',', $data, 2)[1] ?? '', true);
        $info = $bytes ? @getimagesizefromstring($bytes) : false;
        if (!$info || !in_array($info[2], [IMAGETYPE_PNG, IMAGETYPE_JPEG], true)) {
            throw ValidationException::withMessages(['image' => 'Invalid PDF image.']);
        }
        $file = tempnam(sys_get_temp_dir(), 'ems');
        $this->files[$key] = [$file, $info[0] / $info[1]];
        if (file_put_contents($file, $bytes) !== strlen($bytes)) {
            throw new \RuntimeException('Could not prepare PDF image.');
        }
    }

    private function picture(string $key, float $x, float $y, float $w, float $h, string $align, bool $middle = false): float
    {
        [$file, $ratio] = $this->files[$key];
        $width = min($w, $h * $ratio);
        $height = $width / $ratio;
        $this->pdf->image($file, $x + $this->offset($align, $w - $width),
            $y + ($middle ? ($h - $height) / 2 : 0), $width, $height);

        return $height;
    }

    private function offset(string $align, float $space): float
    {
        return match ($align) { 'center' => $space / 2, 'right' => $space, default => 0 };
    }

    private function rgb(string $hex): array
    {
        return array_map(fn ($pair) => hexdec($pair) / 255, str_split(substr($hex, 1), 2));
    }

    private function font(array $style): string
    {
        $family = match ($style['font'] ?? '') {
            'serif' => 'DejaVu Serif', 'mono' => 'DejaVu Sans Mono', default => 'DejaVu Sans',
        };
        $face = ($style['bold'] ?? false) ? 'bold' : '';
        $face .= ($style['italic'] ?? false) ? 'italic' : '';

        return $this->engine->getFontMetrics()->getFont($family, $face === 'bolditalic' ? 'bold_italic' : ($face ?: 'normal'));
    }

    private function lines(string $text, float $width, array $style): array
    {
        $font = $this->font($style);
        $result = [];
        foreach (preg_split('/\R/u', $text) as $part) {
            $line = '';
            foreach (preg_split('/(?<=\s)/u', $part) as $word) {
                if ($this->pdf->get_text_width($line.$word, $font, $style['size']) > $width) {
                    if ($line !== '') {
                        $result[] = rtrim($line);
                        $line = '';
                    }
                    foreach (mb_str_split($word) as $char) {
                        if ($line !== '' && $this->pdf->get_text_width($line.$char, $font, $style['size']) > $width) {
                            $result[] = $line;
                            $line = '';
                        }
                        $line .= $char;
                    }
                } else {
                    $line .= $word;
                }
            }
            $result[] = rtrim($line);
        }

        return $result;
    }

    private function write(array $lines, float $x, float $y, float $width, array $style, string $align): void
    {
        $font = $this->font($style);
        $size = $style['size'];
        $colour = $this->rgb($style['colour'] ?? '#19334b');
        foreach ($lines as $line) {
            $length = $this->pdf->get_text_width($line, $font, $size);
            $left = $x + $this->offset($align, $width - $length);
            $this->pdf->text($left, $y, $line, $font, $size, $colour);
            $y += $size * 1.35;
            if ($style['underline'] ?? false) {
                $this->pdf->line($left, $y - 1, $left + $length, $y - 1, $colour, .5);
            }
        }
    }

    private function rule(float $y, array $style): void
    {
        if ($style['border'] !== 'none') {
            $dash = match ($style['border']) { 'dashed' => [4, 3], 'dotted' => [1, 2], default => [] };
            $this->pdf->line($this->x, $y, $this->x + $this->width, $y,
                $this->rgb($style['border_colour']), $style['border_width'] * .75, $dash);
        }
    }

    private function footer(): void
    {
        $f = $this->layout['footer'];
        $s = array_replace(ClientTimesheetLayout::appearance('footer'), $f['style'] ?? []);
        $s['size'] *= .75;
        $text = strtr((string) $f['text'], $this->tokens);
        $lines = $text === '' ? [] : $this->lines($text, $this->width, $s);
        $this->limit -= (count($lines) + (int) $f['page_numbers']) * $s['size'] * 1.35 + 6 + $s['spacing'];
        $y = $this->limit + $s['spacing'];
        $this->footerCallback = function ($n, $count) use ($f, $s, $lines, $y) {
            $this->rule($y, $s);
            $this->write($lines, $this->x, $y + 3, $this->width, $s, $f['align']);
            if ($f['page_numbers']) {
                $label = match ($f['page_format'] ?? 'full') {
                    'short' => "Page $n", 'number' => (string) $n, 'fraction' => "$n / $count", default => "Page $n of $count",
                };
                $align = ($f['page_align'] ?? 'inherit') === 'inherit' ? $f['align'] : $f['page_align'];
                $this->write([$label], $this->x, $y + 3 + count($lines) * $s['size'] * 1.35, $this->width, $s, $align);
            }
        };
    }

    private \Closure $footerCallback;

    private function page(): void
    {
        if (isset($this->y)) {
            $this->pdf->new_page();
        }
        $this->y = $this->top;
        $w = $this->width;
        $mark = $this->layout['watermark'];
        if ($mark['type'] !== 'none') {
            $mw = $w * $mark['width_percent'] / 100;
            $mh = $this->limit - $this->top;
            $x = $this->x + ($w - $mw) * $mark['x_percent'] / 100;
            $this->pdf->set_opacity($mark['opacity_percent'] / 100);
            if ($mark['type'] === 'image') {
                $height = min($mh, $mw / $this->files['mark'][1]);
                $this->picture('mark', $x, $this->top + ($mh - $height) * $mark['y_percent'] / 100, $mw, $height, 'center');
            } else {
                $style = ['size' => min(40, $mw / max(1, mb_strlen($mark['text'])) * 1.45), 'bold' => true];
                $this->write([$mark['text']], $x, $this->top + ($mh - $style['size'] * 1.35) * $mark['y_percent'] / 100, $mw, $style, 'center');
            }
            $this->pdf->set_opacity(1);
        }
        if ($this->sample) {
            $this->write([$this->sample], $this->x, $this->y, $w, ['size'=>9,'bold'=>true,'colour'=>'#aa3429'], 'center');
            $this->y += 17;
        }
        $h = $this->layout['header'];
        $s = array_replace(ClientTimesheetLayout::appearance('header'), $h['style'] ?? []);
        $s['size'] *= .75;
        $logo = isset($this->files['logo']);
        $align = $h['logo_align'] ?? $h['align'];
        $inline = $logo && $h['type'] === 'text' && ($h['layout'] ?? '') === 'inline';
        $lw = $w * ($h['logo_width_percent'] ?? 25) / 100;
        $tw = $w * $h['width_percent'] / 100;
        $scale = $inline ? min(1, .97 * $w / ($lw + $tw)) : 1;
        $lw *= $scale;
        $tw *= $scale;
        $start = $inline && $align === 'center' ? ($w - $tw - $lw - .03 * $w) / 2 : 0;
        $height = 0;
        if ($logo) {
            $left = $inline ? ($align === 'right' ? $w - $lw : $start) : $this->offset($align, $w - $lw);
            $height = $this->picture('logo', $this->x + $left, $this->y, $lw, 78, 'center') + 4;
        }
        if ($h['type'] === 'text') {
            $left = $inline ? ($align === 'right' ? 0 : $w - $tw - $start) : $this->offset($h['align'], $w - $tw);
            $lines = $this->lines(strtr($h['text'], $this->tokens), $tw, $s);
            $this->write($lines, $this->x + $left, $this->y + ($inline ? 0 : $height), $tw, $s, $h['align']);
            $textHeight = count($lines) * $s['size'] * 1.35;
            $height = $inline ? max($height, $textHeight) : $height + $textHeight;
        }
        $this->y += $height + 3;
        $this->rule($this->y, $s);
        $this->y += 5 + $s['spacing'];
        if ($this->limit - $this->y < 115) {
            throw ValidationException::withMessages(['layout' => 'Reduce header, footer or margins to leave space for entries.']);
        }
    }

    private function paragraph(string $text, string $align, int $size = 9, bool $bold = false): void
    {
        if ($text === '') {
            return;
        }
        $style = compact('size', 'bold');
        foreach ($this->lines($text, $this->width, $style) as $line) {
            if ($this->y + $size * 1.35 > $this->limit) {
                $this->page();
            }
            $this->write([$line], $this->x, $this->y, $this->width, $style, $align);
            $this->y += $size * 1.35;
        }
        $this->y += 5;
    }

    private function table(array $report): void
    {
        $labels = ['date'=>'Date', 'day'=>'Day', 'project'=>'Project / Task', 'description'=>'Description',
            'wfh'=>'WFH', 'standard'=>'Standard', 'overtime'=>'Overtime', 'weekend_holiday'=>'Weekend / Holiday', 'total'=>'Total'];
        $numbers = ['standard'=>'regular', 'overtime'=>'overtime', 'weekend_holiday'=>'weekend', 'total'=>'total'];
        $columns = $this->layout['columns'];
        $widths = array_intersect_key($this->doc['widths'], array_flip($columns));
        $t = $this->doc['table'];
        $sum = $this->doc['totals'];
        $rows = [];
        foreach ($report['groups'] as $day => $entries) {
            $date = new \DateTimeImmutable($day);
            foreach ($entries as $entry) {
                $rows[] = ['date'=>$date->format('d M'), 'day'=>$date->format('D')] + $entry;
            }
        }
        $rows[] = ['date'=>$sum['label']] + $report['totals'];
        $base = ['font'=>$t['font'], 'size'=>$t['size'] * .75];
        $head = $base + ['bold'=>$t['bold'], 'colour'=>$t['text']];
        $cells = function ($row, $style) use ($widths, $columns, $t) {
            $cells = [];
            foreach ($columns as $col) {
                $width = $this->width * $widths[$col] / array_sum($widths);
                $pad = min($t['padding'] * .75, $width / 8);
                $cells[$col] = [$width, $pad, $this->lines($row[$col] ?? '', $width - 2 * $pad, $style)];
            }
            return $cells;
        };
        $paint = function ($cells, $style, $height, $fill, $heading = false, $last = false) use ($numbers, $t, $sum) {
            $x = $this->x;
            if ($fill) {
                $this->pdf->filled_rectangle($x, $this->y, $this->width, $height, $this->rgb($fill));
            }
            $dash = match ($t['border']) { 'dashed'=>[4,3], 'dotted'=>[1,2], default=>[] };
            foreach ($cells as $key => [$width, $pad, $lines]) {
                $align = $heading ? 'center' : (isset($numbers[$key]) ? 'right' : ($last ? $sum['align'] : 'left'));
                $this->write($lines, $x + $pad, $this->y + ($height - count($lines)*$style['size']*1.35)/2,
                    $width - 2*$pad, $style, $align);
                if ($t['grid'] && $t['border'] !== 'none') {
                    $this->pdf->rectangle($x, $this->y, $width, $height, $this->rgb($t['colour']), $t['thickness']*.75, $dash);
                }
                $x += $width;
            }
            $this->y += $height;
            if (!$t['grid'] && $t['border'] !== 'none') {
                $this->pdf->line($this->x, $this->y, $x, $this->y, $this->rgb($t['colour']), $t['thickness']*.75, $dash);
            }
        };
        $header = $cells($labels, $head);
        $length = fn ($cells) => max(array_map(fn ($cell) => count($cell[2]), $cells));
        $line = $base['size'] * 1.35;
        $padding = $t['padding'] * 1.5;
        $min = max($t['height']*.75, $line + $padding);
        $hh = max($min, $length($header)*$line + $padding);
        $start = function () use ($hh, $min, $paint, $header, $head, $t) {
            if ($this->limit - $this->y < $hh + $min) {
                throw ValidationException::withMessages(['columns'=>'Widen narrow columns or reduce the table font size.']);
            }
            $paint($header, $head, $hh, $t['heading'], true);
        };
        if ($this->y + $hh + $min > $this->limit) {
            $this->page();
        }
        $start();
        foreach ($rows as $i => $row) {
            $last = $i === array_key_last($rows);
            foreach ($numbers as $column => $key) {
                $row[$column] = number_format($row[$key], 2, '.', '');
            }
            $style = $base + ['bold'=>$last && $sum['bold']];
            $parts = $cells($row, $style);
            $fill = $last ? $sum['fill'] : ($t['striped'] && $i % 2 ? $t['stripe'] : null);
            if ($this->y + max($min, $length($parts)*$line + $padding) > $this->limit) {
                $this->page();
                $start();
            }
            while ($length($parts)) {
                $take = max(1, (int) floor(($this->limit - $this->y - $padding) / $line));
                $chunk = [];
                foreach ($parts as $key => [$width, $pad]) {
                    $chunk[$key] = [$width, $pad, array_splice($parts[$key][2], 0, $take)];
                }
                $paint($chunk, $style, max($min, $length($chunk)*$line + $padding), $fill, false, $last);
                if ($length($parts)) {
                    $this->page();
                    $start();
                }
            }
        }
        $this->y += 8;
    }

    private function signatures($approval, callable $note): void
    {
        $d = $this->doc;
        $positions = ['totals'=>[], 'notes'=>[], 'bottom'=>[]];
        $final = $approval?->final_approval_level;
        foreach ($d['order'] as $role) {
            $block = $d['blocks'][$role];
            if ($block['visible'] || $role === $final) {
                $positions[$block['position']][$role] = $block;
            }
        }
        $new = $d['page_break'] === 'new';
        if ($new && $d['notes'] === 'after') {
            $note();
        }
        $perRow = $d['arrangement'] === 'paired' ? 2 : 1;
        foreach ($positions as $position => $blocks) {
            if ($position === 'notes' && $d['page_break'] !== 'new' && $d['notes'] === 'after') {
                $note();
            }
            foreach (array_chunk($blocks, $perRow, true) as $index => $pair) {
                $width = $this->width / count($pair) - 12;
                $height = 0;
                $items = [];
                foreach ($pair as $role => $block) {
                    $signed = $role === $final;
                    $text = [];
                    $label = $this->lines($block['label'], $width, ['size'=>8,'bold'=>true]);
                    if ($signed) {
                        $text[] = 'Final approval ('.strtoupper($role).') · '.$approval->final_approver_name;
                        $at = TimesheetPresentation::approvalTime([
                            'final_approval_level' => $role,
                            'final_approved_at' => $approval->final_approved_at,
                        ], $role, config('app.timezone'));
                        $text[] = $at->format($block['format']).' '.$at->format(str_contains($block['format'], 'H:i') ? 'T' : 'H:i:s T');
                    } else {
                        if ($block['name']) {
                            $text[] = $this->sample ? ['employee'=>'QA-Employee','l1'=>'QA-Manager','l2'=>'QA-Director','client'=>'QA-Client'][$role] : 'Name __________________';
                        }
                        if ($block['date']) {
                            $text[] = $this->sample ? date($block['format'], strtotime('2026-12-14 16:30')) : 'Date __________________';
                        }
                    }
                    if ($block['designation'] && $block['label'] !== TimesheetDocumentLayout::ROLES[$role]) {
                        $text[] = TimesheetDocumentLayout::ROLES[$role];
                    }
                    $lines = $this->lines(implode("\n", $text), $width, ['size'=>8]);
                    $height = max($height, 50 + (count($label) + count($lines))*10.8 + $block['spacing']);
                    $items[] = [$block, $lines, $signed, $label];
                }
                if ($new || $this->y + $height > $this->limit) {
                    $this->page();
                    $new = false;
                }
                if ($this->y + $height > $this->limit) {
                    throw ValidationException::withMessages(['blocks'=>'Reduce signature spacing or page margins.']);
                }
                if ($position === 'bottom') {
                    $this->y = max($this->y, $this->limit - $height * (ceil(count($blocks) / $perRow) - $index));
                }
                foreach ($items as $i => [$b, $lines, $signed, $label]) {
                    $x = $this->x + 6 + $i * ($width + 12);
                    $w = $width * $b['width'] / 100;
                    $left = $x + $this->offset($b['align'], $width - $w);
                    $y = $this->y + $b['spacing'];
                    $this->write($label, $x, $y, $width, ['size'=>8,'bold'=>true], $b['align']);
                    $y += count($label) * 10.8;
                    if ($signed) {
                        $this->picture('signed', $left, $y, $w, 34, $b['align'], true);
                    } elseif ($this->sample) {
                        $this->write(['SAMPLE ONLY'], $x, $y + 14, $width, ['size'=>8,'italic'=>true], $b['align']);
                    }
                    if ($b['line']) {
                        $this->pdf->line($left, $y + 36, $left + $w, $y + 36, [.3,.4,.5], .6);
                    }
                    $this->write($lines, $x, $y + 39, $width, ['size'=>8], $b['align']);
                }
                $this->y += $height;
            }
        }
    }
}
