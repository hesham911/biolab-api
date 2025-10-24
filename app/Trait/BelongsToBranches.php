<?php

namespace App\Trait;

use App\Models\Branch;
use Illuminate\Database\Eloquent\Relations\MorphToMany;

trait BelongsToBranches
{
    public function branches(): MorphToMany
    {
        return $this->morphToMany(Branch::class, 'branchable', 'branchables')
            ->withTimestamps()->withPivot('assigned_by','assigned_at','is_available');
    }
}