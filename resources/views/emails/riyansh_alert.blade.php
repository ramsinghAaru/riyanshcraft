<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>{{ $title }} - RIYANSH LIVING</title>
</head>
<body style="margin:0;padding:0;background:#FAF6F0;font-family:Georgia,'Times New Roman',serif;color:#2C241E;">
    <table width="100%" cellpadding="0" cellspacing="0" style="padding:32px 16px;">
        <tr>
            <td align="center">
                <table width="600" cellpadding="0" cellspacing="0" style="background:#FFFFFF;border:1px solid #E6DDD0;border-radius:12px;overflow:hidden;">
                    <tr>
                        <td style="background:#FAF6F0;padding:20px 32px;border-bottom:3px solid #2E4F3E;text-align:center;">
                            <img src="{{ asset('images/riyansh-logo.png') }}" alt="RIYANSH LIVING" style="height:64px;width:auto;" />
                        </td>
                    </tr>
                    <tr>
                        <td style="padding:32px;font-family:Arial,sans-serif;line-height:1.6;">
                            <p style="margin:0 0 12px;font-size:15px;">Hello {{ $recipientName }},</p>
                            <h2 style="margin:0 0 14px;color:#7A4B2A;font-size:20px;">{{ $title }}</h2>
                            <p style="margin:0 0 20px;font-size:15px;color:#3D3229;">{{ $messageBody }}</p>
                            <a href="{{ config('app.url') }}" style="display:inline-block;background:#2E4F3E;color:#FFFFFF;text-decoration:none;padding:12px 24px;border-radius:6px;font-size:14px;font-weight:bold;">
                                Open RIYANSH LIVING
                            </a>
                        </td>
                    </tr>
                    <tr>
                        <td style="background:#F3ECE1;padding:20px 32px;font-family:Arial,sans-serif;font-size:12px;color:#5C4D40;">
                            <strong>Powered by RIYANSH TECH SOLUTIONS</strong> (Riyansh Tech Solution Shop)<br>
                            Admin: Praveen Singh • 14 Ahirkhedi, Hawabangla, Indore • Support: Help Desk (/help-desk)
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
