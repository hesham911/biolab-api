<?php

namespace App\Models;

use App\Trait\HasActiveFlag;
use App\Trait\HasPhones;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Laravel\Sanctum\HasApiTokens;
use Illuminate\Notifications\Notifiable;
use Illuminate\Foundation\Auth\User as Authenticatable;

class Customer extends Authenticatable
{
    use HasApiTokens, Notifiable, SoftDeletes, HasActiveFlag,HasPhones;

    protected $fillable=[
        'name',
        'email',
        'password',
        'type',
        'organization_id',
        'email_verified_at',
        'is_active',
    ];

    protected $hidden = ['password','remember_token'];

    protected $casts = [
        'email_verified_at' => 'datetime',
        'is_active' => 'boolean',
        'password' => 'hashed', // Laravel 10+ هيهندل الهَش تلقائيًا
    ];

    public function branches(): BelongsToMany
    {
        return $this->belongsToMany(Branch::class,'branch_customer');
    }
}
