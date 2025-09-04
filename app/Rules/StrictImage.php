<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Http\UploadedFile;

class StrictImage implements ValidationRule
{
    private int $maxKb;
    private int $maxWidth;
    private int $maxHeight;
    private array $mimeTypes;

    public function __construct(?int $maxKb = null, ?int $maxWidth = null, ?int $maxHeight = null, ?array $mimeTypes = null)
    {
        $this->maxKb     = $maxKb     ?? (int) config('media.limits.max_kb', 8192);
        $this->maxWidth  = $maxWidth  ?? (int) config('media.limits.max_width', 6000);
        $this->maxHeight = $maxHeight ?? (int) config('media.limits.max_height', 6000);
        $this->mimeTypes = $mimeTypes ?? (array) config('media.mime_types', ['image/jpeg','image/png','image/webp','image/avif']);
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $label = $this->displayableAttribute($attribute);

        if (!$value instanceof UploadedFile) {
            $fail(__('media.strict_image.not_file', ['attribute' => $label]));
            return;
        }

        if ($value->getSize() > ($this->maxKb * 1024)) {
            $fail(__('media.strict_image.too_large', ['attribute' => $label, 'max_kb' => $this->maxKb]));
            return;
        }

        $mime = $value->getMimeType();
        if (!in_array($mime, $this->mimeTypes, true)) {
            $allowed = implode(', ', array_map(fn($t) => str_replace('image/', '', $t), $this->mimeTypes));
            $fail(__('media.strict_image.invalid_mime', ['attribute' => $label, 'mimes' => $allowed]));
            return;
        }

        [$w, $h] = @getimagesize($value->getPathname()) ?: [null, null];
        if (!$w || !$h) {
            $fail(__('media.strict_image.unreadable', ['attribute' => $label]));
            return;
        }

        if ($w > $this->maxWidth || $h > $this->maxHeight) {
            $fail(__('media.strict_image.too_wide_or_tall', [
                'attribute'  => $label,
                'max_width'  => $this->maxWidth,
                'max_height' => $this->maxHeight,
            ]));
        }
    }

    private function displayableAttribute(string $attribute): string
    {
        foreach (["media.attributes.$attribute", "validation.attributes.$attribute"] as $key) {
            $t = __($key);
            if ($t !== $key) return $t;
        }
        return str_replace('_', ' ', $attribute);
    }
}
