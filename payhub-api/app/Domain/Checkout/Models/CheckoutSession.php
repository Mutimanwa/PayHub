<?php

namespace App\Domain\Checkout\Models;

use Illuminate\Database\Eloquent\Model;

class CheckoutSession extends Model
{
    protected $fillable = [
        'company_id',
        'payment_id',
        'token',
        'amount',
        'currency',
        'status',
        'expires_at',
    ];
}
