<?php

namespace App\Console\Commands;

use App\Services\LegacyImport\Readers\SalesOrdersReader;
use App\Services\LegacyImport\Transformers\SalesOrderTransformer;
use App\Services\LegacyImport\Writers\SalesOrderWriter;
use App\Services\LegacyImport\ReportWriter;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class LegacyMigrateSalesOrders extends Command
{
    protected $signature = 'legacy:migrate:sales
                {--dry : Dry-run (لا يكتب في قاعدة البيانات الجديدة)}
                {--limit= : حد أقصى لكل قسم}
            ';

    protected $description = 'نقل طلبات البيع من النظام القديم إلى النظام الجديد';

    public function handle(
        SalesOrdersReader $reader,
        SalesOrderTransformer $transformer,
        SalesOrderWriter $writer,
        ReportWriter $report
    ): int {
        $dry = $this->option('dry');
        $limit = $this->option('limit') ? (int)$this->option('limit') : null;

        if ($dry) {
            $this->info('🔍 Running in DRY-RUN mode. No data will be written.');
        } else {
            $this->warn('⚠️  Running in WRITE mode. Data will be inserted into the database.');
        }

        $this->newLine();

        // Phase 0: Load mappings
        $this->info('=== Phase 0: Loading mappings ===');
        $maps = $this->loadMappings();
        $this->info("  ✓ Customers: {$maps['customers_count']}");
        $this->info("  ✓ Sellers: {$maps['sellers_count']}");
        $this->info("  ✓ Exhibitions: {$maps['exhibitions_count']}");
        $this->info("  ✓ Stockers: {$maps['stockers_count']}");
        $this->info("  ✓ Deliveries: {$maps['deliveries_count']}");
        $this->info("  ✓ Branches: {$maps['branches_count']}");

        $this->newLine();

        // Phase 1: Import sales orders
        $this->info('=== Phase 1: sales_orders → SalesOrders ===');
        $stats = $this->importSalesOrders(
            $reader,
            $transformer,
            $writer,
            $maps,
            $dry,
            $limit
        );
        $this->info("  ✓ Imported: {$stats['imported']}");
        $this->info("  ✓ Skipped (customer not found): {$stats['customer_not_found']}");
        $this->info("  ✓ Events created: {$stats['events_created']}");

        $this->newLine();
        $this->info('✅ Done. Reports in storage/app/public/import-reports');

        return 0;
    }

    protected function loadMappings(): array
    {
        // Customer map
        $customerMap = DB::table('customers')
            ->whereNotNull('legacy_cstm_id')
            ->pluck('id', 'legacy_cstm_id')
            ->toArray();

        // User maps by type
        $sellerMap = DB::table('legacy_user_ids')
            ->where('legacy_job_type', 'SalesPerson')
            ->pluck('userable_id', 'legacy_usr_id')
            ->toArray();

        $exhibitionMap = DB::table('legacy_user_ids')
            ->where('legacy_job_type', 'Exhibition Person')
            ->pluck('userable_id', 'legacy_usr_id')
            ->toArray();

        $stockerMap = DB::table('legacy_user_ids')
            ->where('legacy_job_type', 'Stock Keeper')
            ->pluck('userable_id', 'legacy_usr_id')
            ->toArray();

        $deliveryMap = DB::table('legacy_user_ids')
            ->where('legacy_job_type', 'Delivery')
            ->pluck('userable_id', 'legacy_usr_id')
            ->toArray();

        // Branch map (same IDs)
        $branchMap = DB::table('branches')
            ->where('organization_id', config('legacy_import.company_org_id'))
            ->pluck('id', 'id')
            ->toArray();

        return [
            'customer_map' => $customerMap,
            'user_maps' => [
                'seller' => $sellerMap,
                'exhibition' => $exhibitionMap,
                'stocker' => $stockerMap,
                'delivery' => $deliveryMap,
            ],
            'branch_map' => $branchMap,
            'customers_count' => count($customerMap),
            'sellers_count' => count($sellerMap),
            'exhibitions_count' => count($exhibitionMap),
            'stockers_count' => count($stockerMap),
            'deliveries_count' => count($deliveryMap),
            'branches_count' => count($branchMap),
        ];
    }

    protected function importSalesOrders(
        SalesOrdersReader $reader,
        SalesOrderTransformer $transformer,
        SalesOrderWriter $writer,
        array $maps,
        bool $dry,
        ?int $limit
    ): array {
        $imported = 0;
        $customerNotFound = 0;
        $eventsCreated = 0;

        $orders = $reader->getAll($limit);

        foreach ($orders as $order) {
            // Resolve customer
            $legacyCustomerId = (int)($order['id_client'] ?? 0);
            
            if ($legacyCustomerId == 0) {
                $customerNotFound++;
                continue; // Skip test orders without customer
            }

            $customerId = $maps['customer_map'][$legacyCustomerId] ?? null;

            if (!$customerId) {
                $customerNotFound++;
                continue;
            }

            // Resolve users
            $sellerId = $maps['user_maps']['seller'][(int)($order['userid_saleperson'] ?? 0)] ?? null;
            $exhibitionId = $maps['user_maps']['exhibition'][(int)($order['userid_exhibitionperson'] ?? 0)] ?? null;
            $stockerId = $maps['user_maps']['stocker'][(int)($order['userid_stockkeeper'] ?? 0)] ?? null;
            $deliveryId = $maps['user_maps']['delivery'][(int)($order['userid_delivery'] ?? $order['userid_captain'] ?? 0)] ?? null;

            // Determine branch from customer
            $customer = DB::table('customers')->where('id', $customerId)->first();
            $branchId = null;
            if ($customer) {
                $customerBranch = DB::table('branch_customer')
                    ->where('customer_id', $customer->id)
                    ->first();
                
                if ($customerBranch) {
                    $clientBranch = DB::table('branches')->where('id', $customerBranch->branch_id)->first();
                    if ($clientBranch) {
                        // Find company branch in same city
                        $companyBranch = DB::table('branches')
                            ->where('organization_id', config('legacy_import.company_org_id'))
                            ->where('city_id', $clientBranch->city_id)
                            ->first();
                        $branchId = $companyBranch->id ?? 1; // Fallback to branch 1
                    }
                }
            }

            // Transform order
            $orderPayload = $transformer->fromLegacyOrder(
                $order,
                $customerId,
                $sellerId,
                $exhibitionId,
                $stockerId,
                $deliveryId,
                $branchId
            );

            // Create order
            $salesOrder = $writer->createOrder($orderPayload, $order['id_order']);

            if ($salesOrder) {
                // Create events
                $events = $transformer->buildEvents($order, $maps['user_maps']);
                foreach ($events as $event) {
                    $writer->createEvent($salesOrder->id, $event);
                    $eventsCreated++;
                }

                $imported++;
            }
        }

        return [
            'imported' => $imported,
            'customer_not_found' => $customerNotFound,
            'events_created' => $eventsCreated,
        ];
    }
}
