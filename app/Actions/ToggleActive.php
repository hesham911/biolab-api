<?php

namespace App\Actions;

use Illuminate\Database\Eloquent\Model;

class ToggleActive
{

    public function toggle(Model $model, ?bool $value = null, ?string $column = null): bool
    {
        if (is_null($column)) {
            if (! method_exists($model, 'toggleActive')) {
                throw new \InvalidArgumentException(class_basename($model).' does not use HasActiveFlag.');
            }
            return $model->toggleActive($value);
        }

        // السماح فقط بالأعلام المّعتمدة
        $allowed = [];
        if (method_exists($model, 'getActiveFlagColumn'))  $allowed[] = $model->getActiveFlagColumn();
        if (method_exists($model, 'getBlockedFlagColumn')) $allowed[] = $model->getBlockedFlagColumn();

        if (! in_array($column, $allowed, true)) {
            throw new \InvalidArgumentException("Column [$column] is not allowed to be toggled.");
        }

        if (! method_exists($model, 'toggleFlag')) {
            throw new \InvalidArgumentException(class_basename($model).' missing toggleFlag.');
        }

        return $model->toggleFlag($column, $value);
    }

    /**
     * اضبط الحالة بقيمة محددة
     */
    public function set(Model $model, bool $value): bool
    {
        return $this->toggle($model, $value);
    }
}
