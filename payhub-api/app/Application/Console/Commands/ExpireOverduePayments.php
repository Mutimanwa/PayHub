<?php

declare(strict_types=1);

namespace App\Application\Console\Commands;

use App\Domain\Checkout\Models\CheckoutSession;
use App\Domain\Merchant\Models\Company;
use App\Domain\Payment\Models\Payment;
use App\Domain\Payment\Services\PaymentEngineService;
use App\Domain\PaymentIntent\Models\PaymentIntent;
use App\Shared\Enums\PaymentStatus;
use App\Shared\Tenancy\TenantContext;
use Illuminate\Console\Command;
use Throwable;

/**
 * Expire les paiements non initiés (`created` / `pending` / `validating`) dont `expires_at`
 * est dépassé (avec délai de grâce), ainsi que les sessions de checkout et PaymentIntents échus.
 *
 * Les paiements `processing` ne sont JAMAIS expirés aveuglément ici : ils passent par
 * `payhub:reconcile-payments` (`fetchStatus`) qui tranche selon l'état réel du PSP.
 */
class ExpireOverduePayments extends Command
{
    protected $signature = 'payhub:expire-payments
        {--grace=5 : Délai de grâce en minutes après expires_at}
        {--limit=200 : Nombre maximum d\'éléments par passe}';

    protected $description = 'Expire les paiements en attente, sessions de checkout et intentions de paiement échus';

    public function handle(PaymentEngineService $engine, TenantContext $tenantContext): int
    {
        $grace = max(0, (int) $this->option('grace'));
        $limit = min(2_000, max(1, (int) $this->option('limit')));
        $cutoff = now()->subMinutes($grace);

        $payments = Payment::withoutTenancy()
            ->whereIn('status', [
                PaymentStatus::CREATED->value,
                PaymentStatus::PENDING->value,
                PaymentStatus::VALIDATING->value,
            ])
            ->whereNotNull('expires_at')
            ->where('expires_at', '<=', $cutoff)
            ->orderBy('expires_at')
            ->limit($limit)
            ->get();

        $expiredPayments = 0;
        foreach ($payments as $payment) {
            $this->forPaymentCompany($payment, $tenantContext, function () use ($engine, $payment, &$expiredPayments): void {
                $updated = $engine->expirePayment($payment, 'Délai de paiement dépassé (expiration planifiée)');
                if ($updated->status === PaymentStatus::EXPIRED) {
                    $expiredPayments++;
                }
            });
        }

        $sessions = CheckoutSession::withoutTenancy()
            ->whereIn('status', ['created', 'pending'])
            ->whereNotNull('expires_at')
            ->where('expires_at', '<=', now())
            ->orderBy('expires_at')
            ->limit($limit)
            ->get();

        $expiredSessions = 0;
        foreach ($sessions as $session) {
            $session->markAsExpired();
            $expiredSessions++;

            if ($session->payment_id !== null) {
                $linked = Payment::withoutTenancy()->find((int) $session->payment_id);
                if ($linked !== null && in_array($linked->status, [PaymentStatus::CREATED, PaymentStatus::PENDING], true)) {
                    $this->forPaymentCompany($linked, $tenantContext, function () use ($engine, $linked): void {
                        $engine->expirePayment($linked, 'Session de checkout expirée');
                    });
                }
            }
        }

        $intents = PaymentIntent::withoutTenancy()
            ->whereIn('status', ['created', 'pending'])
            ->whereNotNull('expires_at')
            ->where('expires_at', '<=', now())
            ->orderBy('expires_at')
            ->limit($limit)
            ->get();

        $expiredIntents = 0;
        foreach ($intents as $intent) {
            try {
                $intent->markAsExpired();
                $expiredIntents++;
            } catch (Throwable) {
                // Déjà dans un état final concurrent : ignoré.
            }
        }

        $this->info(sprintf(
            'Expiration terminée : %d paiement(s), %d session(s) checkout, %d intention(s).',
            $expiredPayments,
            $expiredSessions,
            $expiredIntents,
        ));

        return self::SUCCESS;
    }

    private function forPaymentCompany(Payment $payment, TenantContext $tenantContext, callable $work): void
    {
        $company = Company::withoutTenancy()->find((int) $payment->company_id);
        if ($company === null) {
            return;
        }

        try {
            $tenantContext->runForCompany($company, $work);
        } catch (Throwable $e) {
            $this->warn("Paiement {$payment->reference} : {$e->getMessage()}");
        } finally {
            $tenantContext->clear();
        }
    }
}
