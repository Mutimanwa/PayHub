<?php

declare(strict_types=1);

namespace App\Domain\Ledger\Models;

use App\Domain\Merchant\Models\Company;
use App\Shared\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Compte du plan comptable en partie double.
 *
 * @property int $id
 * @property int $company_id
 * @property string $code
 * @property string $name
 * @property string $type
 * @property string $normal_balance
 * @property string $currency
 */
class LedgerAccount extends Model
{
    use BelongsToCompany;

    public const TYPE_ASSET = 'asset';

    public const TYPE_LIABILITY = 'liability';

    public const TYPE_REVENUE = 'revenue';

    public const TYPE_EXPENSE = 'expense';

    public const TYPE_EQUITY = 'equity';

    public const DEBIT = 'debit';

    public const CREDIT = 'credit';

    protected $fillable = [
        'company_id',
        'code',
        'name',
        'type',
        'normal_balance',
        'currency',
        'metadata',
    ];

    protected $casts = [
        'metadata' => 'array',
    ];

    /**
     * @return BelongsTo<Company, $this>
     */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /**
     * @return HasMany<LedgerEntry, $this>
     */
    public function entries(): HasMany
    {
        return $this->hasMany(LedgerEntry::class, 'account_id');
    }

    /**
     * Solde signé dans le sens naturel du compte à partir des totaux débit/crédit.
     */
    public function signedBalance(int $totalDebit, int $totalCredit): int
    {
        return $this->normal_balance === self::DEBIT
            ? $totalDebit - $totalCredit
            : $totalCredit - $totalDebit;
    }
}
