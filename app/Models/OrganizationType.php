<?php

namespace App\Models;

use App\Trait\HasActiveFlag;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class OrganizationType extends Model
{
    use HasActiveFlag;
   protected $fillable=['name_en','name_ar','code','role_scope','is_active'];

   protected $casts= [
           'is_active' => 'boolean'
       ];

   public function organizations(): HasMany
   {
      return $this->hasMany(Organization::class,'organization_id');
   }

    public function scopeActive($q){ return $q->where('is_active', true); }

    public function scopeForRole($q, string $role){
        return $q->where('role_scope', $role);
    }
}
