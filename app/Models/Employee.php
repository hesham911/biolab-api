<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;

class Employee extends Authenticatable
{
    use HasApiTokens;
    use Notifiable;
    use SoftDeletes;
    use HasRoles;

    protected $fillable = [
        'name', 'username', 'email', 'password', 'type',
        'employable_type', 'employable_id', 'is_active'
    ];

    protected $hidden = ['password', 'remember_token'];

    protected $casts = [
        'password' => 'hashed',
        'is_active' => 'boolean',
        'email_verified_at' => 'datetime',
    ];

    public function employable(): MorphTo
    {
        return $this->morphTo();
    }

    public function isCustomer(): bool   { return $this->employable_type === Customer::class; }
    public function isEngineer(): bool   { return $this->employable_type === Engineer::class; }
    public function isSeller(): bool     { return $this->employable_type === Seller::class; }
    public function isStocker(): bool    { return $this->employable_type === Stocker::class; }
    public function isExhibition(): bool { return $this->employable_type === Exhibition::class; }
    public function isDelivery(): bool { return $this->employable_type === Delivery::class; }

    public function defaultAbilities(): array
    {
        // أو اعتمد على عمود type لو عندك enum
        if ($this->isCustomer())   return ['customer'];
        if ($this->isEngineer())   return ['engineer'];
        if ($this->isSeller())     return ['seller'];
        if ($this->isStocker())    return ['stocker'];
        if ($this->isExhibition()) return ['exhibition'];
        if ($this->isDelivery())   return ['delivery'];
        return ['user']; // fallback
    }

    public function loginEmail(): ?string
    {
        return $this->email ? mb_strtolower(trim($this->email)) : null;
    }

    protected static function booted(): void
    {
        static::creating(function (self $employee) {
            if (!$employee->type && $employee->employable_type) {
                $employee->type = match ($employee->employable_type) {
                    Customer::class   => 'customer',
                    Engineer::class   => 'engineer',
                    Seller::class     => 'seller',
                    Stocker::class    => 'stocker',
                    Delivery::class   => 'delivery',
                    Exhibition::class => 'exhibition',
                    default => 'employee',
                };
            }
        });


        static::updating(function (self $employee) {
            if ($employee->isDirty('employable_type')) {
                $employee->type = match ($employee->employable_type) {
                    Customer::class   => 'customer',
                    Engineer::class   => 'engineer',
                    Seller::class     => 'seller',
                    Stocker::class    => 'stocker',
                    Delivery::class   => 'delivery',
                    Exhibition::class => 'exhibition',
                    default => 'employee',
                };
            }
        });
    }
}
