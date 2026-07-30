<?php

/**
 * Service de comptabilité (Ledger)
 * Gère les écritures comptables
 */
namespace App\Domain\Ledger\Services;

use App\Domain\Ledger\Models\LedgerEntry;
use App\Domain\Merchant\Models\Company;
use App\Domain\Wallet\Models\Wallet;
use Illuminate\Support\Str;

class LedgerService
{
    /**
     * Crée une écriture comptable
     */
    public function createEntry(
        Company $company,
        Wallet $wallet,
        string $type,
        float $amount,
        string $description = null,
        string $reference = null,
        array $metadata = null
    ): LedgerEntry {
        return LedgerEntry::create([
            'company_id' => $company->id,
            'wallet_id' => $wallet->id,
            'type' => $type,
            'amount' => $amount,
            'description' => $description,
            'reference' => $reference ?? $this->generateReference(),
            'metadata' => $metadata,
            'status' => 'pending',
        ]);
    }

    /**
     * Génère une référence unique
     */
    private function generateReference(): string
    {
        return 'ledger_' . Str::upper(Str::random(8)) . '_' . time();
    }

    /**
     * Valide une écriture
     */
    public function postEntry(LedgerEntry $entry): void
    {
        if ($entry->isPosted()) {
            throw new \InvalidArgumentException('Cette écriture est déjà validée.');
        }

        $entry->post();
    }

    /**
     * Annule une écriture
     */
    public function voidEntry(LedgerEntry $entry): void
    {
        if ($entry->isPosted()) {
            throw new \InvalidArgumentException('Cette écriture est déjà validée et ne peut pas être annulée.');
        }

        $entry->void();
    }

    /**
     * Récupère les écritures d'une entreprise
     */
    public function getEntriesByCompany(int $companyId, int $perPage = 15)
    {
        return LedgerEntry::where('company_id', $companyId)
            ->orderBy('created_at', 'desc')
            ->paginate($perPage);
    }

    /**
     * Récupère les écritures d'un portefeuille
     */
    public function getEntriesByWallet(int $walletId, int $perPage = 15)
    {
        return LedgerEntry::where('wallet_id', $walletId)
            ->orderBy('created_at', 'desc')
            ->paginate($perPage);
    }

    /**
     * Récupère le solde comptable d'une entreprise
     */
    public function getLedgerBalance(Company $company): array
    {
        $entries = LedgerEntry::where('company_id', $company->id)
            ->posted()
            ->get();

        $balance = $entries->sum('amount');

        return [
            'balance' => $balance,
            'entries_count' => $entries->count(),
            'posted_entries' => $entries->where('status', 'posted')->count(),
            'pending_entries' => $entries->where('status', 'pending')->count(),
        ];
    }
}