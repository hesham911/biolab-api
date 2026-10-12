<?php

namespace App\Console\Commands;

use App\Enum\ProductSerialsStatusEnum;
use App\Models\Product;
use App\Models\ProductSerial;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * One-time pre-production trim of the product catalogue.
 *
 * The requirement is phrased from the operator's seat: "keep only the first 15
 * equipment" means the first 15 rows of the dashboard `/products` page
 * (`GET /api/v1/dashboard/products`). Row position is therefore the selector,
 * and the only way that can be trusted is for the position to come from the
 * dashboard's own ordering rather than from a transcribed list of ids.
 *
 * {@see Product::scopeDashboardOrdered()} is that single source of truth: the
 * controller orders its index with it and this command selects with it. To
 * catch the case where the page's query changes underneath the command, the
 * generated SQL is compared against a pinned fingerprint before anything is
 * read; a mismatch aborts. That fingerprint also fails if `Product` ever gains
 * SoftDeletes, because the soft-delete scope would change the SQL and with it
 * the meaning of "row 15".
 *
 * What the database does on delete dictates the order of operations and the
 * blocking rules:
 *
 * - `product_serials.product_id`           -> products, ON DELETE NO ACTION
 * - `sales_order_items.product_id`         -> products, ON DELETE NO ACTION
 * - `tickets.product_serial_id`            -> product_serials, ON DELETE SET NULL
 * - `sales_order_items.product_serial_id`  -> product_serials, ON DELETE SET NULL
 * - `equipment_history_cache.product_serial_id` -> product_serials, ON DELETE CASCADE
 *
 * The two NO ACTION constraints mean serials must be destroyed before their
 * product, and that a product named by a sales order cannot be destroyed at
 * all. The SET NULL pair would silently detach a maintenance or sales record
 * from the unit it describes, and the CASCADE would destroy its MTTR/MTBF
 * history outright. None of that is recoverable, so any such reference is a
 * hard block: the command refuses the whole run rather than deleting around it.
 *
 * `legacy_customer_id` is deliberately not a block. It is a bare integer from
 * the legacy import with no foreign key, so losing it destroys no other row -
 * but it is real provenance, so every affected unit is counted and reported
 * before the confirmation.
 *
 * This replaces the earlier manifest-driven version of this command, which
 * implemented a different (and wrong) reading of the same requirement.
 */
class CleanupTestEquipmentCommand extends Command
{
    protected $signature = 'cleanup:test-equipment
        {--keep=15 : How many leading dashboard rows to retain}
        {--sort-by= : Dashboard sort field, when the page is not on its default}
        {--sort-direction= : Dashboard sort direction, when the page is not on its default}
        {--clear-dates : Also clear operating_date and warranty dates on retained serials}
        {--dry-run : Report the full plan without changing anything}
        {--force : Skip the interactive confirmation (non-interactive runs)}';

    protected $description = 'One-time pre-production cleanup: keep only the first N dashboard products, delete the rest, and reset the retained serials to unassigned/available';

    /**
     * The dashboard index query this command is written against. A change here
     * means row position no longer means what the report claims it does.
     */
    private const EXPECTED_SQL = 'select * from `products` order by `id` desc';

    /** @var list<Product> */
    private array $keep = [];

    /** @var list<Product> */
    private array $drop = [];

    /** @var list<array<string, mixed>> */
    private array $retainedSerials = [];

    /** @var list<array<string, mixed>> */
    private array $doomedSerials = [];

    /** @var list<string> */
    private array $blockers = [];

    public function handle(): int
    {
        /**
         * Console commands are resolved as singletons, so a second run in the
         * same process would otherwise see the first run's scope and roll back
         * on a phantom mismatch.
         */
        $this->keep = [];
        $this->drop = [];
        $this->retainedSerials = [];
        $this->doomedSerials = [];
        $this->blockers = [];

        $keepCount = (int) $this->option('keep');

        if ($keepCount < 1) {
            $this->error('--keep must be a positive integer.');

            return self::FAILURE;
        }

        if (! $this->verifyDashboardQuery()) {
            return self::FAILURE;
        }

        $this->buildScope($keepCount);

        if (count($this->keep) < $keepCount) {
            $this->error(sprintf(
                'Aborting: --keep=%d but the dashboard only has %d product(s).',
                $keepCount,
                count($this->keep)
            ));

            return self::FAILURE;
        }

        $this->collectSerials();
        $this->report($keepCount);

        if ($this->blockers !== []) {
            $this->newLine();
            $this->error('Aborting: '.count($this->blockers).' dependency blocker(s) would cause historical-data loss.');

            foreach ($this->blockers as $blocker) {
                $this->line("  {$blocker}");
            }

            $this->newLine();
            $this->line('Nothing was changed. Resolve these references before re-running.');

            return self::FAILURE;
        }

        if ($this->option('dry-run')) {
            $this->newLine();
            $this->info(sprintf(
                'Dry run complete. %d product(s) and %d serial(s) would be deleted, %d serial(s) reset. Nothing was changed.',
                count($this->drop),
                count($this->doomedSerials),
                count($this->retainedSerials)
            ));

            return self::SUCCESS;
        }

        if (! $this->confirmDestruction()) {
            $this->newLine();
            $this->warn('Aborted. Nothing was changed.');

            return self::FAILURE;
        }

        return $this->purge($keepCount);
    }

    /**
     * Refuses to run against a dashboard query it was not written for.
     */
    private function verifyDashboardQuery(): bool
    {
        $sortBy = $this->option('sort-by');
        $sortDirection = $this->option('sort-direction');

        $sql = Product::query()->dashboardOrdered($sortBy, $sortDirection)->toSql();

        if ($sortBy !== null || $sortDirection !== null) {
            $this->warn('Running against a non-default dashboard sort.');
            $this->line("  effective query: {$sql}");

            return true;
        }

        if ($sql !== self::EXPECTED_SQL) {
            $this->error('Aborting: the dashboard products query is not the one this command was written against.');
            $this->line('  expected: '.self::EXPECTED_SQL);
            $this->line("  actual:   {$sql}");
            $this->line('  Row position 1..N no longer means what this command assumes. Review the command before re-running.');

            return false;
        }

        if (Product::DASHBOARD_DEFAULT_SORT !== 'id' || Product::DASHBOARD_DEFAULT_DIRECTION !== 'desc') {
            $this->error('Aborting: the dashboard default sort changed from id/desc.');

            return false;
        }

        $this->info('Dashboard ordering verified: '.$sql);

        return true;
    }

    /**
     * Splits the catalogue exactly the way the dashboard paginates it.
     */
    private function buildScope(int $keepCount): void
    {
        $ordered = Product::query()
            ->with('manufacturer')
            ->dashboardOrdered($this->option('sort-by'), $this->option('sort-direction'))
            ->get();

        $this->keep = $ordered->take($keepCount)->values()->all();
        $this->drop = $ordered->skip($keepCount)->values()->all();
    }

    /**
     * Classifies every serial on both sides of the cut. Trashed serials are
     * included: a soft-deleted unit on a doomed product still has to be
     * force-deleted, and one on a retained product still has to be reset.
     */
    private function collectSerials(): void
    {
        $keepIds = array_map(static fn (Product $p): int => $p->id, $this->keep);
        $dropIds = array_map(static fn (Product $p): int => $p->id, $this->drop);

        $positions = [];

        foreach ($this->keep as $index => $product) {
            $positions[$product->id] = $index + 1;
        }

        foreach ($this->drop as $index => $product) {
            $positions[$product->id] = count($this->keep) + $index + 1;
        }

        foreach ($this->serialsFor($keepIds) as $serial) {
            $this->retainedSerials[] = $this->describe($serial, $positions[$serial->product_id] ?? 0);
        }

        foreach ($this->serialsFor($dropIds) as $serial) {
            $row = $this->describe($serial, $positions[$serial->product_id] ?? 0);
            $this->doomedSerials[] = $row;

            foreach ($this->historicalReferences($row) as $reference) {
                $this->blockers[] = sprintf(
                    'serial id %d (%s, product %d) %s',
                    $row['id'],
                    $row['serial'],
                    $row['product_id'],
                    $reference
                );
            }
        }

        foreach ($this->drop as $product) {
            $salesOrderItems = DB::table('sales_order_items')->where('product_id', $product->id)->count();

            if ($salesOrderItems > 0) {
                $this->blockers[] = sprintf(
                    'product id %d is named by %d sales_order_item(s) (products FK is NO ACTION - the delete would fail)',
                    $product->id,
                    $salesOrderItems
                );
            }
        }
    }

    /**
     * @param  list<int>  $productIds
     * @return \Illuminate\Database\Eloquent\Collection<int, ProductSerial>
     */
    private function serialsFor(array $productIds)
    {
        if ($productIds === []) {
            return ProductSerial::withTrashed()->whereRaw('1 = 0')->get();
        }

        return ProductSerial::withTrashed()
            ->whereIn('product_id', $productIds)
            ->orderBy('product_id')
            ->orderBy('id')
            ->get();
    }

    /**
     * @return array<string, mixed>
     */
    private function describe(ProductSerial $serial, int $dashboardPosition): array
    {
        return [
            'id' => $serial->id,
            'serial' => $serial->serial_number ?? '(null)',
            'product_id' => $serial->product_id,
            'dashboard_position' => $dashboardPosition,
            'organization_id' => $serial->organization_id,
            'branch_id' => $serial->branch_id,
            'legacy_customer_id' => $serial->legacy_customer_id,
            'status' => (string) $serial->status,
            'is_blocked' => (bool) $serial->is_blocked,
            'trashed' => $serial->trashed(),
            'tickets' => DB::table('tickets')->where('product_serial_id', $serial->id)->count(),
            'sales_order_items' => DB::table('sales_order_items')->where('product_serial_id', $serial->id)->count(),
            'equipment_history' => DB::table('equipment_history_cache')->where('product_serial_id', $serial->id)->count(),
        ];
    }

    /**
     * References that survive the serial and would be detached or destroyed.
     * `tickets` is counted straight from the table so soft-deleted tickets -
     * exactly the history that must block - are included.
     *
     * @param  array<string, mixed>  $row
     * @return list<string>
     */
    private function historicalReferences(array $row): array
    {
        $references = [];

        if ($row['tickets'] > 0) {
            $references[] = "has {$row['tickets']} ticket(s) that would be detached (SET NULL)";
        }

        if ($row['sales_order_items'] > 0) {
            $references[] = "has {$row['sales_order_items']} sales_order_item(s) that would be detached (SET NULL)";
        }

        if ($row['equipment_history'] > 0) {
            $references[] = "has {$row['equipment_history']} equipment_history_cache row(s) that would be destroyed (CASCADE)";
        }

        return $references;
    }

    private function report(int $keepCount): void
    {
        $this->newLine();
        $this->info("RETAINED - dashboard rows 1-{$keepCount}");
        $this->table(
            ['pos', 'id', 'name (en)', 'model', 'manufacturer', 'active', 'serials', 'org', 'branch', 'legacy', 'statuses'],
            array_map(function (Product $product, int $index): array {
                $serials = array_filter(
                    $this->retainedSerials,
                    static fn (array $r): bool => $r['product_id'] === $product->id
                );

                return [
                    $index + 1,
                    $product->id,
                    mb_strimwidth((string) ($product->name_en ?? $product->name_ar), 0, 28, '...'),
                    $product->model ?? '-',
                    mb_strimwidth((string) ($product->manufacturer?->name_en ?? '-'), 0, 16, '...'),
                    $product->is_active ? 'yes' : 'no',
                    count($serials),
                    count(array_filter($serials, static fn (array $r): bool => $r['organization_id'] !== null)),
                    count(array_filter($serials, static fn (array $r): bool => $r['branch_id'] !== null)),
                    count(array_filter($serials, static fn (array $r): bool => $r['legacy_customer_id'] !== null)),
                    $this->statusSummary($serials),
                ];
            }, $this->keep, array_keys($this->keep))
        );

        $this->newLine();
        $this->info('RETAINED SERIALS - kept, then reset to unassigned/available');
        $this->table(
            ['pos', 'serial id', 'serial', 'product', 'org -> null', 'branch -> null', 'legacy -> null', 'status ->', 'tickets*', 'SO items', 'history'],
            array_map(static fn (array $r): array => [
                $r['dashboard_position'],
                $r['id'],
                mb_strimwidth((string) $r['serial'], 0, 20, '...'),
                $r['product_id'],
                $r['organization_id'] ?? '-',
                $r['branch_id'] ?? '-',
                $r['legacy_customer_id'] ?? '-',
                $r['status'].' -> '.ProductSerialsStatusEnum::AVAILABLE->value,
                $r['tickets'],
                $r['sales_order_items'],
                $r['equipment_history'],
            ], $this->retainedSerials)
        );

        $this->newLine();
        $this->warn('TO DELETE - products after dashboard row '.$keepCount);
        $this->table(
            ['pos', 'id', 'name (en)', 'serials', 'tickets*', 'SO items', 'history', 'legacy links', 'media'],
            array_map(function (Product $product, int $index): array {
                $serials = array_filter(
                    $this->doomedSerials,
                    static fn (array $r): bool => $r['product_id'] === $product->id
                );

                return [
                    count($this->keep) + $index + 1,
                    $product->id,
                    mb_strimwidth((string) ($product->name_en ?? $product->name_ar), 0, 28, '...'),
                    count($serials),
                    array_sum(array_column($serials, 'tickets')),
                    array_sum(array_column($serials, 'sales_order_items')),
                    array_sum(array_column($serials, 'equipment_history')),
                    count(array_filter($serials, static fn (array $r): bool => $r['legacy_customer_id'] !== null)),
                    $product->media->count(),
                ];
            }, $this->drop, array_keys($this->drop))
        );

        $this->newLine();
        $this->line('* tickets counts soft-deleted tickets too.');
        $this->newLine();
        $this->info('TOTALS');
        $this->table(['Measure', 'Count'], [
            ['Products retained', count($this->keep)],
            ['Products deleted', count($this->drop)],
            ['ProductSerials retained (reset)', count($this->retainedSerials)],
            ['ProductSerials deleted', count($this->doomedSerials)],
            ['- of those, soft-deleted already', count(array_filter($this->doomedSerials, static fn (array $r): bool => (bool) $r['trashed']))],
            ['Retained: organization links removed', count(array_filter($this->retainedSerials, static fn (array $r): bool => $r['organization_id'] !== null))],
            ['Retained: branch links removed', count(array_filter($this->retainedSerials, static fn (array $r): bool => $r['branch_id'] !== null))],
            ['Retained: legacy_customer_id cleared', count(array_filter($this->retainedSerials, static fn (array $r): bool => $r['legacy_customer_id'] !== null))],
            ['Retained: status changed to available', count(array_filter($this->retainedSerials, static fn (array $r): bool => $r['status'] !== ProductSerialsStatusEnum::AVAILABLE->value))],
            ['Deleted: organization links lost', count(array_filter($this->doomedSerials, static fn (array $r): bool => $r['organization_id'] !== null))],
            ['Deleted: branch links lost', count(array_filter($this->doomedSerials, static fn (array $r): bool => $r['branch_id'] !== null))],
            ['Deleted: legacy_customer_id lost', count(array_filter($this->doomedSerials, static fn (array $r): bool => $r['legacy_customer_id'] !== null))],
            ['Ticket references affected', array_sum(array_column($this->doomedSerials, 'tickets'))],
            ['Sales-order-item references affected', array_sum(array_column($this->doomedSerials, 'sales_order_items'))],
            ['Equipment-history references affected', array_sum(array_column($this->doomedSerials, 'equipment_history'))],
            ['Product media rows deleted', array_sum(array_map(static fn (Product $p): int => $p->media->count(), $this->drop))],
        ]);

        if (! $this->option('clear-dates')) {
            $dated = count(array_filter(
                $this->retainedSerials,
                static fn (array $r): bool => $r['organization_id'] !== null || $r['branch_id'] !== null
            ));

            if ($dated > 0) {
                $this->newLine();
                $this->warn('operating_date and warranty dates on retained serials are left as they are.');
                $this->line('  Pass --clear-dates to null them as well.');
            }
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $serials
     */
    private function statusSummary(array $serials): string
    {
        if ($serials === []) {
            return '-';
        }

        $counts = array_count_values(array_column($serials, 'status'));
        ksort($counts);

        $parts = [];

        foreach ($counts as $status => $count) {
            $parts[] = "{$status}:{$count}";
        }

        return implode(' ', $parts);
    }

    private function confirmDestruction(): bool
    {
        if ($this->option('force')) {
            return true;
        }

        $database = (string) DB::connection()->getDatabaseName();

        $this->newLine();
        $this->warn(sprintf(
            'This permanently deletes %d product(s) and %d serial(s), and resets %d retained serial(s). It cannot be undone.',
            count($this->drop),
            count($this->doomedSerials),
            count($this->retainedSerials)
        ));

        return $this->confirm("Proceed against the \"{$database}\" database?", false)
            && $this->ask('Type the database name to confirm') === $database;
    }

    /**
     * Everything happens in one transaction, and the scope is recomputed inside
     * it under a row lock. A product created or deleted between the report and
     * the confirmation would shift every row position, so a changed scope
     * rolls the whole run back rather than deleting a set nobody reviewed.
     */
    private function purge(int $keepCount): int
    {
        $reportedKeep = array_map(static fn (Product $p): int => $p->id, $this->keep);
        $reportedDrop = array_map(static fn (Product $p): int => $p->id, $this->drop);
        $reportedDoomed = array_column($this->doomedSerials, 'id');
        $reportedRetained = array_column($this->retainedSerials, 'id');

        $summary = [];

        try {
            DB::transaction(function () use (
                $keepCount,
                $reportedKeep,
                $reportedDrop,
                $reportedDoomed,
                $reportedRetained,
                &$summary
            ): void {
                $ordered = Product::query()
                    ->dashboardOrdered($this->option('sort-by'), $this->option('sort-direction'))
                    ->lockForUpdate()
                    ->pluck('id')
                    ->all();

                $keepIds = array_slice($ordered, 0, $keepCount);
                $dropIds = array_slice($ordered, $keepCount);

                if ($keepIds !== $reportedKeep || $dropIds !== $reportedDrop) {
                    throw new \RuntimeException(
                        'the product catalogue changed since the report - row positions no longer match'
                    );
                }

                $doomedIds = ProductSerial::withTrashed()
                    ->whereIn('product_id', $dropIds)
                    ->lockForUpdate()
                    ->pluck('id')
                    ->all();

                $retainedIds = ProductSerial::withTrashed()
                    ->whereIn('product_id', $keepIds)
                    ->lockForUpdate()
                    ->pluck('id')
                    ->all();

                sort($doomedIds);
                sort($retainedIds);
                sort($reportedDoomed);
                sort($reportedRetained);

                if ($doomedIds !== $reportedDoomed || $retainedIds !== $reportedRetained) {
                    throw new \RuntimeException(
                        'the serial inventory changed since the report - re-run the dry run'
                    );
                }

                $lateBlockers = [];

                foreach (ProductSerial::withTrashed()->whereIn('id', $doomedIds)->get() as $serial) {
                    $row = $this->describe($serial, 0);
                    $references = $this->historicalReferences($row);

                    if ($references !== []) {
                        $lateBlockers[] = "serial id {$serial->id}: ".implode(' | ', $references);
                    }
                }

                foreach ($dropIds as $productId) {
                    $items = DB::table('sales_order_items')->where('product_id', $productId)->count();

                    if ($items > 0) {
                        $lateBlockers[] = "product id {$productId}: {$items} sales_order_item(s)";
                    }
                }

                if ($lateBlockers !== []) {
                    throw new \RuntimeException(
                        'dependencies appeared since the report: '.implode('; ', $lateBlockers)
                    );
                }

                $reset = [
                    'organization_id' => null,
                    'branch_id' => null,
                    'legacy_customer_id' => null,
                    'status' => ProductSerialsStatusEnum::AVAILABLE->value,
                    'is_blocked' => false,
                ];

                if ($this->option('clear-dates')) {
                    $reset['operating_date'] = null;
                    $reset['warranty_start_at'] = null;
                    $reset['warranty_end_at'] = null;
                }

                $summary['serials_reset'] = $retainedIds === []
                    ? 0
                    : ProductSerial::withTrashed()->whereIn('id', $retainedIds)->update($reset);

                /**
                 * Serials first: `product_serials.product_id` is NO ACTION, so
                 * the product delete below fails while any of them remain.
                 */
                $summary['serials_deleted'] = $doomedIds === []
                    ? 0
                    : ProductSerial::withTrashed()->whereIn('id', $doomedIds)->forceDelete();

                $summary['products_deleted'] = $dropIds === []
                    ? 0
                    : Product::query()->whereIn('id', $dropIds)->delete();

                $this->verifyFinalState($keepIds, $dropIds, $retainedIds, $doomedIds);
            });
        } catch (Throwable $e) {
            $this->newLine();
            $this->error('Rolled back: '.$e->getMessage());
            $this->line('Nothing was changed.');

            return self::FAILURE;
        }

        $this->newLine();
        $this->table(['Result', 'Count'], [
            ['Products deleted', $summary['products_deleted'] ?? 0],
            ['Serials deleted', $summary['serials_deleted'] ?? 0],
            ['Serials reset', $summary['serials_reset'] ?? 0],
            ['Products remaining', Product::query()->count()],
            ['Serials remaining', ProductSerial::withTrashed()->count()],
        ]);

        Log::info('cleanup:test-equipment completed', [
            'kept_product_ids' => $reportedKeep,
            'deleted_product_ids' => $reportedDrop,
            'deleted_serial_ids' => $reportedDoomed,
            'reset_serial_ids' => $reportedRetained,
        ]);

        $this->info('Verified: the retained products and serials are intact and unassigned.');

        return self::SUCCESS;
    }

    /**
     * Asserts the post-conditions while the transaction can still be rolled
     * back, so a partial result is never committed.
     *
     * @param  list<int>  $keepIds
     * @param  list<int>  $dropIds
     * @param  list<int>  $retainedIds
     * @param  list<int>  $doomedIds
     */
    private function verifyFinalState(array $keepIds, array $dropIds, array $retainedIds, array $doomedIds): void
    {
        $survivingProducts = Product::query()->whereIn('id', $dropIds)->count();

        if ($survivingProducts > 0) {
            throw new \RuntimeException("{$survivingProducts} product(s) that should be gone still exist");
        }

        $survivingSerials = ProductSerial::withTrashed()->whereIn('id', $doomedIds)->count();

        if ($survivingSerials > 0) {
            throw new \RuntimeException("{$survivingSerials} serial(s) that should be gone still exist");
        }

        $lostProducts = count($keepIds) - Product::query()->whereIn('id', $keepIds)->count();

        if ($lostProducts !== 0) {
            throw new \RuntimeException("{$lostProducts} retained product(s) went missing");
        }

        $lostSerials = count($retainedIds) - ProductSerial::withTrashed()->whereIn('id', $retainedIds)->count();

        if ($lostSerials !== 0) {
            throw new \RuntimeException("{$lostSerials} retained serial(s) went missing");
        }

        $stillAssigned = ProductSerial::withTrashed()
            ->whereIn('id', $retainedIds)
            ->where(function ($query): void {
                $query->whereNotNull('organization_id')
                    ->orWhereNotNull('branch_id')
                    ->orWhereNotNull('legacy_customer_id')
                    ->orWhere('status', '!=', ProductSerialsStatusEnum::AVAILABLE->value);
            })
            ->count();

        if ($stillAssigned > 0) {
            throw new \RuntimeException("{$stillAssigned} retained serial(s) are still assigned or not available");
        }
    }
}
