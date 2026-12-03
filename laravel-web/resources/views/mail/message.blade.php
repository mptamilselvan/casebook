<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $heading }}</title>
</head>
<body style="margin:0;background:#ffffff;color:#1f2937;font-family:Arial,sans-serif;">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#ffffff;padding:32px 16px;">
        <tr>
            <td align="center">
                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:480px;background:#ffffff;border:1px solid #e5e7eb;border-radius:16px;padding:32px;">
                    <tr>
                        <td>
                            <h1 style="margin:0 0 12px;font-size:22px;">{{ $heading }}</h1>
                            @foreach ($paragraphs as $paragraph)
                                <p style="margin:0 0 16px;font-size:15px;line-height:1.5;color:#4b5563;">{{ $paragraph }}</p>
                            @endforeach
                            @if (! empty($highlight))
                                <p style="margin:0 0 16px;font-size:18px;font-weight:700;line-height:1.5;word-break:break-all;">{{ $highlight }}</p>
                            @endif
                            @if (! empty($actionUrl))
                                <p style="margin:0 0 20px;">
                                    <a href="{{ $actionUrl }}" style="display:inline-block;background:#2563eb;color:#ffffff;text-decoration:none;border-radius:8px;padding:12px 18px;font-weight:600;">
                                        {{ $actionLabel }}
                                    </a>
                                </p>
                                <p style="margin:0;font-size:13px;line-height:1.5;color:#6b7280;word-break:break-all;">{{ $actionUrl }}</p>
                            @endif
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
