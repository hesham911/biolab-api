<?php

namespace App\Services;

use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Spatie\MediaLibrary\Support\PathGenerator\PathGenerator;

class CustomMediaPathGenerator implements PathGenerator
{
    public function getPath(Media $media): string
    {
        // For PDF reports, store in 'reports' folder
        if ($media->collection_name === 'report_pdf') {
            return 'reports/';
        }

        // For attachments (PDFs from legacy), store in 'reports' folder too
        if ($media->collection_name === 'attachments') {
            // Check if it's a PDF file
            $mimeType = $media->mime_type ?? '';
            if (str_contains($mimeType, 'pdf') || pathinfo($media->file_name, PATHINFO_EXTENSION) === 'pdf') {
                return 'reports/';
            }
        }

        // For other media (signatures, etc), use default structure
        return $media->id . '/';
    }

    public function getPathForConversions(Media $media): string
    {
        return $this->getPath($media) . 'conversions/';
    }

    public function getPathForResponsiveImages(Media $media): string
    {
        return $this->getPath($media) . 'responsive-images/';
    }
}

