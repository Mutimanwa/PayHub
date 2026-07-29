<?php

namespace App\Application\Http\Controllers;

use App\Domain\Audit\Services\AuditService;
use Illuminate\Http\Request;

class AuditController extends Controller
{
    public function __construct(private readonly AuditService $auditService)
    {
    }

    public function index(int $companyId)
    {
        return response()->json($this->auditService->listLogs($companyId));
    }

    public function store(Request $request, int $companyId)
    {
        $data = $request->validate([
            'user_id' => ['nullable', 'integer'],
            'action' => ['required', 'string'],
            'target_type' => ['nullable', 'string'],
            'target_id' => ['nullable', 'integer'],
            'metadata' => ['nullable', 'array'],
        ]);

        $data['company_id'] = $companyId;
        $log = $this->auditService->createLog($data);

        return response()->json(['audit_log' => $log], 201);
    }
}
