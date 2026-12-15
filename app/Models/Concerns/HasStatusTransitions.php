<?php

namespace App\Models\Concerns;

use RuntimeException;

/** Status changes only along the model's TRANSITIONS map. */
trait HasStatusTransitions
{
    public function canTransitionTo(string $status): bool
    {
        return in_array($status, static::TRANSITIONS[$this->status] ?? [], true);
    }

    /** Coloured badge from the model's STATUS_LABELS map. */
    public function getStatusBadgeAttribute(): string
    {
        $labels = defined('static::STATUS_LABELS') ? static::STATUS_LABELS : [];
        [$label, $color] = $labels[$this->status] ?? [ucfirst(str_replace('_', ' ', (string) $this->status)), 'secondary'];
        $textDark = $color === 'warning' ? ' text-dark' : '';

        return '<span class="badge badge-' . $color . $textDark . ' px-2 py-1">' . e($label) . '</span>';
    }

    public function transitionTo(string $status, array $attributes = []): void
    {
        if (! $this->canTransitionTo($status)) {
            throw new RuntimeException(
                class_basename($this) . " cannot move from '{$this->status}' to '{$status}'."
            );
        }

        $this->fill($attributes + ['status' => $status])->save();
    }
}
