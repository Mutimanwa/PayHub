<?php

namespace App\Domain\Payment\Repositories;

use App\Domain\Payment\Models\Payment;

class PaymentRepository
{
    public function create(array $data): Payment
    {
        return Payment::create($data);
    }

    public function findById(int $id): ?Payment
    {
        return Payment::find($id);
    }

    public function findByReference(string $reference): ?Payment
    {
        return Payment::where('reference', $reference)->first();
    }
}
