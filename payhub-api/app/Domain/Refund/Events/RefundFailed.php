<?php

declare(strict_types=1);

namespace App\Domain\Refund\Events;

use App\Domain\Payment\Models\Payment;
use App\Domain\Refund\Models\Refund;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

final class RefundFailed implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(
        public readonly int $refundId,
        public readonly int $paymentId,
        public readonly int $companyId,
        public readonly string $reason,
    ) {}

    public static function fromRefund(Refund $refund, Payment $payment, string $reason): self
    {
        return new self((int) $refund->id, (int) $payment->id, (int) $payment->company_id, $reason);
    }
}
