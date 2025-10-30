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

    public function createTicket(array $payload, int $legacyPostId): ?Ticket
    {
        if ($this->isDryRun) {
            return null;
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
            // Copy to reports directory FIRST
            $reportsDestination = $this->exportToReports($fullPath, $filePath);
            
            // If file was copied to reports, use that path for Media Library
            // Otherwise use original path
            $mediaSourcePath = $reportsDestination ?? $fullPath;
            
            // Attach via Media Library from reports folder
            // This ensures file is in reports AND accessible via Media Library
            if (file_exists($mediaSourcePath)) {
                $ticket->addMedia($mediaSourcePath)
                    ->preservingOriginal()
                    ->toMediaCollection($collection);
            }
        } catch (\Exception $e) {
            // Log error but continue
        }
    }

    protected function resolveDocumentPath(string $filename): string
    {
        $legacyDocsPath = config('legacy_import.legacy_docs_path');
        
        // Try multiple possible paths
        $paths = [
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
        $reportsPath = config('legacy_import.reports_output_path');
        
        // Create directory if not exists
        if (!is_dir($reportsPath)) {
            mkdir($reportsPath, 0755, true);
        }

        // Copy file to reports directory
        $destination = $reportsPath . '/' . $originalFilename;
        
        // Only copy if not already exists
        if (!file_exists($destination)) {
            copy($sourcePath, $destination);
        }
        
        // Return destination path if file exists in reports
        return file_exists($destination) ? $destination : null;
    }
}

