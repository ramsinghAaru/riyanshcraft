<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>{{ $heading }} — {{ $brandName }}</title>
</head>
<body style="margin:0;padding:0;background-color:#FCF9F8;font-family:'Plus Jakarta Sans',Arial,Helvetica,sans-serif;color:#1B1C1C;">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background-color:#FCF9F8;padding:32px 14px;">
        <tr>
            <td align="center">
                <table role="presentation" width="600" cellpadding="0" cellspacing="0" style="max-width:600px;width:100%;background-color:#FFFFFF;border:1px solid #E9DFD0;border-radius:16px;overflow:hidden;box-shadow:0 8px 24px rgba(16,39,29,0.06);">
                    <!-- Brand Header Band (Matches Website Emerald & Walnut System) -->
                    <tr>
                        <td style="background:linear-gradient(135deg,#10271D 0%,#263D32 100%);padding:26px 32px;text-align:center;border-bottom:4px solid #765438;">
                            <img src="{{ $logoUrl }}" alt="{{ $brandName }}" style="height:56px;width:auto;display:inline-block;border-radius:6px;background:#FFFFFF;padding:4px 8px;" />
                            <div style="margin-top:10px;font-family:Georgia,'Times New Roman',serif;font-size:20px;font-weight:700;letter-spacing:2.4px;color:#FFFFFF;text-transform:uppercase;">
                                {{ $brandName }}
                            </div>
                            <div style="margin-top:4px;font-size:10px;letter-spacing:1.8px;color:#E9DFD0;text-transform:uppercase;font-weight:600;">
                                CURATED HOME DECOR &bull; WOODEN CRAFTS &bull; HANDMADE ARTISAN ATELIERS
                            </div>
                        </td>
                    </tr>

                    <!-- Body Card -->
                    <tr>
                        <td style="padding:34px 32px 26px 32px;">
                            <div style="display:inline-block;background-color:#FAF6F0;border:1px solid #E9DFD0;color:#765438;font-size:10px;font-weight:700;letter-spacing:1.6px;text-transform:uppercase;padding:5px 12px;border-radius:999px;margin-bottom:14px;">
                                {{ $eyebrow }}
                            </div>

                            <h1 style="margin:0 0 12px 0;font-family:Georgia,'Times New Roman',serif;font-size:24px;line-height:1.3;font-weight:600;color:#10271D;">
                                {{ $heading }}
                            </h1>

                            <p style="margin:0 0 10px 0;font-size:14px;line-height:1.65;color:#424844;">
                                Hello <strong style="color:#1B1C1C;">{{ $recipientName }}</strong>,
                            </p>

                            <p style="margin:0 0 24px 0;font-size:14px;line-height:1.65;color:#424844;">
                                {{ $introText }}
                            </p>

                            <!-- Spaced OTP Verification Box -->
                            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background-color:#FAF6F0;border:1.5px dashed #765438;border-radius:12px;margin:0 0 22px 0;">
                                <tr>
                                    <td style="padding:24px 20px;text-align:center;">
                                        <div style="font-size:10px;font-weight:700;letter-spacing:1.8px;text-transform:uppercase;color:#765438;margin-bottom:10px;">
                                            ONE-TIME VERIFICATION CODE
                                        </div>
                                        <div style="font-family:'Courier New',Courier,monospace;font-size:34px;font-weight:700;letter-spacing:10px;color:#10271D;background-color:#FFFFFF;border:1px solid #E9DFD0;border-radius:10px;display:inline-block;padding:12px 26px;">
                                            {{ $otpCode }}
                                        </div>
                                        <div style="margin-top:12px;font-size:12px;font-weight:600;color:#263D32;">
                                            Valid for {{ $expiryMinutes }} minutes &bull; Single-use security code
                                        </div>
                                    </td>
                                </tr>
                            </table>

                            <!-- Security Notice -->
                            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background-color:#F6F3F2;border-left:3px solid #10271D;border-radius:6px;margin-bottom:22px;">
                                <tr>
                                    <td style="padding:12px 16px;font-size:12px;line-height:1.6;color:#424844;">
                                        <strong style="color:#10271D;">Security Notice:</strong> Never share this OTP with anyone. {{ $brandName }} support or staff will never call or message asking for your verification code. If you did not initiate this request, you may safely ignore this email.
                                    </td>
                                </tr>
                            </table>

                            <div style="text-align:center;">
                                <a href="{{ rtrim((string) config('app.url', 'https://riyanshliving.in'), '/') }}" style="display:inline-block;background-color:#10271D;color:#FFFFFF;text-decoration:none;font-size:12px;font-weight:700;letter-spacing:1.2px;text-transform:uppercase;padding:12px 26px;border-radius:6px;">
                                    Visit {{ $brandName }}
                                </a>
                            </div>
                        </td>
                    </tr>

                    <!-- Standard Website Footer Strip -->
                    <tr>
                        <td style="background-color:#F6F3F2;border-top:1px solid #E9DFD0;padding:20px 32px;text-align:center;font-size:11px;line-height:1.6;color:#424844;">
                            <div style="font-weight:700;color:#10271D;text-transform:uppercase;letter-spacing:0.8px;">
                                {{ $brandName }} &bull; Powered by {{ $ownerCompany }}
                            </div>
                            <div style="margin-top:4px;">
                                {{ $adminAddress }} &bull; Support: <a href="mailto:{{ $supportEmail }}" style="color:#765438;text-decoration:underline;">{{ $supportEmail }}</a> &bull; <a href="{{ rtrim((string) config('app.url', 'https://riyanshliving.in'), '/') }}/help-desk" style="color:#10271D;text-decoration:underline;">Help Desk</a>
                            </div>
                            <div style="margin-top:6px;font-size:10px;color:#727974;">
                                {{ $legalBadge }}
                            </div>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
