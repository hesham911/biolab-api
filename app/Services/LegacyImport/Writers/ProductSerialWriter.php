<?php

namespace App\Services\LegacyImport\Writers;

use Illuminate\Support\Facades\DB;

class ProductSerialWriter
{
    /**
     * Create product serial if serial_number is unique
     * Returns: ['success' => bool, 'id' => int|null, 'conflict' => bool]
     */
    public function create(array $payload): array
    {
        $serialNumber = $payload['serial_number'];

        // Check if serial already exists
        $existing = DB::table('product_serials')
            ->where('serial_number', $serialNumber)
            ->first();

        if ($existing) {
            return [
                'success' => false,
                'id' => $existing->id,
                'conflict' => true,
                'existing_product_id' => $existing->product_id,
            ];
        }

        // Insert new serial
        $id = DB::table('product_serials')->insertGetId(array_merge($payload, [
            'created_at' => now(),
            'updated_at' => now(),
        ]));

        return [
            'success' => true,
            'id' => $id,
            'conflict' => false,
        ];
    }

    /**
     * Check if serial number exists
     */
    public function exists(string $serialNumber): bool
    {
        return DB::table('product_serials')
            ->where('serial_number', $serialNumber)
            ->exists();
    }
}

