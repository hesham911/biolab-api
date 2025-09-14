<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Product extends Model
{
    protected $fillable=['name_en','name_ar','description_en','description_ar','price','is_active'];

    protected $casts=[
        'is_active'     => 'boolean',
        'price'         => 'decimal'
    ];
}
