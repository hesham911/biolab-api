<?php

namespace App\Services\LegacyImport\Readers;

use Illuminate\Support\Facades\DB;

class SalesOrdersReader
{
    public function chunk(callable $cb, ?int $limit = null): void
    {
        $q = DB::connection('mysql_legacy')
            ->table('sales_orders')
            ->orderBy('id_order');

        if ($limit) {
            $q->limit($limit);
        }

        $q->chunk(1000, fn($rows) => $cb($rows->map(fn($r) => (array)$r)));
    }

    public function getAll(?int $limit = null): array
    {
        $q = DB::connection('mysql_legacy')
            ->table('sales_orders')
            ->orderBy('id_order');

        if ($limit) {
            $q->limit($limit);
        }

        return $q->get()->map(fn($r) => (array)$r)->toArray();
    }
}

