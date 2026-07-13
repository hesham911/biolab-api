<?php

namespace App\Services\LegacyImport\Readers;

use Illuminate\Support\Facades\DB;

class PostsReader
{
    public function chunk(callable $cb, ?int $limit = null): void
    {
        $q = DB::connection('mysql_legacy')
            ->table('post')
            ->orderBy('pst_id');

        if ($limit) {
            $q->limit($limit);
        }

        $q->chunk(1000, fn ($rows) => $cb($rows->map(fn ($r) => (array) $r)));
    }

    public function getStatusHistory(int $postId): array
    {
        return DB::connection('mysql_legacy')
            ->table('post_status_date')
            ->where('order_id', $postId)
            ->orderBy('date_status')
            ->get()
            ->map(fn ($r) => (array) $r)
            ->toArray();
    }

    public function getDocuments(int $postId): array
    {
        return DB::connection('mysql_legacy')
            ->table('post_doc')
            ->where('pst_no', $postId)
            ->get()
            ->map(fn ($r) => (array) $r)
            ->toArray();
    }

    public function getNotes(int $postId): array
    {
        return DB::connection('mysql_legacy')
            ->table('post_notes')
            ->where('nt_post', $postId)
            ->orderBy('nt_date')
            ->get()
            ->map(fn ($r) => (array) $r)
            ->toArray();
    }

    public function getTransfers(int $postId): array
    {
        return DB::connection('mysql_legacy')
            ->table('trans_user')
            ->where('pst_id', $postId)
            ->orderBy('cdate')
            ->get()
            ->map(fn ($r) => (array) $r)
            ->toArray();
    }

    public function getAchievementReport(int $postId): ?array
    {
        $report = DB::connection('mysql_legacy')
            ->table('achievement_report')
            ->where('pst_id', $postId)
            ->first();

        return $report ? (array) $report : null;
    }

    /**
     * All achievement_report rows for a post. Needed for material
     * re-derivation because a single post can hold multiple part rows.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getAchievementReportRows(int $postId): array
    {
        return DB::connection('mysql_legacy')
            ->table('achievement_report')
            ->where('pst_id', $postId)
            ->orderBy('id')
            ->get()
            ->map(fn ($r) => (array) $r)
            ->toArray();
    }
}
