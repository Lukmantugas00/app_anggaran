<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Notification;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();

        $query = Notification::where('user_id', $user->id);

        if ($unread = $request->query('unread')) {
            $query->whereNull('read_at');
        }

        $perPage = (int) $request->query('per_page', 15);
        $perPage = min($perPage, 100);

        $items = $query->latest('timestamp')->paginate($perPage);

        return response()->json($items);
    }

    public function show(int $id): JsonResponse
    {
        $item = Notification::where('user_id', request()->user()->id)->findOrFail($id);

        return response()->json(['data' => $item]);
    }

    public function markRead(Request $request, int $id): JsonResponse
    {
        $item = Notification::where('user_id', $request->user()->id)->findOrFail($id);
        $item->update(['read_at' => now()]);

        return response()->json(['data' => $item->fresh()]);
    }

    public function markAllRead(Request $request): JsonResponse
    {
        Notification::where('user_id', $request->user()->id)
            ->whereNull('read_at')
            ->update(['read_at' => now()]);

        return response()->json(['message' => 'Semua notifikasi telah dibaca.']);
    }
}
