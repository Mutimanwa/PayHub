<?php

namespace App\Application\Http\Controllers;

use App\Domain\AdminDashboard\Services\AdminDashboardService;

class AdminDashboardController extends Controller
{
    public function __construct(private readonly AdminDashboardService $adminDashboardService)
    {
    }

    public function index()
    {
        return response()->json($this->adminDashboardService->getSummary());
    }
}
