<?php

namespace App\Application\Console\Commands;

use App\Domain\Monitoring\Models\ApiRequest;
use App\Domain\Provider\Models\ProviderLog;
use Carbon\Carbon;
use Illuminate\Console\Command;

class CleanupLogs extends Command
{
    protected $signature = 'payhub:cleanup-logs {--days=30}';

    protected $description = 'Purge les journaux techniques expirés (les journaux d\'audit sont append-only et préservés)';

    public function handle(): int
    {
        $days = max(1, (int) $this->option('days'));
        $date = Carbon::now()->subDays($days);

        $this->info("Nettoyage des journaux techniques antérieurs au {$date->toDateString()} ({$days} jours)...");

        $apiCount = ApiRequest::where('created_at', '<', $date)->delete();
        $this->info("{$apiCount} journaux de requêtes API supprimés.");

        $providerCount = ProviderLog::where('created_at', '<', $date)->delete();
        $this->info("{$providerCount} journaux fournisseurs supprimés.");

        // Les audit_logs ne sont JAMAIS purgés par cette commande (piste d'audit append-only).
        $this->info('Journaux d\'audit préservés (append-only). Nettoyage terminé.');

        return self::SUCCESS;
    }
}
