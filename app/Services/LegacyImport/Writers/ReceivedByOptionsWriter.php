<?php

namespace App\Services\LegacyImport\Writers;

use Illuminate\Support\Facades\DB;

class ReceivedByOptionsWriter
{
    /**
     * Upsert received_by_option by options_en (or options_ar if en is empty)
     */
    public function upsert(array $payload): int
    {
        $lookupKey = !empty($payload['options_en']) ? 'options_en' : 'options_ar';
        $lookupValue = $payload[$lookupKey];

        $existing = DB::table('received_by_options')
            ->where($lookupKey, $lookupValue)
            ->first();

        if ($existing) {
            DB::table('received_by_options')
                ->where('id', $existing->id)
                ->update([
                    'label' => $payload['label'],
                    'options_ar' => $payload['options_ar'],
                    'options_en' => $payload['options_en'],
                    'is_active' => $payload['is_active'],
                    'sort' => $payload['sort'],
                    'updated_at' => now(),
                ]);
            return $existing->id;
        }

        return DB::table('received_by_options')->insertGetId(array_merge($payload, [
            'created_at' => now(),
            'updated_at' => now(),
        ]));
    }
}

