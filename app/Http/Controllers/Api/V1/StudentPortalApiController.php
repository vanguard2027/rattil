<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\StudentMessage;
use App\Services\WeeklyReportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class StudentPortalApiController extends Controller
{
    public function dashboard(Request $request): JsonResponse
    {
        $student = $request->user()->student;
        if (! $student) {
            return response()->json([
                'student' => null,
                'unread_notifications_count' => 0,
                'active_circle' => null,
                'present_count' => 0,
                'absent_count' => 0,
                'attendance_records' => [],
                'memorization_records' => [],
                'course_enrollments' => [],
                'weekly_plan' => null,
            ]);
        }

        $student->load(['user', 'activeEnrollment.circle.teacher.user']);
        $unreadCount = $student->messages()->whereNull('read_at')->count();
        $activeCircle = $student->activeEnrollment->first()?->circle;

        $presentCount = $student->attendanceRecords()->where('status', 'present')->count();
        $absentCount = $student->attendanceRecords()->where('status', 'absent')->count();

        $attendanceRecords = $student->attendanceRecords()
            ->with(['session.circle', 'student.user', 'adjustments.editor'])
            ->latest()
            ->limit(15)
            ->get()
            ->sortByDesc(fn ($record) => $record->session?->session_date?->toDateString() ?? '')
            ->values();

        $memorizationRecords = $student->memorizationRecords()
            ->with(['student.user', 'teacher.user', 'circle'])
            ->latest('recited_at')
            ->limit(10)
            ->get();

        $courseEnrollments = $student->courseEnrollments()
            ->with(['course', 'student.user'])
            ->latest()
            ->limit(20)
            ->get();

        return response()->json([
            'student' => ApiTransformer::student($student),
            'unread_notifications_count' => (int) $unreadCount,
            'active_circle' => $activeCircle ? ApiTransformer::circle($activeCircle) : null,
            'present_count' => (int) $presentCount,
            'absent_count' => (int) $absentCount,
            'attendance_records' => $attendanceRecords->map(fn ($r) => ApiTransformer::attendanceRecord($r))->values()->all(),
            'memorization_records' => $memorizationRecords->map(fn ($r) => ApiTransformer::memorizationRecord($r))->values()->all(),
            'course_enrollments' => $courseEnrollments->map(fn ($e) => ApiTransformer::courseEnrollment($e))->values()->all(),
            // Additive key (existing clients ignore unknown fields): current-week plan preview computed server-side.
            'weekly_plan' => ApiTransformer::weeklyReport(app(WeeklyReportService::class)->preview($student)),
        ]);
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

        return response()->json([
            'message' => 'تم تحديث بيانات الطالب بنجاح.',
            'user' => ApiTransformer::user($user->fresh()),
        ]);
    }

    public function notifications(Request $request): JsonResponse
    {
        $student = $request->user()->student;
        abort_unless($student, 404);

        $messages = $student->messages()->with('sender')->latest()->limit(50)->get();

        return response()->json([
            'unread_count' => (int) $student->messages()->whereNull('read_at')->count(),
            'messages' => $messages->map(fn (StudentMessage $message) => ApiTransformer::studentMessage($message))->values()->all(),
        ]);
    }

    public function markNotificationRead(Request $request, StudentMessage $message): JsonResponse
    {
        $student = $request->user()->student;
        abort_unless($student && (int) $message->student_id === (int) $student->id, 404);

        if ($message->read_at === null) {
            $message->update(['read_at' => now()]);
        }

        return response()->json([
            'message' => 'تم تحديد الإشعار كمقروء.',
        ]);
    }
}
