<?php

/**
 * Modèle de métrologie des requêtes API (sans corps de requête ni secrets)
 */

namespace App\Domain\Monitoring\Models;

use App\Domain\Identity\Models\ApiKey;
use App\Domain\Merchant\Models\Company;
use App\Shared\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ApiRequest extends Model
{
    use BelongsToCompany;

    protected $table = 'api_requests';

    public $timestamps = false;

    protected $fillable = [
        'company_id',
        'api_key_id',
        'method',
        'endpoint',
        'ip_address',
        'response_code',
        'duration_ms',
        'created_at',
    ];

    protected $casts = [
        'response_code' => 'integer',
        'duration_ms' => 'integer',
        'created_at' => 'datetime',
    ];

    /**
     * @return BelongsTo<Company, $this>
     */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /**
     * @return BelongsTo<ApiKey, $this>
     */
    public function apiKey(): BelongsTo
    {
        return $this->belongsTo(ApiKey::class);
    }

    public function tenancyAutoFillCompanyId(): bool
    {
        return false;
    }

    public function tenancyStrictOnCreate(): bool
    {
        return false;
    }
}
