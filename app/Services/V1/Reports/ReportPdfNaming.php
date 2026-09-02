<?php

namespace App\Services\V1\Reports;

use App\Models\TicketVisit;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * Single source of truth for report PDF file names and their version numbers.
 *
 * Every `report_pdf` media item shares one flat physical directory
 * (`reports/`, see App\Services\CustomMediaPathGenerator), so a media item's
 * physical identity is its file name alone. Spatie's DefaultFileRemover deletes
 * files from that directory by *basename* — it has no notion of which media
 * owns a file — so two media rows that share a file name also share one
 * physical file, and deleting either destroys the other's PDF.
 *
 * Report file names are therefore versioned: each regeneration of a visit picks
 * the next unused version, so the replacement is written to a path the outgoing
 * media has never occupied and retiring the old media cannot touch it.
 *
 * The version is stored on the media as the `report_version` custom property
 * and is authoritative; the file name is derived from it, never parsed back out
 * of it. Legacy media predating versioning carry no property and count as
 * version 0, so the first regeneration after this was introduced produces v1.
 */
final class ReportPdfNaming
{
    /** Media custom property holding the authoritative version number. */
    public const VERSION_PROPERTY = 'report_version';

    public const COLLECTION = 'report_pdf';

    /**
     * The version recorded on a media item, or 0 for legacy media stored before
     * versioning existed. Legacy rows are never mutated to backfill this.
     */
    public static function versionOf(Media $media): int
    {
        $version = $media->getCustomProperty(self::VERSION_PROPERTY);

        if (! is_numeric($version)) {
            return 0;
        }

        return max(0, (int) $version);
    }

    /**
     * The version to use for the next report of a visit, given the media that
     * currently exist for it.
     *
     * MUST be called with a snapshot taken while the per-visit PDF advisory
     * lock is held: the lock is what makes "highest known version + 1" unique,
     * because no other request can attach a competing version in between.
     *
     * The generated name is additionally advanced past any pre-existing media
     * file name. That never triggers for versioned media — but it means a
     * legacy file name that happens to look like a versioned one can still
     * never collide with the replacement being written.
     *
     * @param  iterable<int, Media>  $existingMedia
     */
    public static function nextVersion(TicketVisit $visit, iterable $existingMedia): int
    {
        $existingFileNames = [];
        $version = 0;

        foreach ($existingMedia as $media) {
            $version = max($version, self::versionOf($media));
            $existingFileNames[] = $media->file_name;
        }

        $version++;

        while (in_array(self::fileNameFor($visit, $version), $existingFileNames, true)) {
            $version++;
        }

        return $version;
    }

    /**
     * The physical file name for a version of a visit's report.
     *
     * Keyed on `ticket_visits.id` — not the business `visit_no`, which is only
     * unique within a ticket and is not a stable storage identifier.
     */
    public static function fileNameFor(TicketVisit $visit, int $version): string
    {
        return "ticket_{$visit->ticket_id}_visit_{$visit->id}_v{$version}.pdf";
    }

    /**
     * The human-readable media name shown in the API and dashboard, which keeps
     * using the business visit number.
     */
    public static function mediaNameFor(TicketVisit $visit): string
    {
        return "Ticket {$visit->ticket_id} Visit {$visit->visit_no} Report";
    }

    /**
     * Custom properties every stored report carries: the content fingerprint
     * used for staleness, plus the version the file name was built from. The
     * two must always agree.
     *
     * @return array<string, mixed>
     */
    public static function customProperties(string $fingerprint, int $version): array
    {
        return [
            'report_fingerprint' => $fingerprint,
            self::VERSION_PROPERTY => $version,
        ];
    }
}
