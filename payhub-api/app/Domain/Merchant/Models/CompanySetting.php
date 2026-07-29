<?php

namespace App\Domain\Merchant\Models;

use Illuminate\Database\Eloquent\Model;

class CompanySetting extends Model
{
    protected $fillable = [
        'company_id',
        'timezone',
        'currency',
        'language',
        'webhook_url',
        'callback_url',
        'default_provider_id',
        'theme',
        'notifications_enabled',
    ];

    public function company()
    {
        return $this->belongsTo(Company::class);
    }
}
