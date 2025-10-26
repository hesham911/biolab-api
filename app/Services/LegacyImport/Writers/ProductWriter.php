<?php

namespace App\Services\LegacyImport\Writers;

use Illuminate\Support\Facades\DB;

class ProductWriter
{
    /**
     * Upsert product by manufacturer + model + name_en
     * Returns product ID
     */
    public function upsert(array $payload): int
    {
        $manufacturer = $payload['manufacturer'] ?? '';
        $model = $payload['model'] ?? '';
        $nameEn = $payload['name_en'];

        // First, try to find exact match
        $existing = $this->findExactMatch($manufacturer, $model, $nameEn);

        if ($existing) {
            // Update existing product with better data (keep non-empty values)
            $this->updateExisting($existing->id, $payload);
            return $existing->id;
        }

        // Insert new product
        return DB::table('products')->insertGetId(array_merge($payload, [
            'created_at' => now(),
            'updated_at' => now(),
        ]));
    }

    /**
     * Find exact match
     */
    protected function findExactMatch(string $manufacturer, string $model, string $nameEn): ?object
    {
        return DB::table('products')
            ->where('manufacturer', $manufacturer)
            ->where(function($q) use ($model) {
                if (empty($model)) {
                    $q->whereNull('model')->orWhere('model', '');
                } else {
                    $q->where('model', $model);
                }
            })
            ->where('name_en', $nameEn)
            ->first();
    }

    /**
     * Update existing product intelligently
     */
    protected function updateExisting(int $productId, array $payload): void
    {
        $existing = DB::table('products')->where('id', $productId)->first();
        
        $updates = [];

        // Update name_ar if current is empty
        if (empty($existing->name_ar) && !empty($payload['name_ar'])) {
            $updates['name_ar'] = $payload['name_ar'];
        }

        // Update descriptions if current is empty
        if (empty($existing->description_en) && !empty($payload['description_en'])) {
            $updates['description_en'] = $payload['description_en'];
        }
        if (empty($existing->description_ar) && !empty($payload['description_ar'])) {
            $updates['description_ar'] = $payload['description_ar'];
        }

        // Update price if current is 0
        if ($existing->price == 0 && $payload['price'] > 0) {
            $updates['price'] = $payload['price'];
        }

        // Always update is_active and timestamp
        $updates['is_active'] = $payload['is_active'];
        $updates['updated_at'] = now();

        if (!empty($updates)) {
            DB::table('products')
                ->where('id', $productId)
                ->update($updates);
        }
    }

    /**
     * Find product by manufacturer + model + name_en
     */
    public function findByKey(string $manufacturer, string $model, string $nameEn): ?object
    {
        return $this->findExactMatch($manufacturer, $model, $nameEn);
    }
}

