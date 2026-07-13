<?php

namespace App\Services\LegacyImport;

class LegacyMaterialClassifier
{
    /** @var array<int,bool> */
    private array $materialIds;

    /** @var array<int,bool> */
    private array $notMaterialIds;

    public function __construct()
    {
        $this->materialIds = array_flip(config('legacy_materials.material_ids', []));
        $this->notMaterialIds = array_flip(config('legacy_materials.not_material_ids', []));
    }

    /**
     * Classify a single legacy achievement_report row into a canonical
     * material item, or null when the row is not a real spare part.
     *
     * @param  array<string,mixed>  $row
     * @return array{part_no: ?string, manufacturing_no: null, description: ?string, qty: int}|null
     */
    public function toMaterial(array $row): ?array
    {
        $id = (int) ($row['id'] ?? 0);

        if (isset($this->notMaterialIds[$id])) {
            return null;
        }

        $matNo = trim((string) ($row['matNO'] ?? ''));
        $description = trim((string) ($row['description'] ?? ''));
        $qtyRaw = $row['qty'] ?? 0;

        $isMaterial = isset($this->materialIds[$id])
            || $matNo !== ''
            || ($description !== '' && (float) $qtyRaw > 0);

        if (! $isMaterial) {
            return null;
        }

        return [
            'part_no' => $matNo !== '' ? $matNo : null,
            'manufacturing_no' => null,
            'description' => $description !== '' ? $description : null,
            'qty' => $this->normalizeQty($qtyRaw),
        ];
    }

    /**
     * Build a deduplicated canonical materials array from all achievement
     * rows that belong to the same legacy post (pst_id).
     *
     * @param  iterable<array<string,mixed>|object>  $rows
     * @return array<int, array{part_no: ?string, manufacturing_no: null, description: ?string, qty: int}>
     */
    public function materialsFromRows(iterable $rows): array
    {
        $materials = [];
        $seen = [];

        foreach ($rows as $row) {
            $material = $this->toMaterial((array) $row);

            if ($material === null) {
                continue;
            }

            $identity = $this->identity($material);

            if (isset($seen[$identity])) {
                continue;
            }

            $seen[$identity] = true;
            $materials[] = $material;
        }

        return $materials;
    }

    /**
     * Canonical quantity: positive integers preserved (non-integers rounded),
     * anything missing/zero/negative becomes 1 for a valid material.
     */
    private function normalizeQty(mixed $qty): int
    {
        $value = (float) $qty;

        return $value > 0 ? max(1, (int) round($value)) : 1;
    }

    /**
     * Normalised identity used to collapse identical duplicate submissions
     * without merging genuinely different parts.
     *
     * @param  array{part_no: ?string, manufacturing_no: null, description: ?string, qty: int}  $material
     */
    private function identity(array $material): string
    {
        return implode('|', [
            mb_strtolower(trim((string) $material['part_no'])),
            mb_strtolower(trim((string) $material['manufacturing_no'])),
            mb_strtolower(preg_replace('/\s+/', ' ', (string) $material['description'])),
            (int) $material['qty'],
        ]);
    }
}
