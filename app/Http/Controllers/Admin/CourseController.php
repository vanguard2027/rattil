<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Course;
use App\Models\CourseEnrollment;
use App\Models\Student;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Illuminate\Support\Facades\DB;

class CourseController extends Controller
{
    public function index(Request $request): View
    {
        $courses = Course::withCount(['enrollments as enrollments_count' => fn ($query) => $query->where('status', 'active')])->when($request->filled('q'), fn ($query) => $query->where('name', 'like', '%'.$request->q.'%'))->latest()->paginate(15)->withQueryString();
        return view('admin.courses.index', compact('courses'));
    }
    public function create(): View { return view('admin.courses.form', ['course' => new Course, 'editing' => false]); }
    public function store(Request $request): RedirectResponse { Course::create($this->validated($request)); return redirect()->route('admin.courses.index')->with('status', 'تم إنشاء الدورة.'); }
    public function edit(Course $course): View { return view('admin.courses.form', ['course' => $course, 'editing' => true]); }
    public function update(Request $request, Course $course): RedirectResponse { $course->update($this->validated($request)); return redirect()->route('admin.courses.index')->with('status', 'تم تحديث الدورة.'); }
    public function show(Course $course): View
    {
        $course->load(['enrollments' => fn ($query) => $query->where('status', 'active')->with('student.user')]);
        $students = Student::with('user')
            ->when($course->education_stage, fn ($query) => $query->where(fn ($stageQuery) => $stageQuery->where('education_stage', $course->education_stage)->orWhereNull('education_stage')))
            ->whereDoesntHave('courseEnrollments', fn ($query) => $query->where('course_id', $course->id)->where('status', 'active'))
            ->orderBy('id')->get();
        return view('admin.courses.show', compact('course', 'students'));
    }
    public function destroy(Course $course): RedirectResponse
    {
        DB::transaction(function () use ($course) {
            DB::table('course_enrollments')->where('course_id', $course->id)->delete();
            $course->forceDelete();
        });

        return redirect()->route('admin.courses.index')->with('status', 'تم حذف الدورة نهائياً مع سجلات تسجيلها.');
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:255'], 'description' => ['nullable', 'string', 'max:3000'], 'trainer_name' => ['nullable', 'string', 'max:255'],
            'education_stage' => ['nullable', Rule::in(array_keys(Course::EDUCATION_STAGES))],
            'starts_on' => ['nullable', 'date'], 'ends_on' => ['nullable', 'date', 'after_or_equal:starts_on'], 'meeting_count' => ['nullable', 'integer', 'min:1', 'max:1000'],
            'status' => ['required', Rule::in(['planned', 'active', 'completed', 'cancelled'])],
        ]);
    }

    public function enroll(Request $request, Course $course): RedirectResponse
    {
        if ($request->filled('student_id') && ! $request->filled('student_ids')) {
            $request->merge(['student_ids' => [$request->input('student_id')]]);
        }

        $data = $request->validate([
            'student_ids' => ['required', 'array', 'min:1'],
            'student_ids.*' => ['required', 'integer', 'distinct', Rule::exists('students', 'id')->whereNull('deleted_at')],
            'enrolled_at' => ['required', 'date'],
        ]);
        if (in_array($course->status, ['completed', 'cancelled'], true)) throw ValidationException::withMessages(['course' => 'لا يمكن التسجيل في دورة مكتملة أو ملغاة.']);

        $registered = DB::transaction(function () use ($data, $course) {
            $registered = 0;
            foreach ($data['student_ids'] as $studentId) {
                $student = Student::whereKey($studentId)->lockForUpdate()->firstOrFail();
                if ($course->education_stage && $student->education_stage && $course->education_stage !== $student->education_stage) {
                    throw ValidationException::withMessages(['student_ids' => 'تتضمن القائمة طالبًا مرحلته لا تطابق الفئة المستهدفة للدورة.']);
                }
                $enrollment = CourseEnrollment::firstOrNew(['course_id' => $course->id, 'student_id' => $student->id]);
                if ($enrollment->exists && $enrollment->status === 'active') continue;
                $enrollment->fill(['enrolled_at' => $data['enrolled_at'], 'status' => 'active'])->save();
                $registered++;
            }
            return $registered;
        });

        return back()->with('status', $registered ? "تم تسجيل {$registered} طالب في الدورة." : 'الطلاب المحددون مسجلون بالفعل في الدورة.');
    }

    public function unenroll(Course $course, int $enrollment): RedirectResponse
    {
        $record = CourseEnrollment::where('course_id', $course->id)->where('status', 'active')->findOrFail($enrollment);
        $record->update(['status' => 'withdrawn']);
        return back()->with('status', 'تمت إزالة الطالب من الدورة.');
    }
}
