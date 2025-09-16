<?php

namespace App\Trait;

use Illuminate\Database\Eloquent\Builder;

trait HasActiveFlag
{

    protected string $activeFlagColumn = 'is_active';
    protected string $blockedFlagColumn = 'is_blocked';

    public function initializeHasActiveFlag(): void
    {
        $casts = $this->casts ?? [];
        $casts[$this->getActiveFlagColumn()]  = 'boolean';
        $casts[$this->getBlockedFlagColumn()] = 'boolean';
        $this->casts = $casts;
    }

    public function getActiveFlagColumn(): string
    {
        return property_exists($this, 'activeFlagColumn')
            ? $this->activeFlagColumn
            : 'is_active';
    }

    public function getBlockedFlagColumn(): string
    {
        return property_exists($this, 'blockedFlagColumn')
            ? $this->blockedFlagColumn
            : 'is_blocked';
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

    public function scopeBlocked(Builder $q): Builder
    {
        return $q->where($this->getBlockedFlagColumn(), true);
    }

    public function scopeUnblocked(Builder $q): Builder
    {
        return $q->where($this->getBlockedFlagColumn(), false);
    }

    public function activate(): bool
    {
        return $this->forceFill([$this->getActiveFlagColumn() => true])->save();
    }

    public function deactivate(): bool
    {
        return $this->forceFill([$this->getActiveFlagColumn() => false])->save();
    }

    public function block(): bool
    {
        return $this->forceFill([$this->getBlockedFlagColumn() => true])->save();
    }

    public function unblock(): bool
    {
        return $this->forceFill([$this->getBlockedFlagColumn() => false])->save();
    }

    public function toggleActive(?bool $value = null): bool
    {
        $col = $this->getActiveFlagColumn();
        $new = is_null($value) ? ! (bool) $this->{$col} : (bool) $value;
        return $this->forceFill([$col => $new])->save();
    }

    public function toggleBlocked(?bool $value = null): bool
    {
        return $this->toggleFlag($this->getBlockedFlagColumn(), $value);
    }

    public function toggleFlag(string $column, ?bool $value = null): bool
    {
        $new = is_null($value) ? ! (bool) $this->{$column} : (bool) $value;
        return $this->forceFill([$column => $new])->save();
    }
}
