<?php

namespace App\Domain\Fraud\Models;

use App\Shared\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

class FraudCheck extends Model
{
    use BelongsToCompany;

    protected $fillable = [
        'company_id',
        'payment_id',
        'risk_score',
        'status',
        'reason',
    ];
}
