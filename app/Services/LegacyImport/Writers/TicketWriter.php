<?php

namespace App\Services\LegacyImport\Writers;

use App\Enum\SignatureRoleEnum;
use App\Models\Ticket;
use App\Models\TicketReportSignature;
use App\Models\TicketVisit;
use App\Models\TicketTimeline;
use App\Models\TicketClientRequestDetails;
use Illuminate\Support\Facades\DB;

class TicketWriter
{
    public function __construct(protected bool $isDryRun = false)
    {
    }

    public function findTicketByLegacyPostId(int $legacyPostId): ?Ticket
    {
        if ($this->isDryRun) {
            return null;
        }

        $existingMap = DB::table('import_state')
            ->where('section', 'ticket_map')
            ->value('id_map');
        
        if ($existingMap) {
            $map = json_decode($existingMap, true);
            if (isset($map[$legacyPostId])) {
                $existingTicketId = $map[$legacyPostId];
                return Ticket::find($existingTicketId);
            }
        }

        return null;
    }

    public function createTicket(array $payload, int $legacyPostId): ?Ticket
    {
        if ($this->isDryRun) {
            return null;
        }

        // Check if ticket already exists for this legacy post
        $existingTicket = $this->findTicketByLegacyPostId($legacyPostId);
        if ($existingTicket) {
            return $existingTicket;
        }

        $ticket = Ticket::create($payload);

        // Track legacy post ID
        DB::table('import_state')->updateOrInsert(
            ['section' => 'ticket_map'],
            [
                'id_map' => DB::raw("JSON_SET(COALESCE(id_map, '{}'), '$.\"{$legacyPostId}\"', {$ticket->id})"),
                'updated_at' => now(),
                'created_at' => DB::raw('COALESCE(created_at, NOW())'),
            ]
        );

        return $ticket;
    }

    public function createClientRequestDetails(int $ticketId, array $payload): void
    {
        if ($this->isDryRun) {
            return;
        }

        // Check if already exists
        $exists = DB::table('ticket_client_request_details')
            ->where('ticket_id', $ticketId)
            ->exists();

        if ($exists) {
            return;
        }

        DB::table('ticket_client_request_details')->insert(array_merge($payload, [
            'ticket_id' => $ticketId,
            'created_at' => now(),
            'updated_at' => now(),
        ]));
    }

    public function createVisit(int $ticketId, array $payload): ?TicketVisit
    {
        if ($this->isDryRun) {
            return null;
        }

        return TicketVisit::create(array_merge($payload, [
            'ticket_id' => $ticketId,
        ]));
    }

    public function createTimeline(int $ticketId, array $payload): void
    {
        if ($this->isDryRun) {
            return;
        }

        DB::table('ticket_timeline')->insert(array_merge($payload, [
            'ticket_id' => $ticketId,
        ]));
    }

    public function createReportForm(int $visitId, array $payload): void
    {
        if ($this->isDryRun) {
            return;
        }

        DB::table('ticket_report_forms')->insert(array_merge($payload, [
            'ticket_visit_id' => $visitId,
            'created_at' => now(),
            'updated_at' => now(),
        ]));
    }

    public function createSignature(int $visitId, array $payload): void
    {
        if ($this->isDryRun) {
            return;
        }

        try {
            // Convert string role to enum if needed
            $role = $payload['signed_by_role'] ?? null;
            if (is_string($role)) {
                $role = match($role) {
                    'customer' => SignatureRoleEnum::CUSTOMER,
                    'engineer' => SignatureRoleEnum::ENGINEER,
                    default => throw new \InvalidArgumentException("Invalid signed_by_role: {$role}"),
                };
            }

            // Check if signature already exists
            $existing = TicketReportSignature::where('ticket_visit_id', $visitId)
                ->where('signed_by_role', $role)
                ->exists();

            if ($existing) {
                return; // Skip if already exists
            }

            // Determine source based on role for legacy imports
            $source = $payload['source'] ?? match($role) {
                SignatureRoleEnum::CUSTOMER => 'client_app',
                SignatureRoleEnum::ENGINEER => 'engineer_app',
            };

            // Use Model to ensure proper enum casting
            TicketReportSignature::create([
                'ticket_visit_id' => $visitId,
                'signed_by_role' => $role,
                'name' => $payload['name'] ?? null,
                'signed_at' => $payload['signed_at'] ?? now(),
                'source' => $source,
                'rating' => $payload['rating'] ?? null,
                'rating_note' => $payload['rating_note'] ?? null,
            ]);
        } catch (\Exception $e) {
            // Ignore duplicate signature errors
        }
    }

    public function createTransferAction(int $ticketId, array $payload, array $engineerMap): void
    {
        if ($this->isDryRun) {
            return;
        }

        $legacyUserId = (int)($payload['created_by'] ?? 0);
        
        // Find in legacy_user_ids and check if it's a Management user
        $legacyUser = DB::table('legacy_user_ids')
            ->where('legacy_usr_id', $legacyUserId)
            ->first();
        
        $userId = null;
        if ($legacyUser) {
            if ($legacyUser->userable_type === 'App\Models\User') {
                // Management user
                $userId = $legacyUser->userable_id;
            } elseif ($legacyUser->userable_type === 'App\Models\Engineer') {
                // Engineer - get corresponding user from employees
                $employee = DB::table('employees')
                    ->where('employable_type', 'App\Models\Engineer')
                    ->where('employable_id', $legacyUser->userable_id)
                    ->first();
                
                if ($employee) {
                    // Create a user record for this employee if not exists
                    // For now, use fallback admin
                    $userId = 1;
                }
            }
        }

        // Skip if user not found - use first available user
        if (!$userId) {
            $userId = DB::table('users')->orderBy('id')->value('id');
            
            // If still no users, skip creating action
            if (!$userId) {
                return;
            }
        }

        DB::table('ticket_actions')->insert([
            'ticket_id' => $ticketId,
            'type' => 'transfer',
            'reason' => $payload['reason'] ?? 'تحويل',
            'created_by' => $userId,
            'created_at' => $payload['created_at'] ?? now(),
        ]);
    }

    public function attachDocument(Ticket $ticket, string $filePath, string $collection = 'attachments'): void
    {
        if ($this->isDryRun || !$ticket) {
            return;
        }

        // Check if file exists
        $fullPath = $this->resolveDocumentPath($filePath);
        if (!file_exists($fullPath)) {
            return;
        }

        try {
            // Check if file already attached to this ticket (by filename)
            $filename = basename($filePath);
            $existingMedia = $ticket->getMedia($collection)
                ->where('file_name', $filename)
                ->first();
            
            if ($existingMedia) {
                return; // File already attached, skip
            }

            // Attach via Media Library directly from source
            // CustomMediaPathGenerator will store PDFs in 'reports/' folder automatically
            // Use preservingOriginal() to keep the source file and let Media Library copy it
            $filename = basename($filePath);
            
            $ticket->addMedia($fullPath)
                ->usingName($filename)
                ->usingFileName($filename)
                ->preservingOriginal() // Keep original file in legacy location
                ->toMediaCollection($collection);
        } catch (\Exception $e) {
            // Log error but continue
        }
    }

    public function attachDocumentToVisit(TicketVisit $visit, string $filePath, string $collection = 'report_pdf'): void
    {
        if ($this->isDryRun || !$visit) {
            return;
        }

        // Check if file exists
        $fullPath = $this->resolveDocumentPath($filePath);
        if (!file_exists($fullPath)) {
            return;
        }

        try {
            // Check if file already attached to this visit (by filename)
            $filename = basename($filePath);
            $existingMedia = $visit->getMedia($collection)
                ->where('file_name', $filename)
                ->first();
            
            if ($existingMedia) {
                return; // File already attached, skip
            }

            // Attach via Media Library directly from source
            $visit->addMedia($fullPath)
                ->usingName($filename)
                ->usingFileName($filename)
                ->preservingOriginal()
                ->toMediaCollection($collection);
        } catch (\Exception $e) {
            // Log error but continue
        }
    }

    protected function resolveDocumentPath(string $filename): string
    {
        $legacyDocsPath = config('legacy_import.legacy_docs_path');
        $legacyImagesPath = config('legacy_import.legacy_images_path');
        
        // Try multiple possible paths (images first, then docs)
        $paths = [
            $legacyImagesPath . '/' . $filename,
            $legacyDocsPath . '/' . $filename,
            dirname($legacyDocsPath) . '/images/' . $filename,
            dirname($legacyDocsPath) . '/upload/' . $filename,
            dirname($legacyDocsPath) . '/uploads/' . $filename,
        ];

        foreach ($paths as $path) {
            if (file_exists($path)) {
                return $path;
            }
        }

        return $filename; // Return original if not found
    }

    protected function exportToReports(string $sourcePath, string $originalFilename): ?string
    {
        // This method is no longer used for Media Library files
        // Media Library handles file storage via CustomMediaPathGenerator
        // Keeping this method for backward compatibility only
        return null;
    }
}

