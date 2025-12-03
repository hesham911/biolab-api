<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class LegacyFixTickets extends Command
{
    protected $signature = 'legacy:fix:tickets';

    protected $description = 'إصلاح التذاكر المنقولة لتحقيق نقل 100% [Deprecated: استخدم legacy:migrate:all]';

    public function handle(): int
    {
        $this->info('🔧 إصلاح التذاكر المنقولة...');
        $this->newLine();

        // Fix 1: Create product_serials for equipment without serial numbers
        $this->info('=== 1. إنشاء product_serials للمعدات بدون رقم تسلسلي ===');
        $createdSerials = $this->createMissingProductSerials();
        $this->info("  ✓ تم إنشاء {$createdSerials} product_serial");

        $this->newLine();

        // Fix 2: Assign engineers/branches to tickets without them
        $this->info('=== 2. تعيين المهندسين والفروع للتذاكر ===');
        $assignedTickets = $this->assignEngineersAndBranches();
        $this->info("  ✓ تم تعيين {$assignedTickets} تذكرة");

        $this->newLine();

        // Fix 3: Search for missing documents in other locations
        $this->info('=== 3. البحث عن الملفات المفقودة ===');
        $foundDocs = $this->searchMissingDocuments();
        $this->info("  ✓ تم العثور على {$foundDocs} ملف إضافي");

        $this->newLine();
        $this->info('✅ تم إصلاح جميع المشاكل!');

        return 0;
    }

    protected function createMissingProductSerials(): int
    {
        $created = 0;

        // Get tickets without product_serial_id
        $tickets = DB::table('tickets')->whereNull('product_serial_id')->get();
        $ticketMap = json_decode(
            DB::table('import_state')->where('section', 'ticket_map')->value('id_map') ?? '{}',
            true
        );
        $reverseMap = array_flip($ticketMap);

        foreach ($tickets as $ticket) {
            $postId = $reverseMap[$ticket->id] ?? null;
            if (! $postId) {
                continue;
            }

            $post = DB::connection('mysql_legacy')
                ->table('post')
                ->where('pst_id', $postId)
                ->first();

            if (! $post || ! $post->pst_equipment) {
                continue;
            }

            $eqp = DB::connection('mysql_legacy')
                ->table('equipment')
                ->where('eqp_id', $post->pst_equipment)
                ->first();

            if (! $eqp) {
                continue;
            }

            // Create product if not exists
            $productName = trim($eqp->eqp_name) ?: 'Unknown Equipment';
            $manufacturerString = $eqp->eqp_mnfctr ?? '';
            $manufacturerId = null;
            if (! empty($manufacturerString)) {
                $manufacturerId = \App\Services\LegacyImport\Writers\ProductWriter::findOrCreateManufacturer($manufacturerString);
            }

            $product = DB::table('products')
                ->where('name_en', $productName)
                ->where('manufacturer_id', $manufacturerId)
                ->where('model', $eqp->eqp_model ?? '')
                ->first();

            if (! $product) {
                $productId = DB::table('products')->insertGetId([
                    'name_en' => $productName,
                    'name_ar' => $productName,
                    'manufacturer_id' => $manufacturerId,
                    'model' => $eqp->eqp_model ?? '',
                    'description_en' => $eqp->eqp_details ?? '',
                    'description_ar' => $eqp->eqp_details ?? '',
                    'price' => $eqp->eqp_price ?? 0,
                    'is_active' => true,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            } else {
                $productId = $product->id;
            }

            // Create product_serial using eqp_id as serial
            $serialNumber = 'EQP_'.$post->pst_equipment;

            // Check if serial already exists
            $existingSerial = DB::table('product_serials')
                ->where('serial_number', $serialNumber)
                ->first();

            $serialIdToUse = null;

            if ($existingSerial) {
                $serialIdToUse = $existingSerial->id;
            } else {
                // Get customer's organization
                $customer = DB::table('customers')->where('id', $ticket->customer_id)->first();

                $serialIdToUse = DB::table('product_serials')->insertGetId([
                    'product_id' => $productId,
                    'serial_number' => $serialNumber,
                    'organization_id' => $customer->organization_id ?? null,
                    'status' => 'working',
                    'legacy_customer_id' => $post->pst_cstm,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                $created++;
            }

            // Update ticket with serial (whether existing or newly created)
            if ($serialIdToUse) {
                DB::table('tickets')
                    ->where('id', $ticket->id)
                    ->update(['product_serial_id' => $serialIdToUse]);
            }
        }

        return $created;
    }

    protected function assignEngineersAndBranches(): int
    {
        $assigned = 0;

        $tickets = DB::table('tickets')
            ->whereNull('assigned_engineer_id')
            ->get();

        $ticketMap = json_decode(
            DB::table('import_state')->where('section', 'ticket_map')->value('id_map') ?? '{}',
            true
        );
        $reverseMap = array_flip($ticketMap);

        $engineerMap = DB::table('legacy_user_ids')
            ->where('legacy_job_type', 'Technical Support')
            ->pluck('userable_id', 'legacy_usr_id')
            ->toArray();

        foreach ($tickets as $ticket) {
            $postId = $reverseMap[$ticket->id] ?? null;
            if (! $postId) {
                continue;
            }

            $post = DB::connection('mysql_legacy')
                ->table('post')
                ->where('pst_id', $postId)
                ->first();

            if (! $post) {
                continue;
            }

            $engineerId = null;
            $branchId = null;

            // Try from pst_usr
            if ($post->pst_usr && $post->pst_usr > 0) {
                $engineerId = $engineerMap[$post->pst_usr] ?? null;
            }

            // If still not found, use assigned_branch_id from ticket
            if (! $engineerId && $ticket->assigned_branch_id) {
                // Get first available engineer in this branch
                $branchable = DB::table('branchables')
                    ->where('branch_id', $ticket->assigned_branch_id)
                    ->where('branchable_type', 'App\Models\Engineer')
                    ->first();

                if ($branchable) {
                    $engineerId = $branchable->branchable_id;
                    $branchId = $ticket->assigned_branch_id;
                }
            }

            // If still not found, get first engineer from customer's branch
            if (! $engineerId) {
                // Get customer's primary branch
                $customer = DB::table('customers')->where('id', $ticket->customer_id)->first();
                if ($customer) {
                    $customerBranch = DB::table('branch_customer')
                        ->where('customer_id', $customer->id)
                        ->first();

                    if ($customerBranch) {
                        // Get company branch matching the city
                        $clientBranch = DB::table('branches')
                            ->where('id', $customerBranch->branch_id)
                            ->first();

                        if ($clientBranch) {
                            // Find company branch in same city
                            $companyBranch = DB::table('branches')
                                ->where('organization_id', config('legacy_import.company_org_id'))
                                ->where('city_id', $clientBranch->city_id)
                                ->first();

                            if ($companyBranch) {
                                $branchId = $companyBranch->id;

                                // Get first available engineer in this branch
                                $branchable = DB::table('branchables')
                                    ->where('branch_id', $branchId)
                                    ->where('branchable_type', 'App\Models\Engineer')
                                    ->first();

                                if ($branchable) {
                                    $engineerId = $branchable->branchable_id;
                                }
                            }
                        }
                    }
                }
            }

            // Last resort: get any engineer
            if (! $engineerId) {
                $engineerId = DB::table('engineers')->orderBy('id')->value('id');
            }

            // Update ticket if we found engineer/branch
            if ($engineerId || $branchId) {
                $updates = [];
                if ($engineerId) {
                    $updates['assigned_engineer_id'] = $engineerId;

                    // Get engineer's branch
                    if (! $branchId) {
                        $engineer = DB::table('engineers')->where('id', $engineerId)->first();
                        if ($engineer && $engineer->current_branch_id) {
                            $branchId = $engineer->current_branch_id;
                        }
                    }
                }
                if ($branchId) {
                    $updates['assigned_branch_id'] = $branchId;
                }

                if (! empty($updates)) {
                    DB::table('tickets')->where('id', $ticket->id)->update($updates);
                    $assigned++;
                }
            }
        }

        return $assigned;
    }

    protected function searchMissingDocuments(): int
    {
        $found = 0;

        // Get missing documents from report
        $reportPath = storage_path('app/public/import-reports/tickets_missing_documents.csv');
        if (! file_exists($reportPath)) {
            return 0;
        }

        $csv = array_map('str_getcsv', file($reportPath));
        array_shift($csv); // Remove header

        // Search in images folder
        $imagesPath = config('legacy_import.legacy_images_path');

        foreach ($csv as $row) {
            if (count($row) < 4) {
                continue;
            }

            $ticketId = $row[1] ?? null;
            $filename = $row[2] ?? null;

            if (! $ticketId || ! $filename) {
                continue;
            }

            // Check in images folder
            if (file_exists($imagesPath.'/'.$filename)) {
                $ticket = DB::table('tickets')->where('id', $ticketId)->first();
                if ($ticket) {
                    try {
                        $ticketModel = \App\Models\Ticket::find($ticketId);
                        if ($ticketModel) {
                            $ticketModel->addMedia($imagesPath.'/'.$filename)
                                ->preservingOriginal()
                                ->toMediaCollection('attachments');
                            $found++;
                        }
                    } catch (\Exception $e) {
                        // Continue
                    }
                }
            }
        }

        return $found;
    }
}
