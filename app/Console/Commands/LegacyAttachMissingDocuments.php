<?php

namespace App\Console\Commands;

use App\Models\Ticket;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class LegacyAttachMissingDocuments extends Command
{
    protected $signature = 'legacy:attach:missing-docs';
	protected $description = 'إضافة الملفات المفقودة من مجلد images [Deprecated: استخدم legacy:migrate:all]';

    public function handle(): int
    {
        $this->info('🔍 البحث عن الملفات المفقودة...');
        $this->newLine();

        $reportPath = storage_path('app/public/import-reports/tickets_missing_documents.csv');
        if (!file_exists($reportPath)) {
            $this->error('⚠️  التقرير غير موجود. قم بتشغيل legacy:report:tickets أولاً');
            return 1;
        }

        $csv = array_map('str_getcsv', file($reportPath));
        array_shift($csv); // Remove header

        $found = 0;
        $notFound = 0;
        $attached = 0;

        $searchPaths = [
            config('legacy_import.legacy_images_path'),
            config('legacy_import.legacy_docs_path'),
        ];

        foreach ($csv as $row) {
            if (count($row) < 4) {
                continue;
            }

            $ticketId = $row[1] ?? null;
            $filename = $row[2] ?? null;

            if (!$ticketId || !$filename) {
                continue;
            }

            $filePath = null;
            foreach ($searchPaths as $basePath) {
                if (file_exists($basePath . '/' . $filename)) {
                    $filePath = $basePath . '/' . $filename;
                    $found++;
                    break;
                }
            }

            if ($filePath) {
                $ticket = Ticket::find($ticketId);
                if ($ticket) {
                    try {
                        $ticket->addMedia($filePath)
                            ->preservingOriginal()
                            ->toMediaCollection('attachments');
                        $attached++;
                    } catch (\Exception $e) {
                        // File already attached or error
                    }
                }
            } else {
                $notFound++;
            }
        }

        $this->newLine();
        $this->info("✅ النتائج:");
        $this->info("   • تم العثور على: {$found} ملف");
        $this->info("   • تم إرفاق: {$attached} ملف");
        $this->info("   • غير موجود: {$notFound} ملف");

        return 0;
    }
}
