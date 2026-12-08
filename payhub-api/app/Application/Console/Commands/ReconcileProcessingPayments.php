<?php

declare(strict_types=1);

namespace App\Application\Console\Commands;

use App\Core\Exceptions\PaymentProviderException;
use App\Domain\Merchant\Models\Company;
use App\Domain\Payment\Models\Payment;
use App\Domain\Payment\Services\PaymentEngineService;
use App\Domain\Provider\Models\CompanyProvider;
use App\Domain\Provider\Services\CompanyProviderService;
use App\Shared\Enums\PaymentStatus;
use App\Shared\Tenancy\TenantContext;
use Illuminate\Console\Command;
use Throwable;

/**
 * Réconcilie périodiquement les paiements restés `processing` (ou `pending` déjà transmis)
 * via `driver->fetchStatus()` HORS transaction SQL, et rafraîchit la santé des PSP configurés.
 */
class ReconcileProcessingPayments extends Command
{
    protected $signature = 'payhub:reconcile-payments
        {--older-than=15 : Ancienneté minimale depuis updated_at (minutes)}
        {--limit=100 : Nombre maximum de paiements par passe}
        {--health : Sonde également la santé des fournisseurs actifs}';

    protected $description = 'Réconcilie les paiements processing anciens via fetchStatus() et sonde la santé des PSP';

    public function handle(
        PaymentEngineService $engine,
        CompanyProviderService $companyProviderService,
        TenantContext $tenantContext,
    ): int {
        $olderThan = max(1, (int) $this->option('older-than'));
        $limit = min(1_000, max(1, (int) $this->option('limit')));
        $cutoff = now()->subMinutes($olderThan);

        $payments = Payment::withoutTenancy()
            ->where(function ($q): void {
                $q->where('status', PaymentStatus::PROCESSING->value)
                    ->orWhere(function ($pending): void {
                        $pending->where('status', PaymentStatus::PENDING->value)
                            ->whereNotNull('provider_transaction_id');
                    });
            })
            ->whereNotNull('provider_id')
            ->where('updated_at', '<=', $cutoff)
            ->orderBy('updated_at')
            ->limit($limit)
            ->get();

        $reconciled = 0;
        $unchanged = 0;
        $errors = 0;

        foreach ($payments as $payment) {
            $before = $payment->status;
            $company = Company::withoutTenancy()->find((int) $payment->company_id);

            if ($company === null) {
                continue;
            }

            try {
                try {
                    $updated = $tenantContext->runForCompany(
                        $company,
                        fn (): Payment => $engine->reconcilePayment($payment)
                    );
                } finally {
                    $tenantContext->clear();
                }

                if ($updated->status !== $before) {
                    $reconciled++;
                    $this->line("  {$payment->reference} : {$before->value} → {$updated->status->value}");
                } else {
                    $unchanged++;
                    // Évite de re-sélectionner le même paiement à chaque minute sans limite.
                    $payment->touch();
                }
            } catch (PaymentProviderException $e) {
                $unchanged++;
                if (! $e->isIndeterminate() && $e->httpCode === 404) {
                    $errors++;
                    $this->warn("  {$payment->reference} : transaction introuvable chez le PSP (404) — revue manuelle requise.");
                }
                $payment->touch();
            } catch (Throwable $e) {
                $errors++;
                $this->warn("  {$payment->reference} : {$e->getMessage()}");
            }
        }

        $probed = 0;
        if ($this->option('health')) {
            $configs = CompanyProvider::withoutTenancy()
                ->with('provider')
                ->where('status', 'active')
                ->where(function ($q): void {
                    $q->whereNull('last_health_check')
                        ->orWhere('last_health_check', '<=', now()->subMinutes(10));
                })
                ->limit(50)
                ->get();

            foreach ($configs as $config) {
                try {
                    $companyProviderService->checkProviderHealth($config);
                    $probed++;
                } catch (Throwable) {
                    // Ignoré : checkProviderHealth journalise déjà l'état UNHEALTHY.
                }
            }
        }

        $this->info(sprintf(
            'Réconciliation terminée : %d soldé(s)/mis à jour, %d toujours en cours, %d erreur(s)%s.',
            $reconciled,
            $unchanged,
            $errors,
            $this->option('health') ? ", {$probed} sonde(s) de santé PSP" : '',
        ));

        return self::SUCCESS;
    }
}
