<?php

declare(strict_types=1);

/**
 * Ligne d'écriture comptable en partie double.
 * Une ligne est soit un débit (debit_minor > 0, credit_minor = 0),
 * soit un crédit (credit_minor > 0, debit_minor = 0), en unités mineures.
 */

namespace App\Domain\Ledger\Models;

use App\Domain\Merchant\Models\Company;
use App\Domain\Wallet\Models\Wallet;
use App\Shared\Support\Money;
use App\Shared\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $uuid
 * @property int $company_id
 * @property string $transaction_uuid
 * @property int $account_id
 * @property int|null $wallet_id
 * @property int $debit_minor
 * @property int $credit_minor
 * @property string $currency
 * @property string $type
 * @property string $status
 * @property string|null $reference
 * @property string|null $description
 * @property string|null $source_type
 * @property string|null $source_id
 * @property array<string, mixed>|null $metadata
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class LedgerEntry extends Model
{
    use BelongsToCompany;

    protected $fillable = [
        'uuid',
        'company_id',
        'transaction_uuid',
        'account_id',
        'wallet_id',
        'debit_minor',
        'credit_minor',
        'currency',
        'type',
        'description',
        'reference',
        'source_type',
        'source_id',
        'status',
        'metadata',
    ];

    protected $casts = [
        'debit_minor' => 'integer',
        'credit_minor' => 'integer',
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
     * @return BelongsTo<LedgerAccount, $this>
     */
    public function account(): BelongsTo
    {
        return $this->belongsTo(LedgerAccount::class, 'account_id');
    }

    /**
     * @return BelongsTo<Wallet, $this>
     */
    public function wallet(): BelongsTo
    {
        return $this->belongsTo(Wallet::class);
    }

    public function isPosted(): bool
    {
        return $this->status === 'posted';
    }

    public function isDebit(): bool
    {
        return (int) $this->debit_minor > 0;
    }

    public function isCredit(): bool
    {
        return (int) $this->credit_minor > 0;
    }

    /**
     * Montant de la ligne en unités mineures (positif).
     */
    public function minorAmount(): int
    {
        return $this->isDebit() ? (int) $this->debit_minor : (int) $this->credit_minor;
    }

    public function amountMoney(): Money
    {
        return Money::ofMinor($this->minorAmount(), (string) $this->currency);
    }

    public function scopePosted($query)
    {
        return $query->where('status', 'posted');
    }

    public function scopeOfType($query, string $type)
    {
        return $query->where('type', $type);
    }

    public function scopeForTransaction($query, string $transactionUuid)
    {
        return $query->where('transaction_uuid', $transactionUuid);
    }
}
