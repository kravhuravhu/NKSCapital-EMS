<?php

namespace App\Services;

use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

final class ClientTimesheetLayout
{
    public const VERSION = 1;
    public const COLUMNS = [
        'date', 'day', 'project', 'description', 'wfh',
        'standard', 'overtime', 'weekend_holiday', 'total',
    ];

    public const FIELDS = [
        'client' => 'Client', 'employee' => 'Employee', 'employee_no' => 'Employee number',
        'project' => 'Project', 'period' => 'Month and year',
    ];

    public static function appearance(string $part): array
    {
        $header = $part === 'header';

        return [
            'font' => 'sans', 'size' => $header ? 19 : 12,
            'colour' => $header ? '#235792' : '#273c58',
            'bold' => $header, 'italic' => false, 'underline' => false,
            'spacing' => $header ? 0 : 10,
            'border' => $header ? 'none' : 'solid', 'border_width' => 1,
            'border_colour' => '#d7e1ec',
        ];
    }

    private static function appearanceRules(string $part): array
    {
        $prefix = "settings.$part.style";
        $colour = ['sometimes', 'required', 'string', 'regex:/^#[a-fA-F0-9]{6}$/D'];

        return [
            $prefix => ['sometimes', 'array:'.implode(',', array_keys(self::appearance($part)))],
            "$prefix.font" => ['sometimes', 'required', 'in:sans,serif,mono'],
            "$prefix.size" => ['sometimes', 'required', 'integer', 'between:8,36'],
            "$prefix.colour" => $colour,
            "$prefix.bold" => ['sometimes', 'boolean'],
            "$prefix.italic" => ['sometimes', 'boolean'],
            "$prefix.underline" => ['sometimes', 'boolean'],
            "$prefix.spacing" => ['sometimes', 'required', 'integer', 'between:0,48'],
            "$prefix.border" => ['sometimes', 'required', 'in:none,solid,dashed,dotted'],
            "$prefix.border_width" => ['sometimes', 'required', 'integer', 'between:1,5'],
            "$prefix.border_colour" => $colour,
        ];
    }

    public static function defaults(string $company): array
    {
        return [
            'name' => '[[period]] Timesheet',
            'orientation' => 'portrait',
            'header' => ['type' => 'text', 'text' => $company, 'align' => 'left', 'width_percent' => 30],
            'watermark' => [
                'type' => 'none', 'text' => null, 'x_percent' => 50, 'y_percent' => 50,
                'width_percent' => 45, 'opacity_percent' => 10,
            ],
            'footer' => ['text' => null, 'align' => 'center', 'page_numbers' => true],
            'columns' => self::COLUMNS,
        ];
    }

    public static function title(string $name, string $period): string
    {
        [$month, $year] = array_pad(explode(' ', trim($period), 2), 2, '');
        return strtr($name, ['[[period]]' => $period, '[[month]]' => $month, '[[year]]' => $year]);
    }

    // The server keeps image bytes separate from editable layout fields.
    public static function validate(array $input): array
    {
        $alignment = ['required', 'in:left,center,right'];
        $text = ['nullable', 'string', 'max:255'];
        $width = ['required', 'integer', 'between:1,100'];
        $data = Validator::make($input, [
            'revision' => ['required', 'integer', 'min:0', 'max:4294967294'],
            'settings' => ['required', 'array:name,orientation,header,watermark,footer,columns,document'],
            'settings.document' => ['sometimes', 'required', 'array'],
            'settings.name' => ['required', 'string', 'max:120'],
            'settings.orientation' => ['required', 'in:portrait,landscape'],
            'settings.header' => ['required', 'array:type,text,align,width_percent,logo_align,logo_width_percent,layout,style'],
            ...self::appearanceRules('header'),
            'settings.header.layout' => ['sometimes', 'required', 'in:stacked,inline'],
            'settings.header.type' => ['required', 'in:none,text'],
            'settings.header.text' => ['present', 'required_if:settings.header.type,text', ...$text],
            'settings.header.align' => $alignment,
            'settings.header.width_percent' => $width,
            'settings.header.logo_align' => ['sometimes', ...$alignment],
            'settings.header.logo_width_percent' => ['sometimes', 'required', 'integer', 'between:5,100'],
            'settings.watermark' => ['required', 'array:type,text,x_percent,y_percent,width_percent,opacity_percent'],
            'settings.watermark.type' => ['required', 'in:none,text,image'],
            'settings.watermark.text' => ['present', 'required_if:settings.watermark.type,text', ...$text],
            'settings.watermark.x_percent' => ['required', 'integer', 'between:0,100'],
            'settings.watermark.y_percent' => ['required', 'integer', 'between:0,100'],
            'settings.watermark.width_percent' => $width,
            'settings.watermark.opacity_percent' => $width,
            'settings.footer' => ['required', 'array:text,align,page_numbers,style,page_format,page_align'],
            ...self::appearanceRules('footer'),
            'settings.footer.page_format' => ['sometimes', 'required', 'in:full,short,number,fraction'],
            'settings.footer.page_align' => ['sometimes', 'required', 'in:inherit,left,center,right'],
            'settings.footer.text' => ['present', 'nullable', 'string', 'max:500'],
            'settings.footer.align' => $alignment,
            'settings.footer.page_numbers' => ['required', 'boolean'],
            'settings.columns' => ['required', 'array', 'list', 'contains:date,total'],
            'settings.columns.*' => ['required', 'string', 'distinct', Rule::in(self::COLUMNS)],
        ], [], ['settings.name' => 'template name'])->validate();

        $settings = $data['settings'];
        if (isset($settings['document'])) {
            $settings['document'] = TimesheetDocumentLayout::validate($settings['document']);
        }
        foreach (['header', 'watermark'] as $key) {
            foreach ($settings[$key] as $field => $value) {
                if (str_ends_with($field, '_percent')) {
                    $settings[$key][$field] = (int) $value;
                }
            }
        }
        $settings['footer']['page_numbers'] = (bool) $settings['footer']['page_numbers'];

        foreach (['header', 'footer'] as $part) {
            foreach ($settings[$part]['style'] ?? [] as $key => $value) {
                $settings[$part]['style'][$key] = match ($key) {
                    'bold', 'italic', 'underline' => (bool) $value,
                    'spacing', 'size', 'border_width' => (int) $value,
                    default => $value,
                };
            }
        }

        return ['revision' => (int) $data['revision'], 'settings' => $settings];
    }
}
