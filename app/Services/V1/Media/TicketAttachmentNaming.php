<?php

namespace App\Services\V1\Media;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;

/**
 * File names for `Ticket` attachments.
 *
 * PDF attachments on a Ticket are routed to the same flat `reports/` directory
 * as report PDFs (see App\Services\CustomMediaPathGenerator), and Spatie's
 * DefaultFileRemover deletes from that directory by basename. Two attachments
 * uploaded under the same client file name — two customers each attaching
 * "report.pdf" — therefore share one physical file, and deleting either
 * destroys the other's. A client file name that happens to match a stored
 * report can reach that report's file the same way.
 *
 * New uploads are stored under a name made unique with a short random token.
 * The original file name is kept as the media's display `name`, which is what
 * the API returns alongside the URL, so nothing user-facing is lost.
 *
 * This applies to new uploads only. Existing media rows keep the file names —
 * and therefore the URLs — they were stored with.
 */
final class TicketAttachmentNaming
{
    public static function uniqueFileName(UploadedFile $file): string
    {
        $original = $file->getClientOriginalName();
        $extension = pathinfo($original, PATHINFO_EXTENSION);
        $stem = Str::limit(Str::slug(pathinfo($original, PATHINFO_FILENAME)) ?: 'attachment', 60, '');
        $token = Str::lower(Str::random(12));

        return $extension === ''
            ? "{$stem}-{$token}"
            : "{$stem}-{$token}.{$extension}";
    }

    /** The display name shown in the API, preserving what the client uploaded. */
    public static function displayName(UploadedFile $file): string
    {
        return pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME);
    }
}
