<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Circle;
use App\Models\Student;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TeacherApiController extends Controller
{
    public function dashboard(Request $request): JsonResponse
    {
        $teacher = $request->user()->teacher;
        abort_unless($teacher, 403);

        $circles = Circle::query()
            ->with('teacher.user')
            ->withCount(['enrollments as active_students_count' => fn ($query) => $query->where('status', 'active')->whereNull('ended_at')])
            ->where('teacher_id', $teacher->id)
            ->where('is_active', true)
            ->orderedByEducationStage()
            ->get();

        return response()->json([
            'circles' => $circles->map(fn (Circle $circle) => ApiTransformer::circle($circle))->values()->all(),
        ]);
    }

    public function circle(Request $request, Circle $circle): JsonResponse
    {
        $teacher = $request->user()->teacher;
        abort_unless($teacher && (int) $circle->teacher_id === (int) $teacher->id, 403);

        $circle->load([
            'teacher.user',
            'enrollments' => fn ($query) => $query->where('status', 'active')->whereNull('ended_at')->with('student.user'),
        ]);

        return response()->json([
            'circle' => ApiTransformer::circle($circle),
            'enrollments' => $circle->enrollments->map(fn ($e) => ApiTransformer::circleEnrollment($e))->values()->all(),
            'available_students' => [],
            'transfer_circles' => [],
            'transfers' => [],
        ]);
    }

    public function student(Request $request, int $student): JsonResponse
    {
        $teacher = $request->user()->teacher;
        abort_unless($teacher, 403);

        $profile = Student::query()
            ->whereKey($student)
            ->whereHas('enrollments.circle', fn ($query) => $query->where('teacher_id', $teacher->id))
            ->with(['user', 'activeEnrollment.circle'])
            ->firstOrFail();

        $attendance = $profile->attendanceRecords()
            ->with(['session.circle', 'student.user', 'adjustments.editor'])
            ->whereHas('session.circle', fn ($query) => $query->where('teacher_id', $teacher->id))
            ->latest()
            ->limit(30)
            ->get();

        $memorization = $profile->memorizationRecords()
            ->with(['student.user', 'teacher.user', 'circle'])
            ->where('teacher_id', $teacher->id)
            ->latest('recited_at')
            ->limit(30)
            ->get();

        return response()->json([
            'profile' => ApiTransformer::student($profile),
            'attendance' => $attendance->map(fn ($r) => ApiTransformer::attendanceRecord($r))->values()->all(),
            'memorization' => $memorization->map(fn ($r) => ApiTransformer::memorizationRecord($r))->values()->all(),
        ]);
    }
}
