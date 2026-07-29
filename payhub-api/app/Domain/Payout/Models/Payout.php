<?php

namespace App\Domain\Payout\Models;

use Illuminate\Database\Eloquent\Model;

class Payout extends Model
{
    protected $fillable = [
        'company_id',
        'reference',
        'amount',
        'currency',
        'status',
        'provider_payout_id',
    ];
}
