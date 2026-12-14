<?php

namespace App\Services;

use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/** Presentation preferences only. Signatures and approval state belong to the workflow. */
final class TimesheetDocumentLayout
{
    public const ROLES = [
        'employee' => 'Employee', 'l1' => 'Project Manager (L1)',
        'l2' => 'Operational Manager / Director (L2)', 'client' => 'Client Representative',
    ];

    public static function defaults(): array
    {
        $blocks = [];
        foreach (self::ROLES as $role => $title) {
            $blocks[$role] = [
                'visible' => in_array($role, ['employee', 'l1'], true),
                'label' => $title, 'align' => $role === 'employee' ? 'left' : 'right',
                'position' => 'notes', 'width' => 65, 'spacing' => 8,
                'line' => true, 'name' => true, 'designation' => true, 'date' => true,
                'format' => 'd M Y',
            ];
        }

        return [
            'margins' => ['top' => 12, 'right' => 12, 'bottom' => 12, 'left' => 12],
            'widths' => ['date' => 9, 'day' => 6, 'project' => 15, 'description' => 25, 'wfh' => 6,
                'standard' => 10, 'overtime' => 10, 'weekend_holiday' => 12, 'total' => 7],
            'table' => [
                'height' => 28, 'padding' => 4, 'font' => 'sans', 'size' => 10, 'bold' => true,
                'heading' => '#203f64', 'text' => '#ffffff', 'striped' => false, 'stripe' => '#eef4fa',
                'border' => 'solid', 'thickness' => 1, 'colour' => '#d7e1ec', 'grid' => false,
            ],
            'employee' => 'below', 'employee_align' => 'left',
            'notes' => 'after', 'notes_align' => 'left',
            'totals' => ['label' => 'Totals', 'bold' => true, 'fill' => '#edf3f8', 'align' => 'right'],
            'arrangement' => 'paired', 'page_break' => 'auto',
            'order' => array_keys(self::ROLES), 'blocks' => $blocks,
        ];
    }

    public static function validate(mixed $value): array
    {
        $defaults = self::defaults();
        $allowed = static fn ($keys) => ['required', 'array:'.implode(',', array_keys($keys))];
        $number = static fn ($min, $max) => ['required', 'integer', "between:$min,$max"];
        $align = ['required', 'in:left,center,right'];
        $bool = ['required', 'boolean'];
        $colour = ['required', 'string', 'regex:/^#[a-fA-F0-9]{6}$/D'];
        $rules = [
            'document' => $allowed($defaults),
            'document.employee' => ['required', 'in:above,below,after'],
            'document.employee_align' => $align,
            'document.notes' => ['required', 'in:before,after,hidden'],
            'document.notes_align' => $align,
            'document.arrangement' => ['required', 'in:paired,stacked'],
            'document.page_break' => ['required', 'in:auto,new'],
            'document.order' => ['required', 'array', 'list', 'size:4'],
            'document.order.*' => ['required', 'string', 'distinct', Rule::in(array_keys(self::ROLES))],
            'document.blocks.*.visible' => $bool,
            'document.blocks.*.label' => ['required', 'string', 'max:80'],
            'document.blocks.*.align' => $align,
            'document.blocks.*.position' => ['required', 'in:totals,notes,bottom'],
            'document.blocks.*.width' => $number(10, 100),
            'document.blocks.*.spacing' => $number(0, 40),
            'document.blocks.*.format' => ['required', 'in:d M Y,d/m/Y,Y-m-d,d M Y H:i'],
            'document.totals.label' => ['required', 'string', 'max:40'],
            'document.totals.align' => $align,
            'document.totals.fill' => $colour,
            'document.totals.bold' => $bool,
            'document.table.height' => $number(16, 70),
            'document.table.padding' => $number(0, 12),
            'document.table.font' => ['required', 'in:sans,serif,mono'],
            'document.table.size' => $number(8, 18),
            'document.table.bold' => $bool, 'document.table.striped' => $bool, 'document.table.grid' => $bool,
            'document.table.border' => ['required', 'in:none,solid,dashed,dotted'],
            'document.table.thickness' => $number(1, 4),
        ];
        foreach (['blocks', 'margins', 'widths', 'table', 'totals'] as $key) {
            $rules["document.$key"] = $allowed($defaults[$key]);
        }
        foreach ($defaults['blocks'] as $role => $block) {
            $rules["document.blocks.$role"] = $allowed($block);
        }
        foreach (['line', 'name', 'designation', 'date'] as $key) {
            $rules["document.blocks.*.$key"] = $bool;
        }
        foreach (['heading', 'text', 'stripe', 'colour'] as $key) {
            $rules["document.table.$key"] = $colour;
        }
        foreach (['margins' => [0, 35], 'widths' => [3, 60]] as $key => $range) {
            foreach (array_keys($defaults[$key]) as $field) {
                $rules["document.$key.$field"] = $number(...$range);
            }
        }
        $data = Validator::make(['document' => $value], $rules)->validate()['document'];
        // Form-encoded requests may represent booleans and numbers as strings.
        return self::normalize($data, $defaults);
    }

    private static function normalize(array $data, array $defaults): array
    {
        foreach ($defaults as $key => $default) {
            $data[$key] = match (true) {
                is_array($default) => self::normalize($data[$key], $default),
                is_bool($default) => (bool) $data[$key],
                is_int($default) => (int) $data[$key],
                default => $data[$key],
            };
        }

        return $data;
    }
}
