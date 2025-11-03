<?php

namespace App\Console\Commands;

use App\Services\LegacyImport\Readers\TypeAchievementReader;
use App\Services\LegacyImport\Readers\EquipmentReader;
use App\Services\LegacyImport\Transformers\ReceivedByOptionTransformer;
use App\Services\LegacyImport\Transformers\EquipmentTransformer;
use App\Services\LegacyImport\Writers\ReceivedByOptionsWriter;
use App\Services\LegacyImport\Writers\ProductWriter;
use App\Services\LegacyImport\Writers\ProductSerialWriter;
use App\Services\LegacyImport\ReportWriter;
use App\Services\LegacyImport\StateStore;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class LegacyMigratePart2 extends Command
{
    protected $signature = 'legacy:migrate:part2
        {--dry : Dry-run (لا يكتب في قاعدة البيانات الجديدة)}
        {--limit= : حد أقصى لكل قسم}
    ';

    protected $description = 'Part 2: Migrate type_achievement → received_by_options and equipment → products/serials';

    public function handle(
        TypeAchievementReader $typeReader,
        ReceivedByOptionTransformer $receivedByTransformer,
        ReceivedByOptionsWriter $receivedByWriter,
        EquipmentReader $equipmentReader,
        EquipmentTransformer $equipmentTransformer,
        ProductWriter $productWriter,
        ProductSerialWriter $serialWriter,
        StateStore $state,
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

        // Phase A: type_achievement → received_by_options
        $this->info('=== Phase A: type_achievement → received_by_options ===');
        $receivedByStats = $this->importReceivedByOptions(
            $typeReader,
            $receivedByTransformer,
            $receivedByWriter,
            $report,
            $dry,
            $limit
        );
        $this->info("  ✓ Processed: {$receivedByStats['total']}, Created/Updated: {$receivedByStats['upserted']}");

        $this->newLine();

        // Phase B: equipment → products + product_serials (with customer linkage)
        $this->info('=== Phase B: equipment → products + product_serials ===');
        $equipmentStats = $this->importEquipmentWithCustomers(
            $equipmentReader,
            $equipmentTransformer,
            $productWriter,
            $serialWriter,
            $state,
            $report,
            $dry,
            $limit
        );
        $this->info("  ✓ Products: {$equipmentStats['products']}");
        $this->info("  ✓ Serials Created: {$equipmentStats['serials_created']}");
        $this->info("  ✓ Serials Linked to Customers: {$equipmentStats['serials_with_customer']}");
        $this->info("  ✓ Serial Conflicts: {$equipmentStats['serial_conflicts']}");

        $this->newLine();

        // Phase C: Verify phones
        $this->info('=== Phase C: Verify customer phones ===');
        $this->verifyPhones();

        $this->newLine();
        $this->info('✅ Done. Reports in storage/app/public/import-reports');

        return 0;
    }

    protected function importReceivedByOptions(
        TypeAchievementReader $reader,
        ReceivedByOptionTransformer $transformer,
        ReceivedByOptionsWriter $writer,
        ReportWriter $report,
        bool $dry,
        ?int $limit
    ): array {
        $total = 0;
        $upserted = 0;
        $rows = [];

        $reader->chunk(function ($types) use (&$total, &$upserted, &$rows, $transformer, $writer, $dry) {
            foreach ($types as $type) {
                $payload = $transformer->fromLegacyTypeAchievement($type);
                
                if (!$dry) {
                    $id = $writer->upsert($payload);
                    $upserted++;
                } else {
                    $id = null;
                }

                $rows[] = [
                    'legacy_type_id' => $type['type_id'],
                    'options_en' => $payload['options_en'],
                    'options_ar' => $payload['options_ar'],
                    'is_active' => $payload['is_active'] ? 1 : 0,
                    'sort' => $payload['sort'],
                    'new_id' => $id,
                ];

                $total++;
            }
        }, $limit);

        $report->csv('received_by_options.csv', [
            'legacy_type_id',
            'options_en',
            'options_ar',
            'is_active',
            'sort',
            'new_id',
        ], $rows);

        return ['total' => $total, 'upserted' => $upserted];
    }

    protected function importEquipmentWithCustomers(
        EquipmentReader $reader,
        EquipmentTransformer $transformer,
        ProductWriter $productWriter,
        ProductSerialWriter $serialWriter,
        StateStore $state,
        ReportWriter $report,
        bool $dry,
        ?int $limit
    ): array {
        $productsMap = []; // unique_key => product_id
        $productsCreated = 0;
        $serialsCreated = 0;
        $serialsWithCustomer = 0;
        $serialConflicts = 0;

        $productRows = [];
        $serialRows = [];
        $conflictRows = [];

        // Get organization mapping
        $organizationMap = $state->getMap('organizations');

        // Get all cstm_equipment to know which equipment belongs to which customers
        // Use eqp_id as key since eqp_serial in cstm_equipment is often empty
        $customerEquipmentMap = []; // eqp_id => [legacy_cstm_id, organization_id]
        $cstmEquipment = DB::connection('mysql_legacy')
            ->table('cstm_equipment')
            ->get(['cstm_id', 'eqp_id']);
        
        foreach ($cstmEquipment as $ce) {
            $eqpId = (int)$ce->eqp_id;
            $legacyCstmId = $ce->cstm_id;
            $orgId = $organizationMap[$legacyCstmId] ?? null;
            
            $customerEquipmentMap[$eqpId] = [
                'legacy_customer_id' => $legacyCstmId,
                'organization_id' => $orgId,
            ];
        }

        // Get all equipment with serials
        $allEquipment = $reader->getAllWithSerials();
        
        if ($limit) {
            $allEquipment = array_slice($allEquipment, 0, $limit);
        }

        foreach ($allEquipment as $row) {
            // 1. Create/get product
            $productPayload = $transformer->toProductPayload($row);
            $uniqueKey = $transformer->getProductUniqueKey($productPayload);

            if (!isset($productsMap[$uniqueKey])) {
                if (!$dry) {
                    $productId = $productWriter->upsert($productPayload);
                    $productsCreated++;
                } else {
                    $productId = null;
                }

                $productsMap[$uniqueKey] = $productId;

                $productRows[] = [
                    'legacy_eqp_id' => $row['eqp_id'],
                    'name' => $productPayload['name_en'],
                    'manufacturer' => $productPayload['manufacturer'],
                    'model' => $productPayload['model'],
                    'price' => $productPayload['price'],
                    'new_product_id' => $productId,
                ];
            } else {
                $productId = $productsMap[$uniqueKey];
            }

            // 2. Create serials with customer linkage
            $serials = $transformer->extractSerials($row);
            
            // Get customer info for this equipment (by eqp_id)
            $eqpId = (int)$row['eqp_id'];
            $customerInfo = $customerEquipmentMap[$eqpId] ?? null;
            $legacyCustomerId = $customerInfo['legacy_customer_id'] ?? null;
            $organizationId = $customerInfo['organization_id'] ?? null;
            
            // If no serials found and equipment has a customer, generate a serial
            if (empty($serials) && $legacyCustomerId) {
                // Generate serial: EQP_{eqp_id}_{customer_id} for uniqueness
                $generatedSerial = 'EQP_' . $eqpId . '_' . $legacyCustomerId;
                $serials[] = $generatedSerial;
            } elseif (empty($serials)) {
                // If no customer either, generate a simple serial: EQP_{eqp_id}
                $generatedSerial = 'EQP_' . $eqpId;
                $serials[] = $generatedSerial;
            }
            
            foreach ($serials as $serial) {
                if (empty($serial)) {
                    continue;
                }

                if (!$dry && $productId) {
                    $serialPayload = $transformer->toProductSerialPayload($serial, $productId);
                    
                    // Add customer linkage info
                    $serialPayload['legacy_customer_id'] = $legacyCustomerId;
                    $serialPayload['organization_id'] = $organizationId;
                    
                    // If linked to customer, get their head branch and set status to 'working'
                    if ($organizationId) {
                        $headBranch = DB::table('branches')
                            ->where('organization_id', $organizationId)
                            ->orderBy('id')
                            ->first();
                        
                        $serialPayload['branch_id'] = $headBranch ? $headBranch->id : null;
                        $serialPayload['status'] = 'working';
                    }
                    
                    $result = $serialWriter->create($serialPayload);

                    if ($result['success']) {
                        $serialsCreated++;
                        if ($organizationId) {
                            $serialsWithCustomer++;
                        }
                        $serialRows[] = [
                            'legacy_eqp_id' => $row['eqp_id'],
                            'serial_number' => $serial,
                            'product_id' => $productId,
                            'legacy_customer_id' => $legacyCustomerId,
                            'organization_id' => $organizationId,
                            'new_serial_id' => $result['id'],
                        ];
                    } else {
                        // Conflict: serial already exists
                        // Check if we can reassign (existing belongs to non-imported customer)
                        $existing = DB::table('product_serials')
                            ->where('serial_number', $serial)
                            ->first();
                        
                        $existingBelongsToValidCustomer = $existing->organization_id !== null;
                        
                        // If current equipment belongs to an imported customer but existing doesn't, reassign
                        if ($organizationId && !$existingBelongsToValidCustomer) {
                            // Get branch for this organization
                            $headBranch = DB::table('branches')
                                ->where('organization_id', $organizationId)
                                ->orderBy('id')
                                ->first();
                            
                            // Reassign the serial to the imported customer
                            DB::table('product_serials')
                                ->where('id', $existing->id)
                                ->update([
                                    'organization_id' => $organizationId,
                                    'branch_id' => $headBranch ? $headBranch->id : null,
                                    'legacy_customer_id' => $legacyCustomerId,
                                    'status' => 'working',
                                    'updated_at' => now(),
                                ]);
                            
                            $serialsWithCustomer++;
                            $serialRows[] = [
                                'legacy_eqp_id' => $row['eqp_id'],
                                'serial_number' => $serial,
                                'product_id' => $productId,
                                'legacy_customer_id' => $legacyCustomerId,
                                'organization_id' => $organizationId,
                                'new_serial_id' => $existing->id . ' (reassigned)',
                            ];
                            
                            $conflictRows[] = [
                                'legacy_eqp_id' => $row['eqp_id'],
                                'serial_number' => $serial,
                                'intended_product_id' => $productId,
                                'legacy_customer_id' => $legacyCustomerId,
                                'existing_product_id' => $result['existing_product_id'],
                                'existing_serial_id' => $result['id'],
                                'action' => 'reassigned_to_imported_customer',
                            ];
                        } else {
                            $serialConflicts++;
                            $conflictRows[] = [
                                'legacy_eqp_id' => $row['eqp_id'],
                                'serial_number' => $serial,
                                'intended_product_id' => $productId,
                                'legacy_customer_id' => $legacyCustomerId,
                                'existing_product_id' => $result['existing_product_id'],
                                'existing_serial_id' => $result['id'],
                                'action' => 'skipped_conflict',
                            ];
                        }
                    }
                } else {
                    // Dry run
                    $serialRows[] = [
                        'legacy_eqp_id' => $row['eqp_id'],
                        'serial_number' => $serial,
                        'product_id' => $productId,
                        'legacy_customer_id' => $legacyCustomerId,
                        'organization_id' => $organizationId,
                        'new_serial_id' => null,
                    ];
                }
            }
        }

        $report->csv('products.csv', [
            'legacy_eqp_id',
            'name',
            'manufacturer',
            'model',
            'price',
            'new_product_id',
        ], $productRows);

        $report->csv('product_serials.csv', [
            'legacy_eqp_id',
            'serial_number',
            'product_id',
            'legacy_customer_id',
            'organization_id',
            'new_serial_id',
        ], $serialRows);

        if ($conflictRows) {
            $report->csv('serial_conflicts.csv', [
                'legacy_eqp_id',
                'serial_number',
                'intended_product_id',
                'legacy_customer_id',
                'existing_product_id',
                'existing_serial_id',
                'action',
            ], $conflictRows);
        }

        return [
            'products' => $productsCreated,
            'serials_created' => $serialsCreated,
            'serials_with_customer' => $serialsWithCustomer,
            'serial_conflicts' => $serialConflicts,
        ];
    }

    protected function verifyPhones(): void
    {
        $totalPhones = DB::table('phones')->count();
        $totalCustomers = DB::table('customers')->count();
        
        $this->info("  ✓ Total phones in database: {$totalPhones}");
        $this->info("  ✓ Total customers: {$totalCustomers}");

        if ($totalPhones > 0) {
            $this->info('  ✓ Phones were imported successfully in Part1');
        } else {
            $this->warn('  ⚠️  No phones found! They should have been imported in Part1');
        }
    }
}

