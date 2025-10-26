<?php

namespace App\Services\LegacyImport\Readers;

use Illuminate\Support\Facades\DB;

class TypeAchievementReader
{
    /**
     * Chunk through type_achievement rows from legacy DB
     */
    public function chunk(callable $callback, ?int $limit = null): void
    {
        $query = DB::connection('mysql_legacy')
            ->table('type_achievement')
            ->orderBy('type_id');

        if ($limit) {
            $query->limit($limit);
        }

        $query->chunk(1000, function ($rows) use ($callback) {
            $callback($rows->map(fn($row) => (array)$row));
        });
    }
}

