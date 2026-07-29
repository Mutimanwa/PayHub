<?php

namespace App\Domain\Payment\Services;

use App\Domain\Payment\Models\Payment;
use App\Domain\Payment\Repositories\PaymentRepository;
use App\Shared\Enums\PaymentStatus;
use Illuminate\Support\Str;

class PaymentEngineService
{
    public function __construct(private readonly PaymentRepository $paymentRepository)
    {
    }

    public function createPayment(array $data): Payment
    {
        $data['uuid'] = $data['uuid'] ?? (string) Str::uuid();
        $data['reference'] = $data['reference'] ?? 'pay_' . Str::random(8);
        $data['status'] = $data['status'] ?? PaymentStatus::CREATED->value;

        return $this->paymentRepository->create($data);
    }

    public function getPayment(int $id): ?Payment
    {
        return $this->paymentRepository->findById($id);
    }
}
