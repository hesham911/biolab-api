<?php

namespace App\Console\Commands;

use App\Services\LegacyImport\LegacyMaterialClassifier;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class RederiveReportMaterials extends Command
{
    protected $signature = 'materials:rederive
                {--dry : Dry-run mode (no writes)}
                {--chunk=500 : Chunk size for current-DB iteration}';

    protected $description = 'Re-derive canonical ticket_report_forms.materials_used from old-bio-lab (read-only source), convert test-stage scalar material rows, and preserve legacy description narrative. Idempotent.';

    /** @var array<string,int> */
    private array $stats = [
        'mapped_forms_inspected' => 0,
        'no_material_forms_nulled' => 0,
        'material_forms_generated' => 0,
        'multi_material_forms' => 0,
        'duplicate_source_rows_removed' => 0,
        'ambiguous_material_overrides' => 0,
        'ambiguous_not_material_overrides' => 0,
        'junk_rows_excluded' => 0,
        'teststage_forms_converted' => 0,
        'teststage_forms_no_material' => 0,
        'narrative_already_preserved' => 0,
        'narrative_migrated' => 0,
        'narrative_unresolved' => 0,
        'errors' => 0,
    ];

    public function handle(LegacyMaterialClassifier $classifier): int
    {
        $dry = (bool) $this->option('dry');
        $this->{$dry ? 'info' : 'warn'}($dry ? '🔍 DRY-RUN: no writes.' : '⚠️  WRITE mode: current DB will be updated. old-bio-lab is READ ONLY.');
        $this->newLine();

        $ticketMapJson = DB::table('import_state')->where('section', 'ticket_map')->value('id_map');
        if (! $ticketMapJson) {
            $this->error('No ticket_map in import_state. Cannot map legacy source.');

            return self::FAILURE;
        }

        /** @var array<int,int> $ticketMap legacy pst_id => current ticket_id */
        $ticketMap = json_decode($ticketMapJson, true) ?: [];

        // ticket_id => [pst_id, ...]
        $ticketToPsts = [];
        foreach ($ticketMap as $pstId => $ticketId) {
            $ticketToPsts[(int) $ticketId][] = (int) $pstId;
        }
        $mappedTicketIds = array_keys($ticketToPsts);
        $mappedTicketSet = array_flip($mappedTicketIds);

        // Override override-usage accounting (from config, intersected with what actually gets processed)
        $materialOverrideIds = array_flip(config('legacy_materials.material_ids', []));
        $notMaterialOverrideIds = array_flip(config('legacy_materials.not_material_ids', []));

        $this->info('=== Phase 1: Legacy material re-derivation (mapped tickets) ===');
        $this->rederiveLegacy($classifier, $ticketToPsts, $materialOverrideIds, $notMaterialOverrideIds, $dry);

        $this->newLine();
        $this->info('=== Phase 2: Legacy description narrative preservation ===');
        if (Schema::hasColumn('ticket_report_forms', 'description')) {
            $this->preserveNarrative($mappedTicketSet, $dry);
        } else {
            $this->line('  skipped: description column already dropped.');
        }

        $this->newLine();
        $this->info('=== Phase 3: Test-stage scalar → canonical conversion ===');
        if (Schema::hasColumn('ticket_report_forms', 'mat_no')) {
            $this->convertTestStage($mappedTicketSet, $dry);
        } else {
            $this->line('  skipped: scalar material columns already dropped.');
        }

        $this->newLine();
        $this->info('=== Summary ===');
        foreach ($this->stats as $k => $v) {
            $this->line(sprintf('  %-34s %d', $k, $v));
        }

        return self::SUCCESS;
    }

    /**
     * Aggregate canonical materials per mapped ticket and store on the last
     * visit's report form; null the ticket's other report forms.
     *
     * @param  array<int, array<int>>  $ticketToPsts
     * @param  array<int,int>  $materialOverrideIds
     * @param  array<int,int>  $notMaterialOverrideIds
     */
    private function rederiveLegacy(LegacyMaterialClassifier $classifier, array $ticketToPsts, array $materialOverrideIds, array $notMaterialOverrideIds, bool $dry): void
    {
        $bar = $this->output->createProgressBar(count($ticketToPsts));
        $bar->start();

        foreach ($ticketToPsts as $ticketId => $pstIds) {
            $bar->advance();

            // The ticket's report forms, ordered by visit number.
            $forms = DB::table('ticket_report_forms')
                ->join('ticket_visits', 'ticket_visits.id', '=', 'ticket_report_forms.ticket_visit_id')
                ->where('ticket_visits.ticket_id', $ticketId)
                ->orderBy('ticket_visits.visit_no')
                ->select('ticket_report_forms.id')
                ->pluck('ticket_report_forms.id')
                ->all();

            if (empty($forms)) {
                continue;
            }

            $this->stats['mapped_forms_inspected'] += count($forms);

            // All achievement rows for all posts of this ticket.
            $rows = DB::connection('mysql_legacy')
                ->table('achievement_report')
                ->whereIn('pst_id', $pstIds)
                ->orderBy('id')
                ->get()
                ->map(fn ($r) => (array) $r)
                ->toArray();

            // Override usage accounting.
            foreach ($rows as $row) {
                $id = (int) ($row['id'] ?? 0);
                if (isset($materialOverrideIds[$id])) {
                    $this->stats['ambiguous_material_overrides']++;
                }
                if (isset($notMaterialOverrideIds[$id])) {
                    $classified = $classifier->toMaterial($row);
                    // Only count as a junk/exclusion when the automatic rule would otherwise have kept it.
                    $matNo = trim((string) ($row['matNO'] ?? ''));
                    $desc = trim((string) ($row['description'] ?? ''));
                    $wouldBeMaterial = $matNo !== '' || ($desc !== '' && (float) ($row['qty'] ?? 0) > 0) || isset($materialOverrideIds[$id]);
                    if ($classified === null && $wouldBeMaterial) {
                        // distinguish absurd-qty junk from ambiguous not-material text
                        if ((float) ($row['qty'] ?? 0) > 100) {
                            $this->stats['junk_rows_excluded']++;
                        } else {
                            $this->stats['ambiguous_not_material_overrides']++;
                        }
                    }
                }
            }

            $rawMaterialCount = 0;
            foreach ($rows as $row) {
                if ($classifier->toMaterial($row) !== null) {
                    $rawMaterialCount++;
                }
            }
            $materials = $classifier->materialsFromRows($rows);
            $this->stats['duplicate_source_rows_removed'] += max(0, $rawMaterialCount - count($materials));

            $lastFormId = end($forms);
            $encoded = ! empty($materials) ? json_encode($materials, JSON_UNESCAPED_UNICODE) : null;

            if (! empty($materials)) {
                $this->stats['material_forms_generated']++;
                if (count($materials) > 1) {
                    $this->stats['multi_material_forms']++;
                }
            } else {
                $this->stats['no_material_forms_nulled']++;
            }

            if (! $dry) {
                try {
                    // Materials on the last visit's report form.
                    DB::table('ticket_report_forms')->where('id', $lastFormId)->update(['materials_used' => $encoded]);
                    // Null materials on the ticket's other report forms (avoid duplicated/stale materials).
                    $others = array_filter($forms, fn ($id) => $id !== $lastFormId);
                    if (! empty($others)) {
                        DB::table('ticket_report_forms')->whereIn('id', $others)->update(['materials_used' => null]);
                    }
                } catch (\Throwable $e) {
                    $this->stats['errors']++;
                }
            }
        }

        $bar->finish();
        $this->newLine();
    }

    /**
     * Preserve legacy narrative held only in `description` into `work_summary`.
     * Skips duplicates (description already equals work_summary or note) and
     * only fills an empty work_summary. Idempotent.
     *
     * @param  array<int,int>  $mappedTicketSet
     */
    private function preserveNarrative(array $mappedTicketSet, bool $dry): void
    {
        DB::table('ticket_report_forms')
            ->join('ticket_visits', 'ticket_visits.id', '=', 'ticket_report_forms.ticket_visit_id')
            ->whereNotNull('ticket_report_forms.description')
            ->select('ticket_report_forms.id', 'ticket_report_forms.description', 'ticket_report_forms.work_summary', 'ticket_report_forms.note', 'ticket_visits.ticket_id')
            ->orderBy('ticket_report_forms.id')
            ->chunkById((int) $this->option('chunk'), function ($forms) use ($mappedTicketSet, $dry) {
                foreach ($forms as $form) {
                    // Only legacy-mapped forms carry pst_content narrative in description.
                    if (! isset($mappedTicketSet[(int) $form->ticket_id])) {
                        continue;
                    }

                    $desc = $this->norm($form->description);
                    if ($desc === null) {
                        continue;
                    }

                    // Already preserved somewhere equivalent.
                    if ($desc === $this->norm($form->work_summary) || $desc === $this->norm($form->note)) {
                        $this->stats['narrative_already_preserved']++;

                        continue;
                    }

                    if ($this->norm($form->work_summary) === null) {
                        if (! $dry) {
                            DB::table('ticket_report_forms')->where('id', $form->id)->update(['work_summary' => trim((string) $form->description)]);
                        }
                        $this->stats['narrative_migrated']++;
                    } else {
                        // work_summary already holds different content — do not overwrite.
                        $this->stats['narrative_unresolved']++;
                    }
                }
            }, 'ticket_report_forms.id', 'id');
    }

    /**
     * Convert runtime/test-stage single-material scalar rows into canonical
     * materials_used. Only rows whose ticket is NOT legacy-mapped.
     *
     * @param  array<int,int>  $mappedTicketSet
     */
    private function convertTestStage(array $mappedTicketSet, bool $dry): void
    {
        DB::table('ticket_report_forms')
            ->join('ticket_visits', 'ticket_visits.id', '=', 'ticket_report_forms.ticket_visit_id')
            ->select('ticket_report_forms.id', 'ticket_report_forms.mat_no', 'ticket_report_forms.quantity', 'ticket_report_forms.description', 'ticket_report_forms.materials_used', 'ticket_visits.ticket_id')
            ->orderBy('ticket_report_forms.id')
            ->chunkById((int) $this->option('chunk'), function ($forms) use ($mappedTicketSet, $dry) {
                foreach ($forms as $form) {
                    if (isset($mappedTicketSet[(int) $form->ticket_id])) {
                        continue; // legacy form, handled by Phase 1
                    }

                    // Idempotency: skip if materials already present.
                    if (! empty($form->materials_used) && $form->materials_used !== 'null') {
                        continue;
                    }

                    $matNo = $this->norm($form->mat_no);
                    $description = $this->norm($form->description);
                    $qty = $form->quantity !== null ? (int) $form->quantity : null;

                    // Scalar material exists when a part number or quantity was provided.
                    $hasScalarMaterial = $matNo !== null || $qty !== null;

                    if (! $hasScalarMaterial) {
                        $this->stats['teststage_forms_no_material']++;

                        continue;
                    }

                    $material = [[
                        'part_no' => $matNo,
                        'manufacturing_no' => null,
                        'description' => $description,
                        'qty' => $qty !== null && $qty > 0 ? $qty : 1,
                    ]];

                    if (! $dry) {
                        DB::table('ticket_report_forms')->where('id', $form->id)
                            ->update(['materials_used' => json_encode($material, JSON_UNESCAPED_UNICODE)]);
                    }
                    $this->stats['teststage_forms_converted']++;
                }
            }, 'ticket_report_forms.id', 'id');
    }

    private function norm(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }
        $t = trim((string) $value);

        return $t === '' ? null : $t;
    }
}
