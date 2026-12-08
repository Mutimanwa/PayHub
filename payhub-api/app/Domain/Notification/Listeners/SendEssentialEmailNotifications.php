<?php

declare(strict_types=1);

namespace App\Domain\Notification\Listeners;

use App\Domain\Merchant\Events\CompanySuspended;
use App\Domain\Merchant\Models\Company;
use App\Domain\Notification\Services\NotificationService;
use App\Domain\Payment\Events\PaymentFailed;
use App\Domain\Payment\Events\PaymentSucceeded;
use App\Domain\Payment\Models\Payment;
use App\Shared\Support\Money;
use App\Shared\Tenancy\TenantContext;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Notifications email essentielles M3 (en queue `notifications`) :
 * - `payment.succeeded` : marchand (`merchant_owner`) + reçu client si `customer_email` ;
 * - `payment.failed` : marchand (`merchant_owner`) ;
 * - `company.suspended` : alerte critique aux `merchant_owner` + email de facturation société.
 *
 * SMS et push sont explicitement reportés au Lot 2 (aucun agrégateur provisionné).
 */
class SendEssentialEmailNotifications
{
    public function __construct(
        private readonly NotificationService $notificationService,
        private readonly TenantContext $tenantContext,
    ) {}

    public function handle(PaymentSucceeded|PaymentFailed|CompanySuspended $event): void
    {
        try {
            $company = Company::withoutTenancy()->find($event->companyId);
            if ($company === null) {
                return;
            }

            try {
                $this->tenantContext->runForCompany($company, function () use ($company, $event): void {
                    if ($event instanceof CompanySuspended) {
                        $this->notificationService->sendToCompanyOwners($company, 'company.suspended', [
                            'reason' => $event->reason ?? 'Non précisée',
                        ]);

                        return;
                    }

                    /** @var Payment|null $payment */
                    $payment = Payment::withoutTenancy()->find($event->paymentId);
                    if ($payment === null) {
                        return;
                    }

                    $variables = [
                        'amount' => Money::ofMinor((int) $payment->amount, (string) $payment->currency)->format(),
                        'amount_minor' => (int) $payment->amount,
                        'net_amount' => Money::ofMinor((int) $payment->net_amount, (string) $payment->currency)->format(),
                        'currency' => (string) $payment->currency,
                        'reference' => (string) $payment->reference,
                        'customer_name' => (string) ($payment->customer_name ?? 'N/A'),
                        'error' => $event instanceof PaymentFailed ? $event->reason : '',
                    ];

                    $type = $event instanceof PaymentSucceeded ? 'payment.succeeded' : 'payment.failed';
                    $this->notificationService->sendToCompanyOwners($company, $type, $variables, (int) $payment->id);

                    if ($event instanceof PaymentSucceeded
                        && is_string($payment->customer_email)
                        && filter_var($payment->customer_email, FILTER_VALIDATE_EMAIL) !== false) {
                        $this->notificationService->send(
                            $company,
                            'payment.succeeded',
                            'email',
                            $payment->customer_email,
                            $variables,
                            paymentId: (int) $payment->id,
                        );
                    }
                });
            } finally {
                $this->tenantContext->clear();
            }
        } catch (Throwable $e) {
            // Une erreur de notification ne doit JAMAIS faire échouer le règlement d'un paiement.
            Log::error('Échec de planification des emails essentiels', [
                'event_class' => $event::class,
                'company_id' => $event->companyId,
                'error' => $e->getMessage(),
            ]);
        }
    }
}
