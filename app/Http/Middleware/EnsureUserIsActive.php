<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserIsActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (! $user || ! $user->is_active) {
            if ($request->expectsJson() || $request->is('api/*')) {
                return response()->json([
                    'message' => 'انتهت صلاحية الجلسة أو تم إيقاف الحساب. يرجى تسجيل الدخول مجدداً.',
                ], 401);
            }
            abort(401);
        }

        return $next($request);
    }
}
