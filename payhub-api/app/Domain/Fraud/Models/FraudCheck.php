<?php

namespace App\Domain\Fraud\Models;

use Illuminate\Database\Eloquent\Model;

class FraudCheck extends Model
{
    protected $fillable = [
        'company_id',
        'payment_id',
        'risk_score',
        'status',
        'reason',
    ];
}
