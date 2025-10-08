<?php

namespace App\Policies;

use App\Models\Slider;
use App\Models\User;
use Illuminate\Auth\Access\HandlesAuthorization;

class SliderPolicy
{
    use HandlesAuthorization;

    /**
     * Determine whether the user can view any sliders.
     */
    public function viewAny(User $user): bool
    {
        return $user->hasAnyRole(['super-admin', 'super_admin', 'branch-admin', 'branch_admin']);
    }

    /**
     * Determine whether the user can view the slider.
     */
    public function view(User $user, Slider $slider): bool
    {
        return $user->hasAnyRole(['super-admin', 'super_admin', 'branch-admin', 'branch_admin']);
    }

    /**
     * Determine whether the user can create sliders.
     */
    public function create(User $user): bool
    {
        return $user->hasAnyRole(['super-admin', 'super_admin', 'branch-admin', 'branch_admin']);
    }

    /**
     * Determine whether the user can update the slider.
     */
    public function update(User $user, Slider $slider): bool
    {
        return $user->hasAnyRole(['super-admin', 'super_admin', 'branch-admin', 'branch_admin']);
    }

    /**
     * Determine whether the user can delete the slider.
     */
    public function delete(User $user, Slider $slider): bool
    {
        return $user->hasRole('super-admin') || $user->hasRole('super_admin');
    }
}
