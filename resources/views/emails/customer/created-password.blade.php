<!doctype html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="x-apple-disable-message-reformatting">
    <meta name="format-detection" content="telephone=no,address=no,email=no,date=no,url=no">
    <meta name="color-scheme" content="light only">
    <title>{{ __('customers.mail.subject') ?: 'Temp Password' }}</title>
</head>
<body style="margin:0;padding:0;background:#f4f5f7;">
<table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0">
    <tr>
        <td align="center" style="padding:24px;">
            <table role="presentation" width="600" cellspacing="0" cellpadding="0" border="0"
                   style="width:600px;max-width:100%;background:#ffffff;border-radius:12px;overflow:hidden;
                      font-family:Tahoma,Arial,'Cairo',sans-serif;color:#111827;">
                <tr>
                    <td style="padding:24px;text-align:right;">
                        <div style="font-size:20px;font-weight:700;margin-bottom:16px;">
                            {{ config('app.name', 'BioLab') }}
                        </div>

                        <h1 style="margin:0 0 10px 0;font-size:24px;font-weight:800;">
                            مرحبًا {{ $customer->name }}
                        </h1>
                        <p style="margin:0 0 18px 0;line-height:1.8;">
                            تم إنشاء حسابك كعميل بنجاح.
                        </p>

                        <!-- panel -->
                        <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0"
                               style="background:#f7f9fc;border:1px solid #e6edf5;border-radius:10px;margin:0 0 18px 0;">
                            <tr>
                                <td style="padding:16px;line-height:1.9;font-size:14px;">
                                    <p style="margin:0 0 8px 0;">
                                        <strong>البريد الإلكتروني:</strong>
                                        <span dir="ltr" style="unicode-bidi:bidi-override">{{ $customer->email }}</span>
                                    </p>
                                    <p style="margin:0;">
                                        <strong>كلمة المرور المؤقتة:</strong>
                                        <span dir="ltr" style="unicode-bidi:bidi-override">{{ $password }}</span>
                                    </p>
                                </td>
                            </tr>
                        </table>

                        <!-- button -->
                        <div style="text-align:center;margin:22px 0;">
                            <a href="{{ $loginUrl }}"
                               style="background:#111827;color:#ffffff;text-decoration:none;display:inline-block;
                          padding:12px 22px;border-radius:10px;font-weight:600;">
                                تسجيل الدخول
                            </a>
                        </div>

                        <p style="margin:0 0 8px 0;color:#6b7280;font-size:12px;">
                            يُفضَّل تغيير كلمة المرور بعد أول تسجيل دخول.
                        </p>

                        <p style="margin:24px 0 0 0;color:#6b7280;font-size:12px;text-align:center;">
                            © {{ date('Y') }} {{ config('app.name') }}. جميع الحقوق محفوظة.
                        </p>
                    </td>
                </tr>
            </table>
        </td>
    </tr>
</table>
</body>
</html>
