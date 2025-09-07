<?php

namespace App\Services\V1\Media;

use Illuminate\Database\Eloquent\Model;
use Spatie\MediaLibrary\HasMedia;

class GetImageService
{
    /**
     * @param  Model&HasMedia  $model
     */
    public function urls(Model $model, string $collection = 'images'): array
    {
        return [
            'original' => $model->getFirstMediaUrl($collection),            // original
            'web'      => $model->getFirstMediaUrl($collection, 'web'),     // 1600 webp
            'thumb'    => $model->getFirstMediaUrl($collection, 'thumb'),   // 300x300 webp
        ];
    }

    public function url(Model $model, string $collection = 'images', ?string $conversion = null): ?string
    {
        $url = $model->getFirstMediaUrl($collection, $conversion);
        return $url ?: null;
    }
}
