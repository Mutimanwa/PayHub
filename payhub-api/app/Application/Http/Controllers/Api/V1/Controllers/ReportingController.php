<?php

namespace App\Application\Http\Controllers;

use App\Domain\Reporting\Services\ReportingService;

class ReportingController extends Controller
{
    public function __construct(private readonly ReportingService $reportingService)
    {
    }

    public function show(int $companyId)
    {
        return response()->json($this->reportingService->buildSummary($companyId));
    }
}
