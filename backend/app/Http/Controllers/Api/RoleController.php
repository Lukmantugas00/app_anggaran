<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Permission;
use App\Models\Role;
use Illuminate\Http\JsonResponse;

class RoleController extends Controller
{
    /**
     * Roles with their granted permission codes, plus the permission catalogue.
     */
    public function index(): JsonResponse
    {
        $roles = Role::with('permissions:id')->orderBy('id')->get()->map(fn (Role $role) => [
            'id' => $role->id,
            'name' => $role->name,
            'description' => $role->description,
            'permissions' => $role->permissions->pluck('id')->values()->all(),
        ]);

        return response()->json([
            'data' => $roles,
            'permissions' => Permission::orderBy('module')->orderBy('id')->get(['id', 'name', 'module']),
        ]);
    }
}
