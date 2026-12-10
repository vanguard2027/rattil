<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\DatabaseSyncService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DatabaseSyncController extends Controller
{
    public function export(Request $request, DatabaseSyncService $sync): JsonResponse
    {
        if ($this->unauthorized($request)) {
            return response()->json(['success' => false, 'message' => 'Unauthorized sync request.'], 401);
        }

        return response()->json([
            'success' => true,
            'data' => $sync->export(),
        ]);
    }

    public function import(Request $request, DatabaseSyncService $sync): JsonResponse
    {
        if ($this->unauthorized($request)) {
            return response()->json(['success' => false, 'message' => 'Unauthorized sync request.'], 401);
        }

        $validated = $request->validate([
            'tables' => ['required', 'array'],
        ]);

        return response()->json([
            'success' => true,
            'imported' => $sync->import($validated['tables']),
        ]);
    }

    private function unauthorized(Request $request): bool
    {
        $expected = (string) config('services.rattil_sync.secret', '');
        $provided = (string) $request->header('X-Rattil-Sync-Secret', '');

        return $expected === '' || ! hash_equals($expected, $provided);
    }
}
