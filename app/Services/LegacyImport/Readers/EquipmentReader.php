<?php

namespace App\Services\LegacyImport\Readers;

use Illuminate\Support\Facades\DB;

class EquipmentReader
{
    /**
     * Chunk through equipment rows from legacy DB
     */
    public function chunk(callable $callback, ?int $limit = null): void
    {
        $query = DB::connection('mysql_legacy')
            ->table('equipment')
            ->orderBy('eqp_id');

        if ($limit) {
            $query->limit($limit);
        }

        $query->chunk(1000, function ($rows) use ($callback) {
            $callback($rows->map(fn($row) => (array)$row));
        });
    }

    /**
     * Get all equipment with their serial numbers from cstm_equipment
     */
    public function getAllWithSerials(): array
    {
        $equipment = DB::connection('mysql_legacy')
            ->table('equipment as e')
            ->leftJoin('cstm_equipment as ce', 'e.eqp_id', '=', 'ce.eqp_id')
            ->select([
                'e.eqp_id',
                'e.eqp_name',
                'e.eqp_model',
                'e.eqp_serial',
                'e.eqp_mnfctr',
                'e.eqp_details',
                'e.eqp_price',
                'e.eqp_group',
                'ce.eqp_serial as cstm_serial',
                'ce.cstm_id'
            ])
            ->get()
            ->map(fn($row) => (array)$row)
            ->toArray();

        return $equipment;
    }
}

