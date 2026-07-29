<?php

namespace App\Domain\Payment\Models;

use App\Shared\Enums\PaymentStatus;
use App\Shared\Traits\HasUuid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Payment extends Model
{
    use HasUuid, SoftDeletes;

    protected $fillable = [
        'uuid',
        'company_id',
        'provider_id',
        'payment_method_id',
        'reference',
        'external_reference',
        'provider_transaction_id',
        'amount',
        'fee',
        'net_amount',
        'currency',
        'environment',
        'status',
        'customer_name',
        'customer_email',
        'customer_phone',
        'idempotency_key',
        'metadata',
        'expires_at',
        'redirect_url',
        'callback_url',
        'user_agent',
        'ip_address',
        'processing_time_ms',
        'paid_at',
    ];

    public function company()
    {
        return $this->belongsTo(\App\Domain\Merchant\Models\Company::class);
    }

    public function provider()
    {
        return $this->belongsTo(\App\Domain\Provider\Models\Provider::class);
    }
}
