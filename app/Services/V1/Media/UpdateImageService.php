<?php

namespace App\Services\V1\Media;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\MediaCollections\Exceptions\FileDoesNotExist;
use Spatie\MediaLibrary\MediaCollections\Exceptions\FileIsTooBig;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

class UpdateImageService
{
    public function __construct(private UploadImageService $uploader) {}

    /**
     * @param Model&HasMedia $model
     * @param UploadedFile $file
     * @param string|null $collection
     * @param int|null $replaceMediaId
     * @param string|null $disk
     * @param int|null $maxWidth
     * @param bool|null $forceWebp
     * @param bool $deleteAfterUpload
     * @return Media
     * @throws FileDoesNotExist
     * @throws FileIsTooBig
     */
    public function handle(
        Model $model,
        UploadedFile $file,
        ?string $collection = null,
        ?int $replaceMediaId = null,
        ?string $disk = null,
        ?int $maxWidth = null,
        ?bool $forceWebp = null,
        bool $deleteAfterUpload = true
    ): Media {
        // 1) اقرأ الديفولت من الإعدادات
        $collection = $collection ?? (string) config('media.defaults.collection', 'images');
        $disk       = $disk       ?? (string) config('media.defaults.disk', 'media');

        // 2) حدّد العنصر المراد حذفه لكن "لا تحذفه الآن"
        $toDelete = null;
        if ($replaceMediaId) {
            $toDelete = $model->media()
                ->where('id', $replaceMediaId)
                ->where('collection_name', $collection) // مهم
                ->first();
        } else {
            $toDelete = $model->getFirstMedia($collection);
        }

        // 3) ارفع الجديد أولاً (لو فشل، القديم لسه موجود)
        $newMedia = $this->uploader->handle(
            model: $model,
            file: $file,
            collection: $collection,
            disk: $disk,
            maxWidth: $maxWidth,      // لو null، الUploader هيقرأ من config
            forceWebp: $forceWebp     // لو null، الUploader هيقرأ من config
        );

        // 4) لو نجح الرفع، احذف القديم
        if ($deleteAfterUpload && $toDelete) {
            try {
                $toDelete->delete();
            } catch (\Throwable $e) {
                // ممكن تسجل Log هنا لو حابب
            }
        }

        return $newMedia;
    }
}
