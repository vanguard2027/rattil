<?php

namespace App\Http\Controllers;

use App\Models\Circle;
use App\Models\Student;
use Illuminate\Http\Request;
use Illuminate\View\View;

class TeacherPortalController extends Controller
{
    public function circles(Request $request): View
    {
        $teacher = $request->user()->teacher;
        $circles = $teacher ? Circle::where('teacher_id', $teacher->id)->withCount(['enrollments as students_count' => fn ($query) => $query->where('status', 'active')->whereNull('ended_at')])->orderedByEducationStage()->paginate(20) : collect();
        return view('teacher.circles.index', compact('circles'));
    }

    public function circle(Request $request, Circle $circle): View
    {
        $this->authorizeCircle($request, $circle);
        $circle->load(['enrollments' => fn ($query) => $query->where('status', 'active')->whereNull('ended_at')->with('student.user')]);
        return view('teacher.circles.show', compact('circle'));
    }

    public function student(Request $request, int $student): View
    {
        $teacher = $request->user()->teacher;
        abort_unless($teacher, 403);
        $profile = Student::whereKey($student)->whereHas('enrollments.circle', fn ($query) => $query->where('teacher_id', $teacher->id))->firstOrFail();
        $attendance = $profile->attendanceRecords()->with('session.circle')->whereHas('session.circle', fn ($query) => $query->where('teacher_id', $teacher->id))->latest()->limit(30)->get();
        $memorization = $profile->memorizationRecords()->with('circle')->where('teacher_id', $teacher->id)->latest('recited_at')->limit(30)->get();
        return view('teacher.students.show', compact('profile', 'attendance', 'memorization'));
    }

    private function authorizeCircle(Request $request, Circle $circle): void
    {
        abort_unless($request->user()->teacher && (int) $circle->teacher_id === (int) $request->user()->teacher->id, 403);
    }
}
