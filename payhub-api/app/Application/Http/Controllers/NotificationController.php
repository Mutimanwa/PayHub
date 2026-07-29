<?php

namespace App\Application\Http\Controllers;

use App\Domain\Notification\Services\NotificationService;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    public function __construct(private readonly NotificationService $notificationService)
    {
    }

    public function index(int $companyId)
    {
        return response()->json($this->notificationService->listNotifications($companyId));
    }

    public function store(Request $request, int $companyId)
    {
        $data = $request->validate([
            'type' => ['required', 'string'],
            'message' => ['required', 'string'],
            'payload' => ['nullable', 'array'],
            'status' => ['nullable', 'string'],
        ]);

        $data['company_id'] = $companyId;
        $notification = $this->notificationService->createNotification($data);

        return response()->json(['notification' => $notification], 201);
    }
}
