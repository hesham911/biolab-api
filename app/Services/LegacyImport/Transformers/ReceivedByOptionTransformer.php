<?php

namespace App\Services\LegacyImport\Transformers;

class ReceivedByOptionTransformer
{
    /**
     * Transform type_achievement row to received_by_options payload
     */
    public function fromLegacyTypeAchievement(array $row): array
    {
        $name = trim($row['type_name'] ?? '');
        $desc = trim($row['type_desc'] ?? '');

        return [
            'label' => $name, // Required field
            'options_en' => $name,
            'options_ar' => $desc ?: $name, // Fallback to name if desc is empty
            'is_active' => true,
            'sort' => (int)($row['type_id'] ?? 0),
        ];
    }

    /**
     * Get unique key for upsert (options_en or options_ar)
     */
    public function getUniqueKey(array $payload): string
    {
        return strtolower(trim($payload['options_en'] ?: $payload['options_ar']));
    }
}

