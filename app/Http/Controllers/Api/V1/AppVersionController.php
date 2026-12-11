<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;

class AppVersionController extends Controller
{
    public function __invoke(): JsonResponse
    {
        return response()->json([
            'version_code' => (int) config('rattil_app.latest_version_code'),
            'version_name' => (string) config('rattil_app.latest_version_name'),
            'apk_url' => (string) config('rattil_app.apk_url'),
            'release_notes' => (string) config('rattil_app.release_notes'),
            'force_update' => (bool) config('rattil_app.force_update'),
        ]);
    }
}
