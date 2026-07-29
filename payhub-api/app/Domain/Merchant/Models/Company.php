<?php

namespace App\Domain\Merchant\Models;

use App\Domain\Identity\Models\User;
use App\Shared\Traits\HasStatus;
use App\Shared\Traits\HasUuid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Company extends Model
{
    use HasStatus, HasUuid, SoftDeletes;

    protected $fillable = [
        'uuid',
        'name',
        'email',
        'phone',
        'country',
        'website',
        'logo',
        'default_currency',
        'timezone',
        'tax_number',
        'address',
        'city',
        'postal_code',
        'status',
    ];

    public function users()
    {
        return $this->hasMany(User::class);
    }

    public function settings()
    {
        return $this->hasOne(CompanySetting::class);
    }

    public function payments()
    {
        return $this->hasMany(\App\Domain\Payment\Models\Payment::class);
    }
}
