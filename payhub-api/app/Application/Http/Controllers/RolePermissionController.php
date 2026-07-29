<?php

namespace App\Application\Http\Controllers;

use App\Domain\Identity\Services\RolePermissionService;
use Illuminate\Http\Request;

class RolePermissionController extends Controller
{
    public function __construct(private readonly RolePermissionService $service)
    {
    }

    public function createRole(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
        ]);

        $role = $this->service->createRole($data);

        return response()->json(['role' => $role], 201);
    }

    public function createPermission(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
        ]);

        $permission = $this->service->createPermission($data);

        return response()->json(['permission' => $permission], 201);
    }

    public function assignPermission(Request $request)
    {
        $data = $request->validate([
            'role_id' => ['required', 'integer'],
            'permission_id' => ['required', 'integer'],
        ]);

        $this->service->assignPermissionToRole($data['role_id'], $data['permission_id']);

        return response()->json(['message' => 'Permission assigned successfully']);
    }
}
