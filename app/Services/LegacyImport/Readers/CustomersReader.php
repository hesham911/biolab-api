<?php

namespace App\Services\LegacyImport\Readers;
use Illuminate\Support\Facades\DB;

class CustomersReader {
    public function chunk(callable $cb, ?int $limit=null): void {
        $q = DB::connection('mysql_legacy')->table('customers')->orderBy('cstm_id');
        if ($limit) $q->limit($limit);
        $q->chunk(1000, fn($rows) => $cb($rows->map(fn($r)=>(array)$r)));
    }
}