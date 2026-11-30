<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>A case was shared with you</title>
</head>
<body style="margin:0;background:#ffffff;color:#1f2937;font-family:Arial,sans-serif;">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#ffffff;padding:32px 16px;">
        <tr>
            <td align="center">
                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:480px;background:#ffffff;border:1px solid #e5e7eb;border-radius:16px;padding:32px;">
                    <tr>
                        <td>
                            <h1 style="margin:0 0 12px;font-size:22px;">A case was shared with you</h1>
                            <p style="margin:0 0 8px;font-size:15px;line-height:1.5;color:#4b5563;">
                                Use this case id to find the shared case.
                            </p>
                            <p style="margin:0;font-size:18px;font-weight:700;line-height:1.5;word-break:break-all;">
                                {{ $case->case_unique_id }}
                            </p>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
