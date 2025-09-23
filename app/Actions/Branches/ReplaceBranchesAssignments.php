<?php

namespace App\Actions\Branches;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
class ReplaceBranchesAssignments
{
    /**
     * @param Model $branchable موديل عنده علاقة branches()
     * @param array<int|array{id:int}> $branchesIdsOrRows يقبل [1,3] أو [{id:1},{id:3}]
     */
    public function __invoke(Model $branchable, array $branchesIdsOrRows): void
    {
        if (! method_exists($branchable, 'branches')) return;

        // جهّز IDs فقط (يدعم [1,3] أو [{id:1},{id:3}])
        $ids = collect($branchesIdsOrRows)
            ->map(fn ($row) => is_array($row) ? (int)($row['id'] ?? 0) : (int)$row)
            ->filter()->unique()->values();

        // payload للـ pivot
        $payload = $ids->mapWithKeys(fn ($id) => [
            $id => [
                'assigned_by' => auth()->id(),
                'assigned_at' => now(),
            ]
        ])->all();

        DB::transaction(function () use ($branchable, $payload) {
            $branchable->branches()->detach();          // امسح القديم
            if (!empty($payload)) {
                $branchable->branches()->attach($payload); // أضف الجديد
            }
        });
    }
}