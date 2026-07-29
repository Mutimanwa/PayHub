<?php

namespace App\Domain\Payment\Models;

use Illuminate\Database\Eloquent\Model;

class PaymentMethod extends Model
{
    protected $fillable = ['company_id', 'name', 'code', 'type', 'is_active', 'config'];
}
