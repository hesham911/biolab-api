<?php

namespace App\Actions;

use Illuminate\Database\Eloquent\Model;

class ToggleActive
{

    public function toggle(Model $model, ?bool $value = null): bool
    {
        if (! method_exists($model, 'toggleActive')) {
            throw new \InvalidArgumentException(class_basename($model).' does not use HasActiveFlag.');
        }

        return $model->toggleActive($value);
    }

    /**
     * اضبط الحالة بقيمة محددة
     */
    public function set(Model $model, bool $value): bool
    {
        return $this->toggle($model, $value);
    }
}
