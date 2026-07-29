<?php

namespace App\Domain\Ledger\Models;

use Illuminate\Database\Eloquent\Model;

class LedgerEntry extends Model
{
    protected $fillable = [
        'company_id',
        'wallet_id',
        'type',
        'amount',
        'description',
        'status',
    ];
}
