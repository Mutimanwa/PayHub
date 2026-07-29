<?php

namespace App\Domain\Audit\Services;

use App\Domain\Audit\Models\AuditLog;

class AuditService
{
    public function createLog(array $data): AuditLog
    {
        return AuditLog::create($data);
    }

    public function listLogs(int $companyId)
    {
        return AuditLog::query()->where('company_id', $companyId)->get();
    }
}
