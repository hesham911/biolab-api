<?php

namespace App\Console\Commands;

use App\Models\Ticket;
use App\Models\TicketVisit;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

class MigrateTicketMediaToVisits extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'migrate:ticket-media-to-visits {--dry-run : Show what would be migrated without making changes}';

    /**
     * The console command description.
     *
     * @var string
     */
	protected $description = 'Migrate media files from Ticket to TicketVisit [Deprecated: Use legacy:migrate:all]';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $isDryRun = $this->option('dry-run');

        if ($isDryRun) {
            $this->info('🔍 Dry run mode - no changes will be made');
        }

        // Find all media files attached to Ticket model
        $mediaFiles = Media::where('model_type', Ticket::class)
            ->where('collection_name', 'attachments')
            ->get();

        $this->info("Found {$mediaFiles->count()} media files attached to tickets");

        $migrated = 0;
        $skipped = 0;
        $errors = 0;

        $progressBar = $this->output->createProgressBar($mediaFiles->count());
        $progressBar->start();

        foreach ($mediaFiles as $media) {
            try {
                // Get the ticket
                $ticket = Ticket::find($media->model_id);
                
                if (!$ticket) {
                    $skipped++;
                    $progressBar->advance();
                    continue;
                }

                // Find appropriate visit (last visit with report, or last visit)
                $visit = $ticket->visits()
                    ->with('reportForm')
                    ->orderBy('visit_no', 'desc')
                    ->get()
                    ->firstWhere('reportForm', '!=', null);

                if (!$visit) {
                    // If no visit with report, use last visit
                    $visit = $ticket->visits()
                        ->orderBy('visit_no', 'desc')
                        ->first();
                }

                if (!$visit) {
                    // No visits found, skip
                    $skipped++;
                    $progressBar->advance();
                    continue;
                }

                // Check if file already exists on visit (by filename)
                $existingMedia = $visit->getMedia('report_pdf')
                    ->where('file_name', $media->file_name)
                    ->first();

                if ($existingMedia) {
                    // File already exists on visit, delete from ticket
                    if (!$isDryRun) {
                        $media->delete();
                    }
                    $migrated++;
                } else {
                    // Copy file to visit
                    if (!$isDryRun) {
                        // Get file path
                        $filePath = $media->getPath();
                        
                        if (file_exists($filePath)) {
                            // Copy file to visit
                            $visit->addMedia($filePath)
                                ->usingName($media->name)
                                ->usingFileName($media->file_name)
                                ->toMediaCollection('report_pdf');

                            // Delete from ticket
                            $media->delete();
                        } else {
                            // File not found, skip
                            $skipped++;
                            $progressBar->advance();
                            continue;
                        }
                    }
                    $migrated++;
                }
            } catch (\Exception $e) {
                $errors++;
                $this->newLine();
                $this->error("Error migrating media {$media->id}: {$e->getMessage()}");
            }

            $progressBar->advance();
        }

        $progressBar->finish();
        $this->newLine(2);

        $this->info("✅ Migration completed:");
        $this->info("   • Migrated: {$migrated}");
        $this->info("   • Skipped: {$skipped}");
        $this->info("   • Errors: {$errors}");

        return 0;
    }
}
