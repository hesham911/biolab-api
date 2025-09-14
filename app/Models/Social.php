<?php

namespace App\Models;

use App\Trait\HasActiveFlag;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class Social extends Model
{
    use SoftDeletes, HasActiveFlag;

    protected $fillable=['value','type','is_active'];

    protected $casts=[
        'is_active' => 'boolean'
    ];
    public function socialable(): MorphTo
    {
        return $this->morphTo();
    }
}
