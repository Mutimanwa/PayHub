<?php

namespace App\Domain\Notification\Models;

use Illuminate\Database\Eloquent\Model;

class Notification extends Model
{
    protected $fillable = [
        'company_id',
        'type',
        'message',
        'payload',
        'status',
    ];

    protected $casts = [
        'payload' => 'array',
    ];
}
