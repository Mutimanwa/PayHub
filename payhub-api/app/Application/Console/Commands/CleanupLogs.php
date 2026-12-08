<?php

namespace App\Application\Console\Commands;

use App\Domain\Monitoring\Models\ApiRequest;
use App\Domain\Provider\Models\ProviderLog;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;

class CleanupLogs extends Command
{
    protected $signature = 'payhub:cleanup-logs {--days=90 : Ancienneté minimale en jours} {--chunk=5000 : Taille des lots de suppression}';

    protected $description = 'Purge les journaux techniques expirés api_requests / provider_logs (audit_logs append-only préservés)';

    public function handle(): int
    {
        $days = max(1, (int) $this->option('days'));
        $chunk = min(50_000, max(100, (int) $this->option('chunk')));
        $date = Carbon::now()->subDays($days);

        $this->info("Nettoyage des journaux techniques antérieurs au {$date->toDateString()} ({$days} jours)...");

        // Sans contexte HTTP, le scope global BelongsToCompany doit être levé explicitement.
        $apiCount = $this->deleteInChunks(ApiRequest::withoutTenancy()->where('created_at', '<', $date)->toBase(), $chunk);
        $this->info("{$apiCount} journaux de requêtes API supprimés.");

        $providerCount = $this->deleteInChunks(ProviderLog::withoutTenancy()->where('created_at', '<', $date)->toBase(), $chunk);
        $this->info("{$providerCount} journaux fournisseurs supprimés.");

        $this->info('Journaux d\'audit préservés (append-only). Nettoyage terminé.');

        return self::SUCCESS;
    }

    private function deleteInChunks(Builder $query, int $chunk): int
    {
        if (! is_string($query->from)) {
            throw new \LogicException('La purge par lots exige une table source explicite.');
        }

        $table = $query->from;
        $total = 0;

        // Portable SQLite / MySQL / PostgreSQL (DELETE … LIMIT non supporté partout) :
        // sélection bornée par PK puis suppression par lot d'identifiants.
        while (true) {
            /** @var Collection<int, int|string> $ids */
            $ids = (clone $query)->orderBy('id')->limit($chunk)->pluck('id');

            if ($ids->isEmpty()) {
                break;
            }

            $deleted = (int) $query->getConnection()
                ->table($table)
                ->whereIn('id', $ids->all())
                ->delete();

            $total += $deleted;

            // Un lot incomplet signale la fin ; un DELETE sans effet évite toute boucle infinie.
            if ($deleted === 0 || $ids->count() < $chunk) {
                break;
            }
        }

        return $total;
    }
}
