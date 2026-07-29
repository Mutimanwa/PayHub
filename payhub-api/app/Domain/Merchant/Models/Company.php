<?php

namespace App\Domain\Merchant\Models;

use App\Domain\Identity\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Company extends Model
{
    use SoftDeletes;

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
}
