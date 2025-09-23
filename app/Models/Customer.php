<?php

namespace App\Models;

use App\Trait\HasActiveFlag;
use App\Trait\HasPhones;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Laravel\Sanctum\HasApiTokens;
use Illuminate\Notifications\Notifiable;
use App\Trait\HasLoginMeta;
use Illuminate\Foundation\Auth\User as Authenticatable;

class Customer extends Authenticatable
{
    use HasApiTokens, Notifiable, SoftDeletes, HasActiveFlag,HasPhones, HasLoginMeta;

    public $role_label = 'عميل';

    protected $fillable=[
        'name',
        'username',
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

    public function loginUrl(): string
    {
        return config('app.customer_mobile');
    }
}
