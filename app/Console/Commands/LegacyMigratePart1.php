<?php
namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Services\LegacyImport\Part1Importer;

class LegacyMigratePart1 extends Command
{
    protected $signature = 'legacy:migrate:part1
        {--dry : Dry-run (لا يكتب في قاعدة البيانات الجديدة)}
        {--resume : استئناف من آخر نقطة}
        {--company-org-id= : ID منظمة الشركة لفروع company القديمة}
        {--limit= : حد أقصى لكل قسم}
    ';

    protected $description = 'Import type_customer, customers->organizations, areas_branch, branches (company)';

    public function handle(Part1Importer $importer)
    {
        $opts = [
            'dry' => (bool) $this->option('dry'),
            'resume' => (bool) $this->option('resume'),
            'company_org_id' => $this->option('company-org-id'),
            'limit' => $this->option('limit') ? (int)$this->option('limit') : null,
        ];

        $importer->run($opts, $this->output);
        return self::SUCCESS;
    }
}
