<?php

namespace App\Console\Commands;

use App\Services\LegacyImport\Readers\UsersReader;
use App\Services\LegacyImport\Writers\UserWriter;
use App\Services\LegacyImport\Transformers\ManagementUserTransformer;
use App\Services\LegacyImport\Transformers\EngineerTransformer;
use App\Services\LegacyImport\Transformers\SellerTransformer;
use App\Services\LegacyImport\Transformers\ExhibitionStaffTransformer;
use App\Services\LegacyImport\Transformers\DeliveryStaffTransformer;
use App\Services\LegacyImport\Transformers\StockKeeperTransformer;
use Illuminate\Console\Command;

class LegacyMigrateUsers extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'legacy:migrate:users
                {--dry : Dry-run (لا يكتب في قاعدة البيانات الجديدة)}
                {--resume : استئناف من آخر نقطة}
                {--limit= : حد أقصى لكل قسم}
            ';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'نقل المستخدمين من النظام القديم إلى النظام الجديد';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $dry = $this->option('dry');
        $resume = $this->option('resume');
        $limit = $this->option('limit') ? (int)$this->option('limit') : null;

        if ($dry) {
            $this->info('🔍 Running in DRY-RUN mode. No data will be written.');
        } else {
            $this->warn('⚠️  Running in WRITE mode. Data will be inserted into the database.');
        }

        $this->newLine();

        // Phase 1: Management Users
        $this->info('=== Phase 1: Management Users ===');
        $managementStats = $this->importManagementUsers($dry, $limit);
        $this->info("  ✓ Imported management users: {$managementStats['imported']}");

        $this->newLine();

        // Phase 2: Engineers (Technical Support)
        $this->info('=== Phase 2: Engineers ===');
        $engineerStats = $this->importEngineers($dry, $limit);
        $this->info("  ✓ Imported engineers: {$engineerStats['imported']}");

        $this->newLine();

        // Phase 3: Sellers
        $this->info('=== Phase 3: Sellers ===');
        $sellerStats = $this->importSellers($dry, $limit);
        $this->info("  ✓ Imported sellers: {$sellerStats['imported']}");

        $this->newLine();

        // Phase 4: Exhibition Staff
        $this->info('=== Phase 4: Exhibition Staff ===');
        $exhibitionStats = $this->importExhibitionStaff($dry, $limit);
        $this->info("  ✓ Imported exhibition staff: {$exhibitionStats['imported']}");

        $this->newLine();

        // Phase 5: Delivery Staff
        $this->info('=== Phase 5: Delivery Staff ===');
        $deliveryStats = $this->importDeliveryStaff($dry, $limit);
        $this->info("  ✓ Imported delivery staff: {$deliveryStats['imported']}");

        $this->newLine();

        // Phase 6: Stock Keepers
        $this->info('=== Phase 6: Stock Keepers ===');
        $stockerStats = $this->importStockKeepers($dry, $limit);
        $this->info("  ✓ Imported stock keepers: {$stockerStats['imported']}");

        $this->newLine();
        $this->info('✅ Done. Reports in storage/app/public/import-reports');
    }

    protected function importManagementUsers(bool $dry, ?int $limit): array
    {
        $reader = new UsersReader();
        $transformer = new ManagementUserTransformer();
        $writer = new UserWriter($dry);
        $imported = 0;

        $users = $reader->getByJobType('Management', $limit);
        foreach ($users as $user) {
            $payload = $transformer->fromLegacyUser($user);
            if ($writer->createManagementUser($payload, $user['usr_id'])) {
                $imported++;
            }
        }

        return ['imported' => $imported];
    }

    protected function importEngineers(bool $dry, ?int $limit): array
    {
        $reader = new UsersReader();
        $transformer = new EngineerTransformer();
        $writer = new UserWriter($dry);
        $imported = 0;

        $users = $reader->getByJobType('Technical Support', $limit);
        foreach ($users as $user) {
            $payload = $transformer->fromLegacyUser($user);
            if ($writer->createEngineer($payload, $user['usr_id'])) {
                $imported++;
            }
        }

        return ['imported' => $imported];
    }

    protected function importSellers(bool $dry, ?int $limit): array
    {
        $reader = new UsersReader();
        $transformer = new SellerTransformer();
        $writer = new UserWriter($dry);
        $imported = 0;

        $users = $reader->getByJobType('SalesPerson', $limit);
        foreach ($users as $user) {
            $payload = $transformer->fromLegacyUser($user);
            if ($writer->createSeller($payload, $user['usr_id'])) {
                $imported++;
            }
        }

        return ['imported' => $imported];
    }

    protected function importExhibitionStaff(bool $dry, ?int $limit): array
    {
        $reader = new UsersReader();
        $transformer = new ExhibitionStaffTransformer();
        $writer = new UserWriter($dry);
        $imported = 0;

        $users = $reader->getByJobType('Exhibition Person', $limit);
        foreach ($users as $user) {
            $payload = $transformer->fromLegacyUser($user);
            if ($writer->createExhibitionStaff($payload, $user['usr_id'])) {
                $imported++;
            }
        }

        return ['imported' => $imported];
    }

    protected function importDeliveryStaff(bool $dry, ?int $limit): array
    {
        $reader = new UsersReader();
        $transformer = new DeliveryStaffTransformer();
        $writer = new UserWriter($dry);
        $imported = 0;

        $users = $reader->getByJobType('Delivery', $limit);
        foreach ($users as $user) {
            $payload = $transformer->fromLegacyUser($user);
            if ($writer->createDeliveryStaff($payload, $user['usr_id'])) {
                $imported++;
            }
        }

        return ['imported' => $imported];
    }

    protected function importStockKeepers(bool $dry, ?int $limit): array
    {
        $reader = new UsersReader();
        $transformer = new StockKeeperTransformer();
        $writer = new UserWriter($dry);
        $imported = 0;

        $users = $reader->getByJobType('Stock Keeper', $limit);
        foreach ($users as $user) {
            $payload = $transformer->fromLegacyUser($user);
            if ($writer->createStockKeeper($payload, $user['usr_id'])) {
                $imported++;
            }
        }

        return ['imported' => $imported];
    }
}
