@php
    $accents = [
        'info'    => ['bar' => '#2F6FDE', 'soft' => '#EAF1FD', 'label' => 'Notification'],
        'success' => ['bar' => '#1F9D61', 'soft' => '#E7F6EE', 'label' => 'Update'],
        'warning' => ['bar' => '#D98E04', 'soft' => '#FDF3DC', 'label' => 'Attention'],
        'danger'  => ['bar' => '#D64545', 'soft' => '#FCEBEB', 'label' => 'Action needed'],
    ];
    $accent = $accents[$tone] ?? $accents['info'];
    $appName = config('app.name', 'NKS Capital');
@endphp
<!DOCTYPE html>
<html lang="en" xmlns="http://www.w3.org/1999/xhtml">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light only">
    <title>{{ $heading }}</title>
    <style>
        body { margin: 0; padding: 0; width: 100% !important; background: #EEF1F5; -webkit-text-size-adjust: 100%; }
        table { border-collapse: collapse; }
        a { color: #2F6FDE; }
        @media only screen and (max-width: 620px) {
            .container { width: 100% !important; }
            .px { padding-left: 20px !important; padding-right: 20px !important; }
            .btn a { display: block !important; }
            .kv-label, .kv-value { display: block !important; width: 100% !important; padding-left: 0 !important; padding-right: 0 !important; }
            .kv-label { padding-bottom: 0 !important; }
        }
    </style>
</head>
<body style="margin:0;padding:0;background:#EEF1F5;font-family:'Segoe UI',Roboto,Helvetica,Arial,sans-serif;color:#2B3445;">

    @if ($preheader)
        <div style="display:none;max-height:0;overflow:hidden;opacity:0;color:transparent;">{{ $preheader }}</div>
    @endif

    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#EEF1F5;">
        <tr>
            <td align="center" style="padding:32px 12px;">

                <table role="presentation" class="container" width="600" cellpadding="0" cellspacing="0" style="width:600px;max-width:600px;">

                    {{-- Brand header --}}
                    <tr>
                        <td style="background:#1A2230;border-radius:12px 12px 0 0;padding:22px 32px;" class="px">
                            <table role="presentation" width="100%" cellpadding="0" cellspacing="0">
                                <tr>
                                    <td align="left">
                                        <span style="display:inline-block;background:#C8A951;color:#141B28;font-weight:800;font-size:12px;letter-spacing:1.2px;padding:6px 10px;border-radius:6px;">NKS</span>
                                        <span style="color:#FFFFFF;font-weight:800;font-size:18px;letter-spacing:2px;vertical-align:middle;margin-left:8px;">CAPITAL</span>
                                    </td>
                                    <td align="right" style="color:rgba(255,255,255,0.6);font-size:11px;letter-spacing:.8px;text-transform:uppercase;">
                                        Employee Management System
                                    </td>
                                </tr>
                            </table>
                        </td>
                    </tr>

                    {{-- Accent bar --}}
                    <tr><td style="height:4px;line-height:4px;font-size:0;background:{{ $accent['bar'] }};">&nbsp;</td></tr>

                    {{-- Card --}}
                    <tr>
                        <td class="px" style="background:#FFFFFF;padding:36px 40px 12px;border-left:1px solid #E1E6EE;border-right:1px solid #E1E6EE;">

                            <span style="display:inline-block;background:{{ $accent['soft'] }};color:{{ $accent['bar'] }};font-size:11px;font-weight:700;letter-spacing:.8px;text-transform:uppercase;padding:4px 10px;border-radius:999px;">{{ $accent['label'] }}</span>

                            <h1 style="margin:16px 0 18px;font-size:22px;line-height:1.3;font-weight:700;color:#141B28;">{{ $heading }}</h1>

                            @if ($greeting)
                                <p style="margin:0 0 14px;font-size:15px;line-height:1.6;color:#2B3445;">{{ $greeting }}</p>
                            @endif

                            @foreach ($paragraphs as $paragraph)
                                <p style="margin:0 0 14px;font-size:15px;line-height:1.65;color:#2B3445;">{!! nl2br(e($paragraph)) !!}</p>
                            @endforeach

                            @if ($code)
                                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:8px 0 18px;">
                                    <tr>
                                        <td align="center" style="background:#F5F7FA;border:1px dashed #C9D1DE;border-radius:10px;padding:18px 12px;">
                                            <span style="font-family:'SFMono-Regular',Consolas,'Liberation Mono',monospace;font-size:32px;font-weight:700;letter-spacing:10px;color:#141B28;">{{ $code }}</span>
                                        </td>
                                    </tr>
                                </table>
                            @endif

                            @if (! empty($details))
                                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:6px 0 20px;border:1px solid #E1E6EE;border-radius:10px;">
                                    @foreach ($details as $label => $value)
                                        <tr>
                                            <td class="kv-label" style="padding:10px 14px;width:36%;font-size:12px;font-weight:600;letter-spacing:.4px;text-transform:uppercase;color:#6B7689;{{ ! $loop->last ? 'border-bottom:1px solid #EEF1F5;' : '' }}">{{ $label }}</td>
                                            <td class="kv-value" style="padding:10px 14px;font-size:14px;color:#141B28;{{ ! $loop->last ? 'border-bottom:1px solid #EEF1F5;' : '' }}">{{ $value }}</td>
                                        </tr>
                                    @endforeach
                                </table>
                            @endif

                            @if ($actionUrl)
                                <table role="presentation" class="btn" cellpadding="0" cellspacing="0" style="margin:8px 0 22px;">
                                    <tr>
                                        <td align="center" style="background:{{ $accent['bar'] }};border-radius:8px;">
                                            <a href="{{ $actionUrl }}" style="display:inline-block;padding:13px 26px;font-size:15px;font-weight:600;color:#FFFFFF;text-decoration:none;border-radius:8px;">{{ $actionLabel ?: 'Open in portal' }}</a>
                                        </td>
                                    </tr>
                                </table>
                                <p style="margin:0 0 20px;font-size:12px;line-height:1.5;color:#6B7689;">
                                    Button not working? Paste this link into your browser:<br>
                                    <a href="{{ $actionUrl }}" style="color:#2F6FDE;word-break:break-all;">{{ $actionUrl }}</a>
                                </p>
                            @endif
                        </td>
                    </tr>

                    {{-- Footnote --}}
                    @if ($footnote)
                        <tr>
                            <td class="px" style="background:#FFFFFF;padding:0 40px 28px;border-left:1px solid #E1E6EE;border-right:1px solid #E1E6EE;">
                                <div style="border-top:1px solid #EEF1F5;padding-top:16px;font-size:12px;line-height:1.6;color:#6B7689;">{{ $footnote }}</div>
                            </td>
                        </tr>
                    @else
                        <tr><td style="background:#FFFFFF;height:16px;border-left:1px solid #E1E6EE;border-right:1px solid #E1E6EE;font-size:0;line-height:0;">&nbsp;</td></tr>
                    @endif

                    {{-- Footer --}}
                    <tr>
                        <td class="px" style="background:#F5F7FA;border:1px solid #E1E6EE;border-top:0;border-radius:0 0 12px 12px;padding:20px 32px;text-align:center;font-size:12px;line-height:1.6;color:#8892A4;">
                            &copy; {{ date('Y') }} {{ $appName }}. All rights reserved.<br>
                            This is an automated message from the Employee Management System. Please do not reply unless asked to.
                        </td>
                    </tr>
                </table>

            </td>
        </tr>
    </table>
</body>
</html>
