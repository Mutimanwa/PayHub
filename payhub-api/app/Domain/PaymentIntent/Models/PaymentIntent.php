<?php

namespace App\Domain\PaymentIntent\Models;

use Illuminate\Database\Eloquent\Model;

class PaymentIntent extends Model
{
    protected $fillable = [
        'company_id',
        'payment_id',
        'provider_intent_id',
        'amount',
        'currency',
        'status',
    ];
}
