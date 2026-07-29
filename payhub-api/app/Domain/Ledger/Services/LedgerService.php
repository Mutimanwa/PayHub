<?php

namespace App\Domain\Ledger\Services;

use App\Domain\Ledger\Models\LedgerEntry;

class LedgerService
{
    public function createEntry(array $data): LedgerEntry
    {
        return LedgerEntry::create($data);
    }

    public function listEntries(int $companyId)
    {
        return LedgerEntry::query()->where('company_id', $companyId)->get();
    }
}
