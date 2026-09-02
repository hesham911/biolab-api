<?php

namespace App\Services\V1;

use App\Enum\SignatureRoleEnum;
use App\Enum\TicketStatusEnum;
use App\Enum\VisitSourceEnum;
use App\Events\TicketCompleted;
use App\Events\TicketStatusChanged;
use App\Jobs\SendWhatsAppOnEngineerSignatureJob;
use App\Models\ReceivedByOption;
use App\Models\Ticket;
use App\Models\TicketReportForm;
use App\Models\TicketReportSignature;
use App\Models\TicketVisit;
use App\Notifications\V1\Tickets\TicketEventNotification;
use App\Services\V1\Reports\ReportPdfNaming;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

class TicketReportService
{
    /**
     * A non-fatal warning surfaced to the API when the database work committed
     * successfully but the PDF report could not be regenerated afterwards.
     * Reset at the start of each mutating entry point and read by controllers.
     */
    private ?string $pdfRegenerationWarning = null;

    public function __construct(
        private TicketStateService $stateService,
        private VisitService $visitService,
        private PdfReportService $pdfService
    ) {}

    /**
     * The PDF-regeneration warning from the most recent mutating call, or null
     * when the report was regenerated (or nothing needed regenerating).
     */
    public function pdfRegenerationWarning(): ?string
    {
        return $this->pdfRegenerationWarning;
    }

    public function submitReportForm(TicketVisit $visit, array $formData): TicketReportForm
    {
        $this->pdfRegenerationWarning = null;

        $reportForm = DB::transaction(function () use ($visit, $formData) {
            // Validate received by options if provided
            if (isset($formData['received_by']) && is_array($formData['received_by'])) {
                $validOptions = ReceivedByOption::whereIn('id', $formData['received_by'])
                    ->where('is_active', true)
                    ->pluck('id')
                    ->toArray();

                if (count($validOptions) !== count($formData['received_by'])) {
                    throw new \InvalidArgumentException('Invalid received by options provided');
                }
            }

            // Map canonical materials input to storage.
            //  - key absent            => preserve existing materials_used
            //  - materials: []         => clear (materials_used = null)
            //  - materials: [ ... ]    => replace with normalized array
            if (array_key_exists('materials', $formData)) {
                $materials = TicketReportForm::normalizeMaterials($formData['materials'] ?? []);
                $formData['materials_used'] = empty($materials) ? null : $materials;
                unset($formData['materials']);
            }

            // Create or update report form
            $reportForm = $visit->reportForm()->updateOrCreate(
                ['ticket_visit_id' => $visit->id],
                $formData
            );

            // Transition ticket to need_signature regardless of completeness
            // (signature is the only missing piece). No PDF work inside the
            // transaction — the destructive report_pdf replacement runs only
            // after commit so a rollback can never orphan the stored report.
            $ticket = $visit->ticket;
            $actor = Auth::user();
            $actor = $actor instanceof \App\Models\User ? $actor : null;
            $this->stateService->onFinishVisit($ticket, $visit, $reportForm, $actor);

            return $reportForm;
        });

        // Post-commit: refresh the stored PDF. A failure here leaves the report
        // form saved and the previous PDF (if any) intact.
        $this->regenerateReportPdfAfterCommit($visit->fresh());

        return $reportForm;
    }

    public function addSignature(
        TicketVisit $visit,
        SignatureRoleEnum $role,
        string $name,
        UploadedFile $signatureFile,
        string $source,
        ?int $rating = null,
        ?string $ratingNote = null
    ): TicketReportSignature {
        $signatures = $this->addSignatures($visit, [[
            'role' => $role,
            'name' => $name,
            'file' => $signatureFile,
            'rating' => $rating,
            'rating_note' => $ratingNote,
        ]], $source);

        return $signatures[$role->value];
    }

    /**
     * Record one or more signatures for a visit in a single atomic operation.
     *
     * Every precondition is checked before anything is written, so a request
     * carrying both a customer and an engineer signature can never persist one
     * and fail the other. The downstream side effects (status transition, PDF
     * regeneration, WhatsApp) run once for the batch rather than once per
     * signature.
     *
     * @param  array<int, array{role: SignatureRoleEnum, name: string, file: UploadedFile, rating?: ?int, rating_note?: ?string}>  $signatures
     * @return array<string, TicketReportSignature> keyed by role value
     */
    public function addSignatures(TicketVisit $visit, array $signatures, string $source): array
    {
        $this->pdfRegenerationWarning = null;

        // ── Phase 1: durable database work, atomically ───────────────────────
        // Only the signature rows and the ticket/visit status change happen
        // here. No destructive PDF replacement and no external notifications, so
        // a rollback can never leave a media record pointing at a deleted file
        // and a failing notification can never undo a saved signature.
        $created = DB::transaction(function () use ($visit, $signatures, $source) {
            // Serialise concurrent signature requests for this visit so the
            // "already signed" guard below cannot be raced past. Without this
            // two simultaneous same-role requests would both pass the check and
            // the second would hit the unique index as a raw QueryException.
            TicketVisit::query()->whereKey($visit->id)->lockForUpdate()->first();

            // ── Guard everything up front: no partial writes ─────────────────
            $report = $visit->reportForm;
            if (! $report) {
                throw new \InvalidArgumentException('Visit must have a report form before adding signature');
            }

            $seen = [];
            foreach ($signatures as $input) {
                $role = $input['role'];

                if (isset($seen[$role->value])) {
                    throw new \InvalidArgumentException('Duplicate signature role in the same request');
                }
                $seen[$role->value] = true;

                if ($visit->signatures()->where('signed_by_role', $role)->exists()) {
                    throw new \InvalidArgumentException('تم التوقيع سابقًا على هذه الزيارة لهذا الدور');
                }

                // Rating is customer feedback only; engineer signatures pass null.
                $rating = $input['rating'] ?? null;
                if ($rating !== null && ($rating < 1 || $rating > 5)) {
                    throw new \InvalidArgumentException('Rating must be between 1 and 5 stars');
                }
            }

            // ── Write ────────────────────────────────────────────────────────
            $created = [];
            foreach ($signatures as $input) {
                try {
                    $signature = TicketReportSignature::create([
                        'ticket_visit_id' => $visit->id,
                        'signed_by_role' => $input['role'],
                        'name' => $input['name'],
                        'source' => $source,
                        'rating' => $input['rating'] ?? null,
                        'rating_note' => $input['rating_note'] ?? null,
                        'signed_at' => now(),
                    ]);
                } catch (QueryException $e) {
                    // Unique (ticket_visit_id, signed_by_role) violation: another
                    // request won the race. Surface the normal 409 conflict
                    // rather than an unhandled database exception.
                    if ($this->isUniqueViolation($e)) {
                        throw new \InvalidArgumentException('تم التوقيع سابقًا على هذه الزيارة لهذا الدور');
                    }

                    throw $e;
                }

                $signature->addMedia($input['file'])
                    ->toMediaCollection('signature');

                $created[$input['role']->value] = $signature;
            }

            // Status transition (need_signature → complete/incomplete once both
            // roles are present). Pure database work.
            $actor = Auth::user();
            $actor = $actor instanceof \App\Models\User ? $actor : null;
            $this->stateService->onSignatureAdded($visit->ticket, $visit, $report, $actor);

            return $created;
        });

        // ── Phase 2: post-commit side effects ────────────────────────────────
        // The database is now committed. PDF regeneration and notifications run
        // here; any failure is isolated and never rolls back the saved data.
        $this->afterSignaturesCommitted($visit->fresh(), $created, $source);

        return $created;
    }

    /**
     * Post-commit side effects for a signature batch: refresh the stored PDF and
     * fan out notifications. Each concern is isolated so a failure in one cannot
     * corrupt the committed signatures, the ticket/visit status, or the report
     * files, and cannot cause a misleading duplicate-signature retry.
     *
     * @param  array<string, TicketReportSignature>  $created
     */
    private function afterSignaturesCommitted(TicketVisit $visit, array $created, string $source): void
    {
        // 1. Refresh the PDF FIRST, before any notification. If it fails the
        //    report is left stale-but-recoverable (reportPdfIsStale() stays true
        //    and ensureReportPdfCurrent() will retry on download or via the
        //    admin command). Doing this before notifications guarantees a
        //    notification-provider failure below can never prevent the report
        //    from being brought up to date later — the retry path is derived
        //    from committed data, not from anything scheduled here.
        $this->regenerateReportPdfAfterCommit($visit);

        // 2. In-app notifications — one failing provider must not affect the
        //    others or the already-committed data.
        $ticket = $visit->ticket->fresh();
        foreach (array_keys($created) as $roleValue) {
            try {
                if ($roleValue === SignatureRoleEnum::ENGINEER->value) {
                    // Notify customer that engineer has signed.
                    $ticket?->customer?->notify(new TicketEventNotification($ticket, 'engineer_signed'));
                } elseif ($roleValue === SignatureRoleEnum::CUSTOMER->value) {
                    // Notify assigned engineer that customer has signed.
                    $ticket?->assignedEngineer?->notify(new TicketEventNotification($ticket, 'customer_signed'));
                }
            } catch (\Throwable $e) {
                report($e);
            }
        }

        // 3. WhatsApp for engineer-app signatures, isolated the same way.
        if ($source === 'engineer_app' && $visit->engineer && $visit->engineer->whatsapp_notifications) {
            try {
                SendWhatsAppOnEngineerSignatureJob::dispatchSync($ticket ?? $visit->ticket);
            } catch (\Throwable $e) {
                report($e);
            }
        }
    }

    /**
     * Regenerate the stored PDF after the database work has committed, recording
     * a non-fatal warning instead of throwing. The signature is already durably
     * saved, so a stale PDF must never surface as a hard error that tempts the
     * client to resubmit (and hit a duplicate-signature conflict).
     *
     * If this fails, the report is left stale but recoverable: the download
     * endpoints and the reports:regenerate-stale command both call
     * ensureReportPdfCurrent(), and reportPdfIsStale() reports the outstanding
     * work — no queue worker required.
     */
    private function regenerateReportPdfAfterCommit(TicketVisit $visit): void
    {
        try {
            $this->regeneratePdfReport($visit);
        } catch (\Throwable $e) {
            report($e);
            $this->pdfRegenerationWarning = __('tickets.report.pdf_regeneration_failed');
        }
    }

    /**
     * Idempotently regenerate the stored report PDF from the current committed
     * data. Safe to call any number of times and without resubmitting
     * signatures: it always ends with exactly one current PDF, serialised by the
     * per-visit advisory lock. Returns true on success, false on failure (the
     * previous PDF is left intact). Never throws.
     *
     * This is the durable retry path for a post-commit regeneration that failed.
     */
    public function regenerateReportPdf(TicketVisit $visit): bool
    {
        try {
            $this->regeneratePdfReport($visit->fresh());

            return true;
        } catch (\Throwable $e) {
            report($e);

            return false;
        }
    }

    /**
     * Regenerate the report PDF only when it is stale (missing, or older than
     * the latest signature). Idempotent: a no-op when the stored PDF is already
     * current, so repeated calls never produce duplicate PDFs. Returns true when
     * the stored PDF is current afterwards.
     */
    public function ensureReportPdfCurrent(TicketVisit $visit): bool
    {
        if (! $visit->reportPdfIsStale()) {
            return true;
        }

        return $this->regenerateReportPdf($visit);
    }

    /**
     * Whether a query exception is a unique-constraint violation (MySQL 1062 /
     * SQLSTATE 23000).
     */
    private function isUniqueViolation(QueryException $e): bool
    {
        return $e->getCode() === '23000'
            || (int) ($e->errorInfo[1] ?? 0) === 1062;
    }

    /**
     * Regenerate the stored PDF report for a visit, failure-safely.
     *
     * The previously stored PDF is only removed once a freshly rendered,
     * validated replacement has been attached, so a failed render or a failed
     * media attachment always leaves the existing report downloadable. The
     * `report_pdf` collection is not a singleFile() collection, so the old and
     * new media briefly coexist rather than the old one being auto-purged.
     *
     * Regeneration for a given visit is serialised by a MySQL advisory lock
     * (GET_LOCK) so two concurrent requests cannot interleave their
     * replacements. The lock is per-visit, so different visits regenerate
     * concurrently, and it is released in a finally block on the same
     * connection that acquired it.
     */
    private function regeneratePdfReport(TicketVisit $visit): void
    {
        $this->withVisitPdfLock($visit->id, fn () => $this->replaceStoredPdf($visit));
    }

    /**
     * Run $callback while holding a per-visit MySQL advisory lock.
     *
     * GET_LOCK is session (connection) scoped: it is acquired and released on
     * the same connection, works across PHP workers and app servers, and leaves
     * no rows to clean up. A timeout or error acquiring the lock raises a
     * controlled RuntimeException rather than a raw SQL error; callers treat
     * that as a (non-fatal) PDF-regeneration failure.
     */
    private function withVisitPdfLock(int $visitId, callable $callback): void
    {
        $connection = DB::connection();
        $lockName = $this->visitPdfLockName($visitId, $connection->getDatabaseName());
        $acquireTimeoutSeconds = 10;

        $result = $connection->selectOne(
            'SELECT GET_LOCK(?, ?) AS acquired',
            [$lockName, $acquireTimeoutSeconds]
        );

        // GET_LOCK returns 1 (acquired), 0 (timed out) or NULL (error).
        if (! $result || (int) $result->acquired !== 1) {
            throw new \RuntimeException("Could not acquire report PDF lock for visit {$visitId}");
        }

        try {
            $callback();
        } finally {
            // Release on the SAME connection so the session-scoped lock is freed.
            $connection->select('SELECT RELEASE_LOCK(?)', [$lockName]);
        }
    }

    /**
     * Deterministic, per-visit advisory-lock name. Scoped by database so the
     * testing database never contends with production, and truncated to the
     * 64-character MySQL lock-name limit.
     */
    private function visitPdfLockName(int $visitId, string $database): string
    {
        return substr("report_pdf:{$database}:{$visitId}", 0, 64);
    }

    /**
     * Replace the stored report PDF. MUST run while the per-visit advisory lock
     * is held (it is only ever invoked through withVisitPdfLock()).
     *
     * Because the lock is held for the whole method, no other request can add or
     * remove this visit's report_pdf media concurrently, so the snapshot taken
     * here — AFTER the lock — is request-specific: any report_pdf media that
     * appears during the attach was created by this attempt alone.
     */
    private function replaceStoredPdf(TicketVisit $visit): void
    {
        $ticket = $visit->ticket;

        // Snapshot AFTER the lock. Refresh every relation the report is built
        // from so the fingerprint and the render read one and the same committed
        // snapshot — no concurrent write can change it while the lock is held.
        $visit->unsetRelation('media');
        $visit->unsetRelation('reportForm');
        $visit->unsetRelation('signatures');
        $visit->load('reportForm', 'signatures');

        // Fingerprint of exactly the data this render will use, computed before
        // rendering from the same freshly-loaded snapshot.
        $fingerprint = $visit->reportFingerprint();

        $previousMedia = $visit->getMedia(ReportPdfNaming::COLLECTION)->all();

        // Ids present immediately before the attach. Anything not in this set
        // afterwards was created by THIS attempt (guaranteed by the lock).
        $idsBeforeAttach = array_map(fn ($media) => $media->id, $previousMedia);

        // Version selection happens HERE — after the lock, from this request's
        // own snapshot — so two regenerations of the same visit can never pick
        // the same version, and the replacement is written to a file name the
        // outgoing media has never occupied.
        $version = ReportPdfNaming::nextVersion($visit, $previousMedia);
        $fileName = ReportPdfNaming::fileNameFor($visit, $version);

        $pdfPath = null;
        $newMedia = null;

        try {
            // 1. Render and validate the replacement before touching anything.
            $pdfPath = $this->pdfService->generateTicketReport($ticket, $visit);
            PdfReportService::assertValidPdf($pdfPath);

            // 2. Attach the new PDF under its versioned file name, capturing the
            //    exact Media created by this request. The fingerprint of the
            //    rendered snapshot is stored alongside the version so staleness
            //    is decided by content, not timestamps, and the file name is
            //    always derivable from the stored version. preservingOriginal()
            //    keeps the temp file ours to delete in the finally block.
            $newMedia = $visit->addMedia($pdfPath)
                ->preservingOriginal()
                ->withCustomProperties(ReportPdfNaming::customProperties($fingerprint, $version))
                ->usingName(ReportPdfNaming::mediaNameFor($visit))
                ->usingFileName($fileName)
                ->toMediaCollection(ReportPdfNaming::COLLECTION);

            // 3. Prove the replacement is actually there and readable BEFORE
            //    anything is retired: row committed, file present on the disk,
            //    non-empty, and still a real PDF. A throw here is caught below
            //    and rolls back only this attempt, leaving the previous report
            //    downloadable.
            $this->assertStoredPdfIsIntact($newMedia);

            // 4. Only now retire the PDFs captured in this request's snapshot.
            //    Media created by a previous successful request are exactly the
            //    ones we replace here, deliberately and while holding the lock.
            //    Their file names differ from the replacement's, so Spatie's
            //    basename-matching file remover cannot reach the new file.
            $this->retirePreviousMedia($previousMedia, $newMedia);
        } catch (\Throwable $e) {
            // Delete ONLY the media this attempt created, never a pre-existing
            // PDF. On a clean throw $newMedia is null; toMediaCollection() may
            // still have persisted a row before the file write failed, so
            // resolve this attempt's media by id difference against the
            // pre-attach set (request-specific because the lock excludes other
            // writers).
            $this->deleteMediaCreatedByThisAttempt($visit, $newMedia, $idsBeforeAttach);

            throw $e;
        } finally {
            if ($pdfPath !== null && file_exists($pdfPath)) {
                @unlink($pdfPath);
            }
        }

        $visit->unsetRelation('media');
    }

    /**
     * Guard that a freshly attached report media is genuinely usable: the row
     * is committed, and the physical file exists, is non-empty and is still a
     * PDF.
     *
     * Read through the media's own disk rather than an absolute path so this
     * holds for any filesystem driver, and check the file that is actually
     * stored rather than the temp file that was rendered — the whole class of
     * bug this guards against is a stored row whose file is not there.
     */
    private function assertStoredPdfIsIntact(Media $media): void
    {
        if (! $media->exists || ! $media->newQuery()->whereKey($media->getKey())->exists()) {
            throw new \RuntimeException('Stored report PDF media row was not persisted');
        }

        $disk = Storage::disk($media->disk);
        $path = $media->getPathRelativeToRoot();

        if (! $disk->exists($path)) {
            throw new \RuntimeException("Stored report PDF is missing at {$path}");
        }

        if ((int) $disk->size($path) === 0) {
            throw new \RuntimeException("Stored report PDF is empty at {$path}");
        }

        $stream = $disk->readStream($path);

        if ($stream === false || $stream === null) {
            throw new \RuntimeException("Stored report PDF is not readable at {$path}");
        }

        $header = fread($stream, 5);
        fclose($stream);

        if ($header !== '%PDF-') {
            throw new \RuntimeException("Stored report PDF is not a valid PDF at {$path}");
        }
    }

    /**
     * Retire the previous report media once the replacement is proven good, so
     * exactly one report PDF — and one physical file — remains per visit. The
     * version suffix exists for collision safety, not to keep history.
     *
     * Nothing in here may throw: the caller's catch block rolls back the media
     * this attempt created, and by this point that media is the visit's only
     * valid report. A previous file that survives deletion is reported and left
     * alone rather than escalated into losing the working report.
     *
     * @param  array<int, Media>  $previousMedia
     */
    private function retirePreviousMedia(array $previousMedia, Media $newMedia): void
    {
        $newPath = $newMedia->getPathRelativeToRoot();

        foreach ($previousMedia as $old) {
            // Belt and braces against the original defect: every report shares
            // one flat directory, and Spatie removes files from it by basename,
            // so deleting a media that resolves to the replacement's own path
            // would delete the replacement. Versioned names make this
            // unreachable; if it ever happens, keep the file and say so.
            if ($old->getPathRelativeToRoot() === $newPath) {
                report(new \RuntimeException(
                    "Refused to retire report media {$old->getKey()}: it resolves to the replacement's path {$newPath}"
                ));

                continue;
            }

            try {
                $old->delete();

                if (Storage::disk($old->disk)->exists($old->getPathRelativeToRoot())) {
                    report(new \RuntimeException(
                        "Retired report media {$old->getKey()} but its file remains at {$old->getPathRelativeToRoot()}"
                    ));
                }
            } catch (\Throwable $e) {
                report($e);
            }
        }
    }

    /**
     * Remove only the report_pdf media created by the current regeneration
     * attempt, leaving every pre-existing PDF untouched.
     *
     * @param  array<int, int>  $idsBeforeAttach
     */
    private function deleteMediaCreatedByThisAttempt(TicketVisit $visit, ?Media $newMedia, array $idsBeforeAttach): void
    {
        $visit->unsetRelation('media');

        foreach ($visit->getMedia('report_pdf') as $media) {
            $createdByThisAttempt = ($newMedia !== null && $media->id === $newMedia->id)
                || ! in_array($media->id, $idsBeforeAttach, true);

            if ($createdByThisAttempt) {
                try {
                    $media->delete();
                } catch (\Throwable) {
                    // Nothing further we can do; the original PDF is intact.
                }
            }
        }
    }

    public function finishVisit(TicketVisit $visit): Ticket
    {
        $this->pdfRegenerationWarning = null;

        $ticket = DB::transaction(function () use ($visit) {
            // Validate that report form is complete
            if (! $visit->reportForm || ! $visit->reportForm->isComplete()) {
                throw new \InvalidArgumentException('Report form must be complete before finishing visit');
            }

            // Note: Signatures are not required to finish visit anymore
            // PDF will be regenerated when signatures are added later

            $report = $visit->reportForm;
            $ticket = $visit->ticket;

            // Update visit - mark as final if job is completed and no revisit needed
            $isFinal = $report->job_completed && ! $report->revisit_required && ! $report->awaiting_spares;

            $visit->update([
                'ended_at' => now(),
                'is_final' => $isFinal,
            ]);

            // Use TicketStateService to compute and transition to next status.
            // No PDF work inside the transaction.
            $actor = Auth::user();
            $actor = $actor instanceof \App\Models\User ? $actor : null;
            $ticket = $this->stateService->onFinishVisit($ticket, $visit, $report, $actor);

            // Update equipment history cache
            $this->updateEquipmentHistory($ticket);

            return $ticket->fresh();
        });

        // Post-commit: refresh the PDF (non-fatal) and fire completion event.
        $this->regenerateReportPdfAfterCommit($visit->fresh());

        if ($ticket->status === TicketStatusEnum::COMPLETE) {
            event(new TicketCompleted($ticket, $visit));
        }

        return $ticket->fresh();
    }

    public function rejectTicket(Ticket $ticket, int $engineerId, string $reason): Ticket
    {
        return DB::transaction(function () use ($ticket, $engineerId, $reason) {
            // Capture old status for notification
            $oldStatus = $ticket->status?->value ?? null;

            // Validate engineer assignment
            if ($ticket->assigned_engineer_id !== $engineerId) {
                throw new \InvalidArgumentException('Engineer is not assigned to this ticket');
            }

            if (! $ticket->canBeRejected()) {
                throw new \InvalidArgumentException('Ticket cannot be rejected in current status');
            }

            // Update ticket - requeue and clear engineer for immediate reassignment
            $ticket->update([
                'status' => TicketStatusEnum::REJECT,
                'rejected_at' => now(),
                'reject_reason' => $reason,
                'assigned_engineer_id' => null,
            ]);

            $ticket->refresh();

            // Fire status changed event for dashboard notifications (if we had a previous status)
            if ($oldStatus !== null) {
                event(new TicketStatusChanged($ticket, $oldStatus, TicketStatusEnum::REJECT->value));
            }

            return $ticket;
        });
    }

    public function acceptTicket(Ticket $ticket, int $engineerId): Ticket
    {
        return DB::transaction(function () use ($ticket, $engineerId) {
            $engineer = \App\Models\Engineer::findOrFail($engineerId);

            // Use TicketStateService for state transition
            $actor = Auth::user();
            $actor = $actor instanceof \App\Models\User ? $actor : null;
            $ticket = $this->stateService->onAccept($ticket, $engineerId, $actor);

            // Create TicketVisit for client_request tickets only
            if ($ticket->isClientRequest()) {
                $source = VisitSourceEnum::CLIENT_REQUEST;
                $this->visitService->createFirstVisit($ticket, $engineer, $source);
            }

            return $ticket->fresh();
        });
    }

    protected function updateEquipmentHistory(Ticket $ticket): void
    {
        if (! $ticket->product_serial_id) {
            return;
        }

        $history = \App\Models\EquipmentHistoryCache::firstOrCreate([
            'product_serial_id' => $ticket->product_serial_id,
        ]);

        $history->updateMetrics();
    }

    public function getReportFormData(TicketVisit $visit): array
    {
        $reportForm = $visit->reportForm;

        if (! $reportForm) {
            return [];
        }

        return [
            'step1' => [
                'received_by' => $reportForm->getReceivedByOptions(),
            ],
            'step2' => [
                'job_completed' => $reportForm->job_completed,
                'instrument_working' => $reportForm->instrument_working,
                'materials' => $reportForm->getMaterialsSummary(),
            ],
            'step3' => [
                'alarm_code' => $reportForm->alarm_code,
                'alarm_description' => $reportForm->alarm_description,
                'action' => $reportForm->action,
                'note' => $reportForm->note,
            ],
            'signatures' => [
                'engineer' => $visit->getEngineerSignature()?->getSignatureUrl(),
                'customer' => $visit->getInstrumentUserSignature()?->getSignatureUrl(),
            ],
        ];
    }
}
