<?php

namespace App\Shared\Traits;

trait HasStatus
{
    public function isActive(): bool
    {
        return $this->status === 'active';
    }
}
