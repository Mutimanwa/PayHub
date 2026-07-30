<?php

namespace App\Application\Console\Commands;

use App\Domain\Audit\Models\AuditLog;
use App\Domain\Monitoring\Models\ApiRequest;
use App\Domain\Provider\Models\ProviderLog;
use Carbon\Carbon;
use Illuminate\Console\Command;

class CleanupLogs extends Command
{
    protected $signature = 'payhub:cleanup-logs {--days=30}';
    protected $description = 'Clean up old logs';

    public function handle(): void
    {
        $days = (int) $this->option('days');
        $date = Carbon::now()->subDays($days);

        $this->info('Cleaning up logs older than ' . $days . ' days...');

        // Nettoyer les logs d'audit
        $auditCount = AuditLog::where('created_at', '<', $date)->delete();
        $this->info('Deleted ' . $auditCount . ' audit logs');

        // Nettoyer les logs API
        $apiCount = ApiRequest::where('created_at', '<', $date)->delete();
        $this->info('Deleted ' . $apiCount . ' API logs');

        // Nettoyer les logs fournisseurs
        $providerCount = ProviderLog::where('created_at', '<', $date)->delete();
        $this->info('Deleted ' . $providerCount . ' provider logs');

        $this->info('Cleanup completed!');
    }
}