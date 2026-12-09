<?php

declare(strict_types=1);

namespace App\Domain\Webhook\Listeners;

use App\Application\Http\Resources\PaymentResource;
use App\Domain\Merchant\Models\Company;
use App\Domain\Payment\Events\PaymentCreated;
use App\Domain\Payment\Events\PaymentExpired;
use App\Domain\Payment\Events\PaymentFailed;
use App\Domain\Payment\Events\PaymentSucceeded;
use App\Domain\Payment\Models\Payment;
use App\Domain\Refund\Events\RefundFailed;
use App\Domain\Refund\Events\RefundSucceeded;
use App\Domain\Refund\Models\Refund;
use App\Domain\Webhook\Services\WebhookService;
use App\Shared\Tenancy\TenantContext;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Traduit les événements métier `AfterCommit` en livraisons webhook marchand.
 *
 * Listener synchrone déclenché APRÈS commit : il persiste l'enveloppe + les lignes
 * `merchant_webhook_deliveries` puis pousse `DeliverMerchantWebhook` sur la queue `webhooks`.
 * Restaure systématiquement le `TenantContext` à partir de `companyId` (les jobs workers
 * n'ont pas de contexte HTTP) et ne fait jamais échouer le règlement d'un paiement en cas
 * de problème de configuration webhook marchand.
 */
class DispatchDomainWebhooks
{
    public function __construct(
        private readonly WebhookService $webhookService,
        private readonly TenantContext $tenantContext,
    ) {}

    public function handle(PaymentCreated|PaymentSucceeded|PaymentFailed|PaymentExpired|RefundSucceeded|RefundFailed $event): void
    {
        try {
            $company = Company::withoutTenancy()->find($event->companyId);
            if ($company === null) {
                return;
            }

            try {
                $this->tenantContext->runForCompany($company, function () use ($company, $event): void {
                    $this->dispatch($company, $event);
                });
            } finally {
                $this->tenantContext->clear();
            }
        } catch (Throwable $e) {
            Log::error('Échec de préparation des webhooks sortants marchand', [
                'event_class' => $event::class,
                'company_id' => $event->companyId,
                'payment_id' => $event->paymentId,
                'error' => $e->getMessage(),
            ]);
        }
    }

    private function dispatch(Company $company, object $event): void
    {
        /** @var Payment|null $payment */
        $payment = Payment::withoutTenancy()->find($event->paymentId);

        if ($event instanceof PaymentCreated) {
            if ($payment === null) {
                return;
            }

            $this->webhookService->dispatchEvent(
                $company,
                'payment.created',
                ['payment' => $this->paymentData($payment), 'payment_id' => (int) $payment->id],
                (int) $payment->id,
                $payment->environment->value,
            );

            return;
        }

        if ($event instanceof PaymentSucceeded) {
            if ($payment === null) {
                return;
            }

            $this->webhookService->dispatchEvent(
                $company,
                'payment.succeeded',
                ['payment' => $this->paymentData($payment), 'payment_id' => (int) $payment->id],
                (int) $payment->id,
                $payment->environment->value,
            );

            return;
        }

        if ($event instanceof PaymentFailed) {
            if ($payment === null) {
                return;
            }

            $this->webhookService->dispatchEvent(
                $company,
                'payment.failed',
                [
                    'payment' => $this->paymentData($payment),
                    'payment_id' => (int) $payment->id,
                    'reason' => $event->reason,
                ],
                (int) $payment->id,
                $payment->environment->value,
            );

            return;
        }

        if ($event instanceof PaymentExpired) {
            if ($payment === null) {
                return;
            }

            $this->webhookService->dispatchEvent(
                $company,
                'payment.expired',
                [
                    'payment' => $this->paymentData($payment),
                    'payment_id' => (int) $payment->id,
                    'reason' => $event->reason,
                ],
                (int) $payment->id,
                $payment->environment->value,
            );

            return;
        }

        if ($event instanceof RefundSucceeded || $event instanceof RefundFailed) {
            /** @var Refund|null $refund */
            $refund = Refund::withoutTenancy()->find($event->refundId);
            if ($refund === null) {
                return;
            }

            $this->webhookService->dispatchEvent(
                $company,
                $event instanceof RefundSucceeded ? 'refund.succeeded' : 'refund.failed',
                [
                    'refund' => $this->refundData($refund),
                    'payment' => $payment !== null ? $this->paymentData($payment) : null,
                    'payment_id' => (int) $refund->payment_id,
                    ...($event instanceof RefundFailed ? ['reason' => $event->reason] : []),
                ],
                (int) $refund->payment_id,
                $payment?->environment->value,
            );
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function paymentData(Payment $payment): array
    {
        $data = (new PaymentResource($payment))->resolve();

        // Ne jamais exposer l'action interne `_gateway_action` brute aux marchands
        // dans les notifications d'état final.
        unset($data['payment_action']);

        return $data;
    }

    /**
     * @return array<string, mixed>
     */
    private function refundData(Refund $refund): array
    {
        return [
            'id' => (int) $refund->id,
            'payment_id' => (int) $refund->payment_id,
            'amount' => (int) $refund->amount,
            'status' => $refund->status->value,
            'reason' => $refund->reason,
            'failure_reason' => $refund->failure_reason,
            'provider_refund_id' => $refund->provider_refund_id,
            'updated_at' => $refund->updated_at?->toIso8601String(),
            'created_at' => $refund->created_at?->toIso8601String(),
        ];
    }
}
