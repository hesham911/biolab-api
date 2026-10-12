<?php

namespace App\Console\Commands;

use App\Models\SalesOrder;
use App\Models\Ticket;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Throwable;

/**
 * Wipes the Tickets and Sales Orders modules so the database can be handed
 * over for real production use, while leaving every master record in place.
 *
 * Two properties of this schema dictate the ordering and are the reason this
 * cannot be a set of raw DELETE statements:
 *
 * 1. `tickets` and `sales_orders` use SoftDeletes, so `delete()` neither fires
 *    Spatie's media cleanup nor triggers the database cascade. Only
 *    `forceDelete()` removes the row and lets the foreign keys cascade.
 * 2. The media-bearing children (TicketVisit, TicketReportSignature,
 *    TicketMessage) are removed by that cascade, so their model events never
 *    fire. Their media therefore has to be purged through Eloquent *before*
 *    the parent is force-deleted, otherwise the media rows and the physical
 *    files are both left behind as orphans.
 */
class CleanupOperationalDataCommand extends Command
{
    protected $signature = 'cleanup:operational-data
        {--module=all : Which module to wipe: tickets, sales, or all}
        {--dry-run : Report what would be removed without deleting anything}
        {--chunk=200 : Parent records to force-delete per batch}
        {--force : Skip the interactive confirmation (non-interactive runs)}';

    protected $description = 'Wipe all Tickets and Sales Orders operational data, including their media rows and physical files, preserving all master data';

    /**
     * Media owners whose files must be purged before the cascade removes them.
     *
     * @var list<class-string>
     */
    private const TICKET_MEDIA_MODELS = [
        \App\Models\Ticket::class,
        \App\Models\TicketVisit::class,
        \App\Models\TicketReportSignature::class,
        \App\Models\TicketMessage::class,
    ];

    /**
     * Sales models carry no media collections today. They are listed so an
     * attachment added later is purged automatically instead of silently
     * becoming an orphan.
     *
     * @var list<class-string>
     */
    private const SALES_MEDIA_MODELS = [
        \App\Models\SalesOrder::class,
        \App\Models\SalesOrderItem::class,
        \App\Models\SalesOrderEvent::class,
    ];

    /**
     * Child tables emptied by the foreign-key cascade, reported for confidence.
     *
     * @var array<string, list<string>>
     */
    private const CASCADED_TABLES = [
        'tickets' => [
            'ticket_visits',
            'ticket_report_forms',
            'ticket_report_signatures',
            'ticket_timeline',
            'ticket_client_request_details',
            'ticket_actions',
            'ticket_messages',
            'ticket_conversations',
            'ticket_transfers',
        ],
        'sales' => [
            'sales_order_items',
            'sales_order_events',
        ],
    ];

    private const TICKET_NOTIFICATION = \App\Notifications\V1\Tickets\TicketEventNotification::class;

    private const SALES_NOTIFICATION = \App\Notifications\V1\Sales\SalesOrderEventNotification::class;

    /** @var array<string, int> */
    private array $deleted = [];

    private int $filesRemoved = 0;

    private int $filesAlreadyMissing = 0;

    /** @var list<string> */
    private array $fileFailures = [];

    /** Master-data media count taken before deletion, re-checked afterwards. */
    private ?int $masterMediaBefore = null;

    public function handle(): int
    {
        $module = (string) $this->option('module');

        if (! in_array($module, ['all', 'tickets', 'sales'], true)) {
            $this->error('The --module option must be one of: all, tickets, sales.');

            return self::FAILURE;
        }

        $dryRun = (bool) $this->option('dry-run');
        $chunk = max(1, (int) $this->option('chunk'));

        $this->reportInventory($module);

        if ($dryRun) {
            $this->newLine();
            $this->info('Dry run complete. Nothing was deleted and no files were touched.');

            return self::SUCCESS;
        }

        if (! $this->confirmDestruction()) {
            $this->warn('Aborted. Nothing was deleted.');

            return self::FAILURE;
        }

        $this->newLine();

        if ($module === 'all' || $module === 'tickets') {
            $this->purgeTickets($chunk);
        }

        if ($module === 'all' || $module === 'sales') {
            $this->purgeSalesOrders($chunk);
        }

        $this->reportResults();

        return $this->verify($module);
    }

    /**
     * Pre-flight counts. Child tables are counted whole because both modules
     * are being emptied completely and every child FK is NOT NULL.
     */
    private function reportInventory(string $module): void
    {
        $this->info('Records that will be removed');
        $rows = [];

        if ($module === 'all' || $module === 'tickets') {
            $rows[] = ['tickets (incl. soft-deleted)', Ticket::withTrashed()->count()];

            foreach (self::CASCADED_TABLES['tickets'] as $table) {
                $rows[] = ["  {$table} (cascade)", DB::table($table)->count()];
            }

            $rows[] = ['  equipment_history_cache (ticket-derived)', DB::table('equipment_history_cache')->count()];
            $rows[] = ['  notifications (ticket)', $this->notificationQuery(self::TICKET_NOTIFICATION)->count()];

            foreach (self::TICKET_MEDIA_MODELS as $model) {
                $rows[] = ['  media: '.class_basename($model), $this->mediaQuery([$model])->count()];
            }
        }

        if ($module === 'all' || $module === 'sales') {
            $rows[] = ['sales_orders (incl. soft-deleted)', SalesOrder::withTrashed()->count()];

            foreach (self::CASCADED_TABLES['sales'] as $table) {
                $rows[] = ["  {$table} (cascade)", DB::table($table)->count()];
            }

            $rows[] = ['  notifications (sales)', $this->notificationQuery(self::SALES_NOTIFICATION)->count()];
            $rows[] = ['  media: sales models', $this->mediaQuery(self::SALES_MEDIA_MODELS)->count()];
        }

        $this->table(['Target', 'Rows'], $rows);

        $this->masterMediaBefore = $this->masterMediaQuery()->count();

        $this->newLine();
        $this->info('Master data that will NOT be touched');
        $this->table(['Table', 'Rows'], [
            ['products', DB::table('products')->count()],
            ['product_serials (equipment)', DB::table('product_serials')->count()],
            ['organizations', DB::table('organizations')->count()],
            ['branches', DB::table('branches')->count()],
            ['customers', DB::table('customers')->count()],
            ['users', DB::table('users')->count()],
            ['engineers', DB::table('engineers')->count()],
            ['roles / permissions', DB::table('roles')->count() + DB::table('permissions')->count()],
            ['media: master data (Product/Manufacturer/User)', $this->masterMediaQuery()->count()],
        ]);
    }

    private function confirmDestruction(): bool
    {
        if ($this->option('force')) {
            return true;
        }

        $database = (string) DB::connection()->getDatabaseName();

        $this->newLine();
        $this->warn('This permanently deletes the rows above and their physical files. It cannot be undone.');

        return $this->confirm("Proceed with wiping these modules from the \"{$database}\" database?", false)
            && $this->ask('Type the database name to confirm') === $database;
    }

    private function purgeTickets(int $chunk): void
    {
        $this->purgeMedia(self::TICKET_MEDIA_MODELS, 'tickets');

        $this->forceDeleteParents(
            fn () => Ticket::withTrashed()->orderBy('id')->limit($chunk)->pluck('id')->all(),
            fn (array $ids) => Ticket::withTrashed()->whereIn('id', $ids)->forceDelete(),
            'tickets'
        );

        $this->deleteRows('equipment_history_cache', fn () => DB::table('equipment_history_cache')->delete());
        $this->deleteRows('notifications (ticket)', fn () => $this->notificationQuery(self::TICKET_NOTIFICATION)->delete());
    }

    private function purgeSalesOrders(int $chunk): void
    {
        $this->purgeMedia(self::SALES_MEDIA_MODELS, 'sales');

        $this->forceDeleteParents(
            fn () => SalesOrder::withTrashed()->orderBy('id')->limit($chunk)->pluck('id')->all(),
            fn (array $ids) => SalesOrder::withTrashed()->whereIn('id', $ids)->forceDelete(),
            'sales_orders'
        );

        $this->deleteRows('notifications (sales)', fn () => $this->notificationQuery(self::SALES_NOTIFICATION)->delete());
    }

    /**
     * Deletes media one model at a time so Spatie removes the row and the
     * directory together. Deliberately outside any transaction: file removal
     * is not transactional, so wrapping it would risk committing a rollback
     * that has already destroyed the files on disk.
     *
     * @param  list<class-string>  $models
     */
    private function purgeMedia(array $models, string $label): void
    {
        $query = $this->mediaQuery($models);

        if ($query->clone()->doesntExist()) {
            return;
        }

        $total = $query->clone()->count();
        $bar = $this->output->createProgressBar($total);
        $bar->setFormat(" purging {$label} media  %current%/%max% [%bar%]");

        $removed = 0;

        foreach ($query->clone()->cursor() as $media) {
            $existedBefore = $this->mediaFileExists($media);

            try {
                $media->delete();
                $removed++;

                if (! $existedBefore) {
                    $this->filesAlreadyMissing++;
                } elseif ($this->mediaFileExists($media)) {
                    $this->fileFailures[] = "media #{$media->id} row deleted but file remains on disk";
                } else {
                    $this->filesRemoved++;
                }
            } catch (Throwable $e) {
                $this->fileFailures[] = "media #{$media->id}: {$e->getMessage()}";
            }

            $bar->advance();
        }

        $bar->finish();
        $this->newLine();

        $this->deleted["media ({$label})"] = $removed;
    }

    /**
     * Force-deletes parents in batches. Each batch is its own transaction so a
     * failure part-way leaves a consistent database, and re-running the
     * command resumes from where it stopped.
     *
     * @param  callable(): list<int>  $nextIds
     * @param  callable(list<int>): mixed  $delete
     */
    private function forceDeleteParents(callable $nextIds, callable $delete, string $label): void
    {
        $total = 0;

        while (true) {
            $ids = $nextIds();

            if ($ids === []) {
                break;
            }

            DB::transaction(static fn () => $delete($ids));

            $total += count($ids);
            $this->line(" {$label}: {$total} removed");
        }

        $this->deleted[$label] = $total;
    }

    /**
     * @param  callable(): int  $delete
     */
    private function deleteRows(string $label, callable $delete): void
    {
        $this->deleted[$label] = (int) DB::transaction(static fn () => $delete());
    }

    private function reportResults(): void
    {
        $this->newLine();
        $this->info('Deleted');

        $rows = [];

        foreach ($this->deleted as $label => $count) {
            $rows[] = [$label, $count];
        }

        $this->table(['Target', 'Rows deleted'], $rows);

        $this->table(['Physical files', 'Count'], [
            ['removed from disk', $this->filesRemoved],
            ['already absent (row only)', $this->filesAlreadyMissing],
            ['failed', count($this->fileFailures)],
        ]);

        foreach ($this->fileFailures as $failure) {
            $this->warn("  {$failure}");
        }

        Log::info('cleanup:operational-data completed', [
            'deleted' => $this->deleted,
            'files_removed' => $this->filesRemoved,
            'files_already_missing' => $this->filesAlreadyMissing,
            'file_failures' => $this->fileFailures,
        ]);
    }

    /**
     * Confirms the modules are empty and that no media row for them survived.
     */
    private function verify(string $module): int
    {
        $this->newLine();
        $problems = [];

        if ($module === 'all' || $module === 'tickets') {
            $problems = array_merge($problems, $this->verifyGroup(
                ['tickets' => Ticket::withTrashed()->count()] + $this->tableCounts(self::CASCADED_TABLES['tickets']),
                self::TICKET_MEDIA_MODELS
            ));
        }

        if ($module === 'all' || $module === 'sales') {
            $problems = array_merge($problems, $this->verifyGroup(
                ['sales_orders' => SalesOrder::withTrashed()->count()] + $this->tableCounts(self::CASCADED_TABLES['sales']),
                self::SALES_MEDIA_MODELS
            ));
        }

        $masterMediaNow = $this->masterMediaQuery()->count();

        if ($this->masterMediaBefore !== null && $masterMediaNow !== $this->masterMediaBefore) {
            $problems[] = sprintf(
                'master-data media changed from %d to %d row(s) - it should have been preserved',
                $this->masterMediaBefore,
                $masterMediaNow
            );
        }

        if ($problems !== []) {
            $this->error('Verification failed:');

            foreach ($problems as $problem) {
                $this->error("  - {$problem}");
            }

            return self::FAILURE;
        }

        $this->info('Verified: both modules are empty, no orphan media rows remain, master data intact.');

        return self::SUCCESS;
    }

    /**
     * @param  array<string, int>  $counts
     * @param  list<class-string>  $mediaModels
     * @return list<string>
     */
    private function verifyGroup(array $counts, array $mediaModels): array
    {
        $problems = [];

        foreach ($counts as $table => $count) {
            if ($count > 0) {
                $problems[] = "{$table} still holds {$count} row(s)";
            }
        }

        $orphans = $this->mediaQuery($mediaModels)->count();

        if ($orphans > 0) {
            $problems[] = "{$orphans} media row(s) still reference deleted records";
        }

        return $problems;
    }

    /**
     * @param  list<string>  $tables
     * @return array<string, int>
     */
    private function tableCounts(array $tables): array
    {
        $counts = [];

        foreach ($tables as $table) {
            $counts[$table] = DB::table($table)->count();
        }

        return $counts;
    }

    /**
     * @param  list<class-string>  $models
     * @return \Illuminate\Database\Eloquent\Builder<Media>
     */
    private function mediaQuery(array $models)
    {
        return Media::query()->whereIn('model_type', $models);
    }

    /**
     * Master-data media lives on the separate `media` disk and must survive.
     *
     * @return \Illuminate\Database\Eloquent\Builder<Media>
     */
    private function masterMediaQuery()
    {
        return Media::query()->whereNotIn(
            'model_type',
            array_merge(self::TICKET_MEDIA_MODELS, self::SALES_MEDIA_MODELS)
        );
    }

    /**
     * @return \Illuminate\Database\Query\Builder
     */
    private function notificationQuery(string $type)
    {
        return DB::table('notifications')->where('type', $type);
    }

    private function mediaFileExists(Media $media): bool
    {
        try {
            return file_exists($media->getPath());
        } catch (Throwable) {
            return false;
        }
    }
}
