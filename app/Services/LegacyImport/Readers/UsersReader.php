<?php

namespace App\Services\LegacyImport\Readers;

use Illuminate\Support\Facades\DB;

class UsersReader
{
    public function chunk(callable $cb, ?int $limit = null): void
    {
        $q = DB::connection('mysql_legacy')
            ->table('users')
            ->join('jobs', 'users.usr_job', '=', 'jobs.job_id')
            ->select([
                'users.usr_id',
                'users.usr_name',
                'users.usr_phone',
                'users.usr_pass',
                'users.usr_branch',
                'users.status',
                'jobs.job_name_en',
            ])
            ->orderBy('users.usr_id');

        if ($limit) {
            $q->limit($limit);
        }

        $q->chunk(1000, fn($rows) => $cb($rows->map(fn($r) => (array)$r)));
    }

    public function getByJobType(string $jobType, ?int $limit = null): array
    {
        $q = DB::connection('mysql_legacy')
            ->table('users')
            ->join('jobs', 'users.usr_job', '=', 'jobs.job_id')
            ->where('jobs.job_name_en', $jobType)
            ->select([
                'users.usr_id',
                'users.usr_name',
                'users.usr_phone',
                'users.usr_pass',
                'users.usr_branch',
                'users.status',
                'jobs.job_name_en',
            ])
            ->orderBy('users.usr_id');

        if ($limit) {
            $q->limit($limit);
        }

        return $q->get()->map(fn($r) => (array)$r)->toArray();
    }
}
