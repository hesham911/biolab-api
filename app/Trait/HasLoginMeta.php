<?php

namespace App\Trait;

trait HasLoginMeta
{
    public function loginDisplayName(): string
    {
        // غيّرها حسب بنية الموديل عندك
        return $this->name ?? ($this->full_name ?? ($this->email ?? ''));
    }

    public function loginUrl(): string
    {
        return config('app.customer_mobile');
    }

    public function roleLabel(): string
    {
        // نص اختياري لتخصيص الرسالة "عميل/مهندس/مندوب..."
        return $this->role_label ?? 'مستخدم';
    }
}
