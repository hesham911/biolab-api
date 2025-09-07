<?php

namespace App\Services\V1\Media;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Intervention\Image\Laravel\Facades\Image;
use Spatie\ImageOptimizer\OptimizerChainFactory;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\MediaCollections\Exceptions\FileDoesNotExist;
use Spatie\MediaLibrary\MediaCollections\Exceptions\FileIsTooBig;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

class UploadImageService
{
    /**
     * @param Model&HasMedia $model
     * @param UploadedFile $file
     * @param string|null $collection
     * @param string|null $disk
     * @param int|null $maxWidth
     * @param bool|null $forceWebp
     * @param int|null $encodeQuality
     * @param bool $optimizeOriginal
     * @return Media
     * @throws FileDoesNotExist
     * @throws FileIsTooBig
     */
    public function handle(
        Model $model,
        UploadedFile $file,
        ?string $collection = null,
        ?string $disk = null,
        ?int $maxWidth = null,
        ?bool $forceWebp = null,
        ?int $encodeQuality = null,
        bool $optimizeOriginal = false
    ): Media {
        // 1) إعدادات من config
        $collection    = $collection    ?? (string) config('media.defaults.collection', 'images');
        $disk          = $disk          ?? (string) config('media.defaults.disk', 'media');
        $maxWidth      = $maxWidth      ?? (int)    config('media.processing.upload_max_width', 2000);
        $forceWebp     = $forceWebp     ?? (bool)   config('media.processing.force_webp', false);
        $encodeQuality = $encodeQuality ?? (int)    config('media.processing.encode_quality', 85);


        $image = Image::read($file->getPathname());

        // 3) تصغير لو أكبر من الحد
        if ($maxWidth > 0 && $image->width() > $maxWidth) {
            $image->resize($maxWidth, 0);
        }

        // 4) حدّد الامتداد النهائي
        $origExt = strtolower($file->getClientOriginalExtension() ?: 'jpg');
        $ext = $forceWebp ? 'webp' : $origExt;

        // 5) مسار مؤقت
        $tmpDir = 'tmp/media';
        Storage::disk('local')->makeDirectory($tmpDir);
        $tmpName = Str::ulid().'.'.$ext;
        $tmpPath = Storage::disk('local')->path($tmpDir.'/'.$tmpName);

        // 6) اكتب الملف بالامتداد/الجودة المختارة
        $image->encodeByExtension($ext, quality: $encodeQuality)->save($tmpPath);

        // 7) (اختياري) حسّن النسخة الأصلية قبل التسليم
        if ($optimizeOriginal) {
            try {
                $optimizer = OptimizerChainFactory::create();
                $optimizer->optimize($tmpPath);
            } catch (\Throwable $e) {
                // تجاهل خطأ التحسين ولا توقف الرفع
            }
        }

        // 8) معلومات مفيدة
        $width  = $image->width();
        $height = $image->height();
        $hash   = @hash_file('sha1', $tmpPath) ?: null;

        // 9) سلّم إلى Media Library + تنظيف
        try {
            $fileName = $this->makeStoredFileName($file, $ext);

            return $model->addMedia($tmpPath)
                ->usingFileName($fileName)
                ->withCustomProperties([
                    'original_name' => $file->getClientOriginalName(),
                    'width'         => $width,
                    'height'        => $height,
                    'sha1'          => $hash,
                ])
                ->toMediaCollection($collection, $disk);
        } finally {
            @unlink($tmpPath);
        }
    }

    protected function makeStoredFileName(UploadedFile $file, string $ext): string
    {
        $base = pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME);
        $base = Str::slug(Str::limit($base, 80, ''));
        return $base.'-'.Str::ulid().'.'.$ext;
    }
}
