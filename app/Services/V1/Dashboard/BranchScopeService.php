<?php

namespace App\Services\V1\Dashboard;

use App\Enum\AdminTypesEnum;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

class BranchScopeService
{
    public static function applyBranchScope(Builder $query, User $user, string $branchColumn = 'branch_id'): Builder
    {
        if ($user->type === AdminTypesEnum::BranchADMIN->value && $user->current_branch_id) {
            return $query->where($branchColumn, $user->current_branch_id);
        }

        return $query;
    }

    public static function shouldFilterByBranch(User $user): bool
    {
        return $user->type === AdminTypesEnum::BranchADMIN->value && ! empty($user->current_branch_id);
    }

    public static function getCurrentBranchId(User $user): ?int
    {
        return self::shouldFilterByBranch($user) ? $user->current_branch_id : null;
    }
}
