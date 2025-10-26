<?php

namespace App\Console\Commands;

use App\Services\LegacyImport\ReportWriter;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class LegacyTicketsReport extends Command
{
    protected $signature = 'legacy:report:tickets';
    protected $description = 'إنشاء تقارير مفصلة عن نقل التذاكر';

    public function handle(ReportWriter $report): int
    {
        $this->info('🔍 إنشاء تقارير نقل التذاكر...');
        $this->newLine();

        // Get ticket map
        $ticketMap = json_decode(
            DB::table('import_state')->where('section', 'ticket_map')->value('id_map') ?? '{}',
            true
        );
        $reverseMap = array_flip($ticketMap);

        // Report 1: Tickets without equipment
        $this->info('1. التذاكر بدون معدات...');
        $ticketsWithoutSerial = DB::table('tickets')
            ->whereNull('product_serial_id')
            ->get();

        $missingEquipmentRows = [];
        foreach ($ticketsWithoutSerial as $ticket) {
            $postId = $reverseMap[$ticket->id] ?? null;
            if (!$postId) {
                continue;
            }

            $post = DB::connection('mysql_legacy')
                ->table('post')
                ->where('pst_id', $postId)
                ->first();

            if ($post) {
                $equipment = DB::connection('mysql_legacy')
                    ->table('equipment')
                    ->where('eqp_id', $post->pst_equipment)
                    ->first();

                $missingEquipmentRows[] = [
                    'ticket_id' => $ticket->id,
                    'post_id' => $postId,
                    'legacy_eqp_id' => $post->pst_equipment,
                    'eqp_serial' => $equipment->eqp_serial ?? '',
                    'eqp_name' => $equipment->eqp_name ?? '',
                    'legacy_cstm_id' => $post->pst_cstm,
                    'customer_id' => $ticket->customer_id,
                ];
            }
        }

        $report->csv('tickets_missing_equipment.csv', [
            'ticket_id',
            'post_id',
            'legacy_eqp_id',
            'eqp_serial',
            'eqp_name',
            'legacy_cstm_id',
            'customer_id',
        ], $missingEquipmentRows);

        $this->info("   ✓ تم إنشاء tickets_missing_equipment.csv ({$ticketsWithoutSerial->count()} تذكرة)");

        // Report 2: Missing documents
        $this->info('2. الملفات المفقودة...');
        $allDocs = DB::connection('mysql_legacy')
            ->table('post_doc')
            ->get();

        $missingDocs = [];
        foreach ($allDocs as $doc) {
            $files = explode(',', $doc->pst_doc ?? '');
            foreach ($files as $file) {
                $file = trim($file);
                if (!$file) {
                    continue;
                }

                $paths = [
                    '/Users/hanafawy/Herd/old-biolab/docs/' . $file,
                    '/Users/hanafawy/Herd/old-biolab/upload/' . $file,
                ];

                $found = false;
                foreach ($paths as $path) {
                    if (file_exists($path)) {
                        $found = true;
                        break;
                    }
                }

                if (!$found) {
                    $ticketId = $ticketMap[$doc->pst_no] ?? null;
                    $missingDocs[] = [
                        'post_id' => $doc->pst_no,
                        'ticket_id' => $ticketId,
                        'filename' => $file,
                        'legacy_cstm_id' => $doc->pst_cstm,
                    ];
                }
            }
        }

        $report->csv('tickets_missing_documents.csv', [
            'post_id',
            'ticket_id',
            'filename',
            'legacy_cstm_id',
        ], $missingDocs);

        $this->info("   ✓ تم إنشاء tickets_missing_documents.csv (" . count($missingDocs) . " ملف)");

        // Report 3: Tickets summary by status
        $this->info('3. ملخص التذاكر...');
        $summary = DB::table('tickets')
            ->select('status', 'type', DB::raw('COUNT(*) as count'))
            ->groupBy('status', 'type')
            ->get();

        $summaryRows = [];
        foreach ($summary as $row) {
            $summaryRows[] = [
                'status' => $row->status,
                'type' => $row->type,
                'count' => $row->count,
            ];
        }

        $report->csv('tickets_summary.csv', [
            'status',
            'type',
            'count',
        ], $summaryRows);

        $this->info("   ✓ تم إنشاء tickets_summary.csv");

        $this->newLine();
        $this->info('✅ تم إنشاء جميع التقارير في storage/app/public/import-reports');

        return 0;
    }
}
