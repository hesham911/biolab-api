<?php

namespace App\Services\LegacyImport\Transformers;

class EquipmentTransformer
{
    /**
     * Manufacturer normalization map
     */
    protected array $manufacturerMap = [
        'Roche Diagnostic' => ['Roche', 'ROCH DIAGNOSTIC', 'Roche Diagnostic', 'roche diagnostic'],
        'Nihon Kohden' => ['Nihon Khoden', 'Nihon Kohden', 'nihon kohden', 'nihon khoden'],
        'Biolight' => ['Bio light', 'BIOLIGHT', 'Biolight', 'biolight'],
    ];

    /**
     * Transform equipment row to product payload
     */
    public function toProductPayload(array $row): array
    {
        $name = trim($row['eqp_name'] ?? '');
        $manufacturer = trim($row['eqp_mnfctr'] ?? '');
        $model = trim($row['eqp_model'] ?? '');
        $details = trim($row['eqp_details'] ?? '');
        $price = (float)($row['eqp_price'] ?? 0);

        // Normalize manufacturer
        $manufacturer = $this->normalizeManufacturer($manufacturer);

        // Normalize product name
        $name = $this->normalizeProductName($name);

        return [
            'name_en' => $name,
            'name_ar' => $name, // Assuming same for now
            'manufacturer' => $manufacturer,
            'model' => $model,
            'description_en' => $details,
            'description_ar' => $details,
            'price' => $price,
            'is_active' => true,
        ];
    }

    /**
     * Normalize manufacturer name
     */
    protected function normalizeManufacturer(string $manufacturer): string
    {
        if (empty($manufacturer)) {
            return '';
        }

        foreach ($this->manufacturerMap as $normalized => $variants) {
            foreach ($variants as $variant) {
                if (strcasecmp($manufacturer, $variant) === 0) {
                    return $normalized;
                }
            }
        }

        // Return original if no match found
        return $manufacturer;
    }

    /**
     * Normalize product name
     */
    protected function normalizeProductName(string $name): string
    {
        if (empty($name)) {
            return '';
        }

        // Remove numbers in parentheses: "(1)", "(2)", etc.
        $cleaned = preg_replace('/\s*\(\d+\)\s*/', ' ', $name);
        
        // Remove trailing single digits after specific words (System1, System2, Sys1, Sys2)
        // But keep model numbers (C111, MEK-6510, etc.)
        $cleaned = preg_replace('/(System|Sys)(\d{1})(?!\d)/', '$1', $cleaned);
        
        // Fix common typos
        $cleaned = str_replace('Sysyem', 'System', $cleaned);
        
        // Normalize whitespace
        $cleaned = preg_replace('/\s+/', ' ', $cleaned);
        
        return trim($cleaned);
    }

    /**
     * Generate unique key for product deduplication
     * Based on: manufacturer + model + name_en (normalized, lowercase)
     */
    public function getProductUniqueKey(array $payload): string
    {
        $parts = [
            strtolower(trim($payload['manufacturer'] ?? '')),
            strtolower(trim($payload['model'] ?? '')),
            strtolower(trim($payload['name_en'] ?? '')),
        ];

        return implode('|', $parts);
    }

    /**
     * Transform equipment serial to product_serial payload
     */
    public function toProductSerialPayload(string $serial, int $productId): array
    {
        return [
            'product_id' => $productId,
            'serial_number' => trim($serial),
            'status' => 'available',
            'warranty_start_at' => null,
            'warranty_end_at' => null,
            'is_blocked' => false,
        ];
    }

    /**
     * Extract serial numbers from equipment row
     * Returns array of unique serial numbers
     */
    public function extractSerials(array $row): array
    {
        $serials = [];

        // Main serial from equipment table
        if (!empty($row['eqp_serial'])) {
            $mainSerial = trim($row['eqp_serial']);
            if ($mainSerial) {
                $serials[] = $mainSerial;
            }
        }

        // Serial from cstm_equipment if different
        if (!empty($row['cstm_serial'])) {
            $cstmSerial = trim($row['cstm_serial']);
            if ($cstmSerial && !in_array($cstmSerial, $serials)) {
                $serials[] = $cstmSerial;
            }
        }

        return array_unique($serials);
    }
}

