<?php

namespace App\Domain\Provider\Models;

use Illuminate\Database\Eloquent\Model;

class CompanyProvider extends Model
{
    protected $fillable = [
        'company_id',
        'provider_id',
        'credentials',
        'mode',
        'status',
        'priority',
        'is_default',
        'fallback_priority',
        'last_health_check',
        'health_status',
    ];
}
