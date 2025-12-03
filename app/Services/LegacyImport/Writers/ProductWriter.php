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
        $manufacturerString = $payload['manufacturer'] ?? '';
        $model = $payload['model'] ?? '';
        $nameEn = $payload['name_en'];

        // Handle manufacturer: find or create manufacturer record
        $manufacturerId = null;
        if (! empty($manufacturerString)) {
            $manufacturerId = self::findOrCreateManufacturer($manufacturerString);
        }

        // Remove manufacturer string from payload and add manufacturer_id
        unset($payload['manufacturer']);
        $payload['manufacturer_id'] = $manufacturerId;

        // First, try to find exact match
        $existing = $this->findExactMatch($manufacturerId, $model, $nameEn);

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
     * Find or create manufacturer by name
     * Public static method so it can be used from other places
     */
    public static function findOrCreateManufacturer(?string $manufacturerName): ?int
    {
        if (empty($manufacturerName)) {
            return null;
        }
        $manufacturerName = trim($manufacturerName);
        if (empty($manufacturerName)) {
            return null;
        }

        // Try to find existing manufacturer
        $manufacturer = DB::table('manufacturers')
            ->where('name_en', $manufacturerName)
            ->orWhere('name_ar', $manufacturerName)
            ->first();

        if ($manufacturer) {
            return $manufacturer->id;
        }

        // Create new manufacturer (name_ar and name_en will be the same, logo = null)
        return DB::table('manufacturers')->insertGetId([
            'name_ar' => $manufacturerName,
            'name_en' => $manufacturerName,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * Find exact match
     */
    protected function findExactMatch(?int $manufacturerId, string $model, string $nameEn): ?object
    {
        $query = DB::table('products')
            ->where('name_en', $nameEn);

        if ($manufacturerId !== null) {
            $query->where('manufacturer_id', $manufacturerId);
        } else {
            $query->whereNull('manufacturer_id');
        }

        if (empty($model)) {
            $query->where(function ($q) {
                $q->whereNull('model')->orWhere('model', '');
            });
        } else {
            $query->where('model', $model);
        }

        return $query->first();
    }

    /**
     * Update existing product intelligently
     */
    protected function updateExisting(int $productId, array $payload): void
    {
        $existing = DB::table('products')->where('id', $productId)->first();

        $updates = [];

        // Update name_ar if current is empty
        if (empty($existing->name_ar) && ! empty($payload['name_ar'])) {
            $updates['name_ar'] = $payload['name_ar'];
        }

        // Update descriptions if current is empty
        if (empty($existing->description_en) && ! empty($payload['description_en'])) {
            $updates['description_en'] = $payload['description_en'];
        }
        if (empty($existing->description_ar) && ! empty($payload['description_ar'])) {
            $updates['description_ar'] = $payload['description_ar'];
        }

        // Update price if current is 0
        if ($existing->price == 0 && $payload['price'] > 0) {
            $updates['price'] = $payload['price'];
        }

        // Update manufacturer_id if provided
        if (array_key_exists('manufacturer_id', $payload)) {
            $updates['manufacturer_id'] = $payload['manufacturer_id'];
        }

        // Always update is_active and timestamp
        $updates['is_active'] = $payload['is_active'];
        $updates['updated_at'] = now();

        if (! empty($updates)) {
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
        $manufacturerId = null;
        if (! empty($manufacturer)) {
            $manufacturerId = self::findOrCreateManufacturer($manufacturer);
        }

        return $this->findExactMatch($manufacturerId, $model, $nameEn);
    }
}
