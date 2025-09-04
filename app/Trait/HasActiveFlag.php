<?php

namespace App\Trait;

use Illuminate\Database\Eloquent\Builder;

trait HasActiveFlag
{

    protected string $activeFlagColumn = 'is_active';


    public function initializeHasActiveFlag(): void
    {

        $casts = $this->casts ?? [];
        $casts[$this->getActiveFlagColumn()] = 'boolean';
        $this->casts = $casts;
    }

    public function getActiveFlagColumn(): string
    {
        return property_exists($this, 'activeFlagColumn')
            ? $this->activeFlagColumn
            : 'is_active';
    }

    // Scopes
    public function scopeActive(Builder $q): Builder
    {
        return $q->where($this->getActiveFlagColumn(), true);
    }

    public function scopeInactive(Builder $q): Builder
    {
        return $q->where($this->getActiveFlagColumn(), false);
    }


    public function activate(): bool
    {
        return $this->forceFill([$this->getActiveFlagColumn() => true])->save();
    }

    public function deactivate(): bool
    {
        return $this->forceFill([$this->getActiveFlagColumn() => false])->save();
    }

    public function toggleActive(?bool $value = null): bool
    {
        $col = $this->getActiveFlagColumn();
        $new = is_null($value) ? ! (bool) $this->{$col} : (bool) $value;
        return $this->forceFill([$col => $new])->save();
    }
}
