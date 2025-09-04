@component('mail::message')
    # مرحبًا {{ $admin->name }}

    تم إنشاء حسابك الإداري بنجاح.

    @component('mail::panel')
        **البريد الإلكتروني:** {{ $admin->email }}
        **كلمة المرور المؤقتة:** {{ $password }}
    @endcomponent

    @component('mail::button', ['url' => $loginUrl])
        تسجيل الدخول
    @endcomponent

    > يُفضَّل تغيير كلمة المرور بعد أول تسجيل دخول.

    شكراً لك،
    {{ config('app.name') }}
@endcomponent
