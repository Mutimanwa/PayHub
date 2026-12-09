<?php

declare(strict_types=1);

namespace App\Domain\Merchant\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

final class CompanySuspended implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(
        public readonly int $companyId,
        public readonly ?string $reason = null,
    ) {}
}
