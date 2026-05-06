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
            $result = $model->toggleActive($value);
        } else {
            // السماح فقط بالأعلام المّعتمدة
            $allowed = [];
            if (method_exists($model, 'getActiveFlagColumn')) {
                $allowed[] = $model->getActiveFlagColumn();
            }
            if (method_exists($model, 'getBlockedFlagColumn')) {
                $allowed[] = $model->getBlockedFlagColumn();
            }

            if (! in_array($column, $allowed, true)) {
                throw new \InvalidArgumentException("Column [$column] is not allowed to be toggled.");
            }

            if (! method_exists($model, 'toggleFlag')) {
                throw new \InvalidArgumentException(class_basename($model).' missing toggleFlag.');
            }

            $result = $model->toggleFlag($column, $value);
        }

        // إذا تم تعطيل الحساب، احذف التوكنات لإنهاء الجلسات النشطة
        $activeColumn = method_exists($model, 'getActiveFlagColumn')
            ? $model->getActiveFlagColumn()
            : 'is_active';

        if ($result && ($column === null || $column === $activeColumn) && ! $model->{$activeColumn}) {
            $this->revokeTokens($model);
        }

        return $result;
    }

    /**
     * اضبط الحالة بقيمة محددة
     */
    public function set(Model $model, bool $value): bool
    {
        return $this->toggle($model, $value);
    }

    private function revokeTokens(Model $model): void
    {
        // User أو Employee لديهم tokens() مباشرة
        if (method_exists($model, 'tokens')) {
            $model->tokens()->delete();

            return;
        }

        // employable (Engineer, Customer, etc.) → ابحث عن Employee المرتبط
        \App\Models\Employee::query()
            ->where('employable_type', get_class($model))
            ->where('employable_id', $model->id)
            ->first()
            ?->tokens()
            ->delete();
    }
}
