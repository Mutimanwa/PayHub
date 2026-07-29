<?php

namespace App\Domain\Developer\Models;

use Illuminate\Database\Eloquent\Model;

class DeveloperApp extends Model
{
    protected $fillable = [
        'company_id',
        'name',
        'callback_url',
        'status',
    ];
}
