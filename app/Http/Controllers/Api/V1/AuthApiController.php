<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class AuthApiController extends Controller
{
    public function login(Request $request): JsonResponse
    {
        $credentials = $request->validate([
            'username' => ['required', 'string', 'max:80'],
            'password' => ['required', 'string'],
            'device_name' => ['nullable', 'string', 'max:100'],
        ]);

        $user = User::query()
            ->where('username', trim($credentials['username']))
            ->with(['student', 'teacher'])
            ->first();

        if (! $user || ! Hash::check($credentials['password'], $user->password)) {
            throw ValidationException::withMessages([
                'username' => ['اسم المستخدم أو كلمة المرور غير صحيحة.'],
            ]);
        }

        if (! $user->is_active) {
            return response()->json([
                'message' => 'الحساب غير نشط. يرجى التواصل مع إدارة المركز.',
            ], 403);
        }

        $abilities = ['role:'.$user->role];
        if ($user->role === User::ROLE_STUDENT) {
            $abilities[] = 'student-api';
        }

        $deviceName = $credentials['device_name'] ?? 'rattil-android';
        $token = $user->createToken($deviceName, $abilities)->plainTextToken;

        return response()->json([
            'token' => $token,
            'user' => ApiTransformer::user($user),
            'expires_at' => null,
        ]);
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json(ApiTransformer::user($request->user()));
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()?->delete();

        return response()->json(['message' => 'تم تسجيل الخروج بنجاح.']);
    }
}
