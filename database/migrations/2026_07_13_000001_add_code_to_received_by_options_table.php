<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Known label variants for each stable report-category code. Backfill
     * matches case-insensitively against `label` and `options_en` so the
     * mapping survives environments where option IDs differ.
     *
     * @var array<string, list<string>>
     */
    private array $categoryLabelMap = [
        'emergency_call' => ['emergency call', 'emergency'],
        'installation' => ['installation'],
        'ppm' => ['ppm'],
        'workshop' => ['workshop'],
        'on_call' => ['on call', 'oncall', 'by call', 'bycall'],
    ];

    public function up(): void
    {
        if (! Schema::hasColumn('received_by_options', 'code')) {
            Schema::table('received_by_options', function (Blueprint $table) {
                $table->string('code')->nullable()->unique()->after('label');
            });
        }

        foreach ($this->categoryLabelMap as $code => $labels) {
            $alreadyAssigned = DB::table('received_by_options')->where('code', $code)->exists();
            if ($alreadyAssigned) {
                continue;
            }

            $optionId = DB::table('received_by_options')
                ->whereNull('deleted_at')
                ->whereNull('code')
                ->where(function ($query) use ($labels) {
                    foreach ($labels as $label) {
                        $query->orWhereRaw('LOWER(TRIM(label)) = ?', [$label])
                            ->orWhereRaw('LOWER(TRIM(options_en)) = ?', [$label]);
                    }
                })
                ->orderBy('id')
                ->value('id');

            if ($optionId) {
                DB::table('received_by_options')->where('id', $optionId)->update(['code' => $code]);
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('received_by_options', 'code')) {
            Schema::table('received_by_options', function (Blueprint $table) {
                $table->dropUnique(['code']);
                $table->dropColumn('code');
            });
        }
    }
};
