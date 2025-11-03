<?php

namespace App\Console\Commands;

use App\Enum\SignatureRoleEnum;
use App\Models\TicketReportSignature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class LegacyFixReportForms extends Command
{
    protected $signature = 'legacy:fix:report-forms';
    protected $description = 'إنشاء ticket_report_forms لجميع الزيارات التي لها post_doc';

    public function handle(): int
    {
        $this->info('🔧 إصلاح ticket_report_forms...');
        $this->newLine();

        // Get ticket map
        $ticketMap = json_decode(
            DB::table('import_state')->where('section', 'ticket_map')->value('id_map') ?? '{}',
            true
        );

        // Get all post_doc
        $allDocs = DB::connection('mysql_legacy')
            ->table('post_doc')
            ->get();

        $created = 0;
        $skipped = 0;
        $alreadyExists = 0;

        foreach ($allDocs as $doc) {
            $postId = $doc->pst_no;
            $ticketId = $ticketMap[$postId] ?? null;

            if (!$ticketId) {
                $skipped++;
                continue;
            }

            // Get ticket visits
            $visits = DB::table('ticket_visits')
                ->where('ticket_id', $ticketId)
                ->orderBy('visit_no')
                ->get();

            if ($visits->isEmpty()) {
                // No visits - create a default visit
                $engineerId = DB::table('tickets')->where('id', $ticketId)->value('assigned_engineer_id');
                
                // If engineer doesn't exist, try to find any engineer
                if ($engineerId && !DB::table('engineers')->where('id', $engineerId)->exists()) {
                    $engineerId = DB::table('engineers')->orderBy('id')->value('id');
                }
                
                $visitId = DB::table('ticket_visits')->insertGetId([
                    'ticket_id' => $ticketId,
                    'visit_no' => 1,
                    'engineer_id' => $engineerId,
                    'source' => DB::table('tickets')->where('id', $ticketId)->value('type') ?? 'client_request',
                    'scheduled_for' => $doc->pst_cdate ?? now(),
                    'started_at' => $doc->pst_cdate ?? now(),
                    'ended_at' => $doc->pst_cdate ?? now(),
                    'is_final' => true,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                $visit = (object)['id' => $visitId];
            } else {
                // Use the last visit (or the only visit)
                $visit = $visits->last();
            }

            // Check if report form already exists
            $existingForm = DB::table('ticket_report_forms')
                ->where('ticket_visit_id', $visit->id)
                ->exists();

            if ($existingForm) {
                $alreadyExists++;
                continue;
            }

            // Get post data
            $post = DB::connection('mysql_legacy')
                ->table('post')
                ->where('pst_id', $postId)
                ->first();

            if (!$post) {
                $skipped++;
                continue;
            }

            // Get achievement_report to determine job_completed from ach_done
            $achievementReport = DB::connection('mysql_legacy')
                ->table('achievement_report')
                ->where('pst_id', $postId)
                ->first();
            
            $jobCompleted = $achievementReport && isset($achievementReport->ach_done) 
                ? ($achievementReport->ach_done == 1) 
                : false;

            // Create report form
            DB::table('ticket_report_forms')->insert([
                'ticket_visit_id' => $visit->id,
                'job_completed' => $jobCompleted,
                'instrument_working' => null,
                'mat_no' => null,
                'description' => $post->pst_content ?? null,
                'quantity' => null,
                'alarm_code' => $post->pst_title ?? null,
                'alarm_description' => null,
                'action' => null,
                'note' => $post->pst_note_trans ?? null,
                'created_at' => $doc->pst_cdate ?? now(),
                'updated_at' => $doc->pst_cdate ?? now(),
            ]);

            // Create signatures if available
            // Customer signature
            if ($doc->pst_cstm_name || $doc->pst_sign_img) {
                $existingCustomerSig = TicketReportSignature::where('ticket_visit_id', $visit->id)
                    ->where('signed_by_role', SignatureRoleEnum::CUSTOMER)
                    ->exists();

                if (!$existingCustomerSig) {
                    try {
                        TicketReportSignature::create([
                            'ticket_visit_id' => $visit->id,
                            'signed_by_role' => SignatureRoleEnum::CUSTOMER,
                            'name' => $doc->pst_cstm_name ?? null,
                            'signed_at' => $doc->pst_cdate ?? now(),
                            'source' => 'client_app', // Legacy import treated as client app
                        ]);
                    } catch (\Exception $e) {
                        // Ignore duplicate
                    }
                }
            }

            // Engineer signature
            $existingEngineerSig = TicketReportSignature::where('ticket_visit_id', $visit->id)
                ->where('signed_by_role', SignatureRoleEnum::ENGINEER)
                ->exists();

            if (!$existingEngineerSig) {
                try {
                        TicketReportSignature::create([
                            'ticket_visit_id' => $visit->id,
                            'signed_by_role' => SignatureRoleEnum::ENGINEER,
                            'name' => null,
                            'signed_at' => $doc->pst_cdate ?? now(),
                            'source' => 'engineer_app', // Legacy import treated as engineer app
                        ]);
                } catch (\Exception $e) {
                    // Ignore duplicate
                }
            }

            $created++;
        }

        $this->newLine();
        $this->info("✅ النتائج:");
        $this->info("   • تم إنشاء: {$created} report form");
        $this->info("   • موجود مسبقاً: {$alreadyExists}");
        $this->info("   • تم التخطي: {$skipped}");

        $this->newLine();

        // Final stats
        $totalForms = DB::table('ticket_report_forms')->count();
        $totalSignatures = DB::table('ticket_report_signatures')->count();
        
        $this->info("📊 الإحصائيات النهائية:");
        $this->info("   • Report Forms: {$totalForms}");
        $this->info("   • Signatures: {$totalSignatures}");

        return 0;
    }
}

