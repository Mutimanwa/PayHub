<?php

namespace App\Domain\Refund\Models;

use Illuminate\Database\Eloquent\Model;

class Refund extends Model
{
    protected $fillable = [
        'payment_id',
        'reference',
        'amount',
        'reason',
        'status',
        'provider_refund_id',
    ];
}
