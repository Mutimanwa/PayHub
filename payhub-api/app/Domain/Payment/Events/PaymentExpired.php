<?php

declare(strict_types=1);

namespace App\Domain\Payment\Events;

use App\Domain\Payment\Models\Payment;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

final class PaymentExpired implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(
        public readonly int $paymentId,
        public readonly int $companyId,
        public readonly string $reason = 'Délai de paiement expiré',
    ) {}

    public static function fromPayment(Payment $payment, string $reason = 'Délai de paiement expiré'): self
    {
        return new self((int) $payment->id, (int) $payment->company_id, $reason);
    }
}
