<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ActivityLogController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = ActivityLog::query();

        if ($user = $request->query('user')) {
            $query->where('user_name', 'like', "%{$user}%");
        }

        if ($module = $request->query('module')) {
            $query->where('module', 'like', "%{$module}%");
        }

        if ($severity = $request->query('severity')) {
            $query->where('severity', $severity);
        }

        if ($category = $request->query('category')) {
            $query->where('category', $category);
        }

        if ($from = $request->query('from')) {
            $query->where('timestamp', '>=', $from);
        }

        if ($to = $request->query('to')) {
            $query->where('timestamp', '<=', $to);
        }

        $perPage = (int) $request->query('per_page', 15);
        $perPage = min($perPage, 100);

        $items = $query->latest('timestamp')->paginate($perPage);

        return response()->json($items);
    }

    public function show(int $id): JsonResponse
    {
        $item = ActivityLog::findOrFail($id);

        return response()->json(['data' => $item]);
    }
}
