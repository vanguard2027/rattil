<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\StudentMessage;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class StudentApiController extends Controller
{
    public function login(Request $request): JsonResponse
    {
        $credentials = $request->validate([
            'username' => ['required', 'string', 'max:80'],
            'password' => ['required', 'string'],
        ]);

        $user = User::query()
            ->where('username', $credentials['username'])
            ->where('role', User::ROLE_STUDENT)
            ->where('is_active', true)
            ->whereHas('student')
            ->with('student')
            ->first();

        if (! $user || ! Hash::check($credentials['password'], $user->password)) {
            throw ValidationException::withMessages([
                'username' => ['اسم المستخدم أو كلمة المرور غير صحيحة.'],
            ]);
        }

        $token = $user->createToken('rattel_app', ['student-api'])->plainTextToken;

        return response()->json([
            'token' => $token,
            'token_type' => 'Bearer',
            'user' => $this->userData($user),
        ]);
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json(['user' => $this->userData($request->user()->load('student'))]);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()?->delete();

        return response()->json(['message' => 'تم تسجيل الخروج.']);
    }

    public function profile(Request $request): JsonResponse
    {
        $student = $request->user()->student;
        abort_unless($student, 404);

        return response()->json(['user' => $this->userData($request->user()->load('student'))]);
    }

    public function updateProfile(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'birth_date' => ['required', 'date', 'before_or_equal:today'],
            'address' => ['required', 'string', 'max:255'],
            'school' => ['required', 'string', 'max:255'],
            'grade' => ['required', 'string', 'max:50'],
            'phone' => ['nullable', 'string', 'max:30'],
            'guardian_phone' => ['required', 'string', 'max:30'],
            'guardian_phone_country_code' => ['required', 'in:+972,+970'],
        ]);

        $user = $request->user();
        $student = $user->student;
        abort_unless($student, 404);

        DB::transaction(function () use ($data, $student, $user): void {
            $user->update(['name' => $data['name']]);
            $student->update(collect($data)->except('name')->all());
        });

        return response()->json(['user' => $this->userData($user->fresh()->load('student'))]);
    }

    public function notifications(Request $request): JsonResponse
    {
        $student = $request->user()->student;
        abort_unless($student, 404);

        return response()->json([
            'unread_count' => $student->messages()->whereNull('read_at')->count(),
            'notifications' => $student->messages()->latest()->paginate(20)->through(fn (StudentMessage $message) => [
                'id' => $message->id,
                'title' => $message->title,
                'body' => $message->body,
                'created_at' => $message->created_at?->toIso8601String(),
                'read_at' => $message->read_at?->toIso8601String(),
                'is_read' => $message->read_at !== null,
            ]),
        ]);
    }

    public function markNotificationRead(Request $request, StudentMessage $message): JsonResponse
    {
        abort_unless($message->student_id === $request->user()->student?->id, 404);
        $message->update(['read_at' => now()]);

        return response()->json(['message' => 'تم تحديد الإشعار كمقروء.', 'read_at' => $message->read_at?->toIso8601String()]);
    }

    private function userData(User $user): array
    {
        $student = $user->student;

        return [
            'id' => $user->id,
            'name' => $user->name,
            'username' => $user->username,
            'role' => $user->role,
            'student' => $student ? [
                'id' => $student->id,
                'birth_date' => $student->birth_date?->toDateString(),
                'age' => $student->birth_date?->age,
                'address' => $student->address,
                'school' => $student->school,
                'grade' => $student->grade,
                'education_stage' => $student->education_stage,
                'phone' => $student->phone,
                'guardian_phone' => $student->guardian_phone,
                'guardian_phone_country_code' => $student->guardian_phone_country_code,
                'current_surah' => $student->current_surah,
                'current_ayah' => $student->current_ayah,
            ] : null,
        ];
    }
}
