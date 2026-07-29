<?php

namespace App\Domain\Wallet\Models;

use Illuminate\Database\Eloquent\Model;

class Wallet extends Model
{
    protected $fillable = [
        'company_id',
        'currency',
        'balance',
        'ledger_balance',
        'frozen_amount',
        'last_transaction_at',
        'status',
    ];
}
