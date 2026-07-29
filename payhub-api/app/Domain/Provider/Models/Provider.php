<?php

namespace App\Domain\Provider\Models;

use App\Shared\Enums\ProviderType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Provider extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'name',
        'slug',
        'type',
        'supports_refund',
        'supports_webhook',
        'supports_recurring',
        'config_schema',
        'logo_url',
        'docs_url',
        'support_email',
        'priority',
        'status',
    ];

    public function payments()
    {
        return $this->hasMany(\App\Domain\Payment\Models\Payment::class);
    }
}
