{{-- Minimal HTML e-mail layout of the panel (inline styles, table layout for e-mail clients). --}}
@props(['title' => null])

@php
    $brand = config('admin-panel.brand');
    $logo = $brand['logo'] ? (\Illuminate\Support\Str::isUrl($brand['logo']) ? $brand['logo'] : asset($brand['logo'])) : null;
@endphp

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light">
    <title>{{ $title ?? $brand['name'] }}</title>
</head>
<body style="margin:0;padding:0;background:#f5f6f8;color:#1f2937;font-family:system-ui,-apple-system,'Segoe UI',Roboto,'Helvetica Neue',Arial,sans-serif;font-size:16px;line-height:1.5;">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f5f6f8;">
        <tr>
            <td align="center" style="padding:32px 16px;">
                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:560px;">
                    <tr>
                        <td align="center" style="padding:0 0 24px;">
                            @if ($logo)
                                <img src="{{ $logo }}" alt="{{ $brand['name'] }}" style="max-height:48px;max-width:200px;">
                            @else
                                <span style="font-size:20px;font-weight:700;color:#1f2937;">{{ $brand['name'] }}</span>
                            @endif
                        </td>
                    </tr>
                    <tr>
                        <td style="background:#ffffff;border:1px solid #e1e4ea;border-radius:12px;padding:32px;">
                            {{ $slot }}
                        </td>
                    </tr>
                    <tr>
                        <td align="center" style="padding:24px 0 0;color:#5b6472;font-size:13px;">
                            {{ $brand['name'] }}
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
