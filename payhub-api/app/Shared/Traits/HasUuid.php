<?php

/**
 * Trait pour gérer les UUIDs automatiquement
 */

namespace App\Shared\Traits;

use Illuminate\Support\Str;

trait HasUuid
{
    /**
     * Boot du trait pour générer automatiquement un UUID
     */
    public static function bootHasUuid(): void
    {
        static::creating(function ($model) {
            if (empty($model->uuid)) {
                $model->uuid = (string) Str::uuid();
            }
        });
    }

    /**
     * Trouve un modèle par son UUID
     */
    public static function findByUuid(string $uuid): ?self
    {
        return static::where('uuid', $uuid)->first();
    }

    /**
     * Trouve un modèle par son UUID ou lève une exception
     */
    public static function findByUuidOrFail(string $uuid): self
    {
        return static::where('uuid', $uuid)->firstOrFail();
    }
}
