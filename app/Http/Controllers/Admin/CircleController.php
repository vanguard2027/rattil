<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Circle;
use App\Models\CircleEnrollment;
use App\Models\CircleTransfer;
use App\Models\Student;
use App\Models\Teacher;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Carbon\Carbon;

class CircleController extends Controller
{
    public function index(Request $request): View
    {
        $request->validate(['stage' => ['nullable', Rule::in(array_keys(Circle::EDUCATION_STAGES))]]);
        $circles = Circle::with('teacher.user')->withCount(['enrollments as active_students_count' => fn ($query) => $query->where('status', 'active')->whereNull('ended_at')])
            ->when($request->filled('q'), fn ($query) => $query->where('name', 'like', '%'.$request->q.'%'))
            ->when($request->filled('stage'), fn ($query) => $query->where('education_stage', $request->stage))
            ->orderedByEducationStage()->paginate(15)->withQueryString();
        $exportCircles = Circle::query()->orderBy('name')->get(['id', 'name']);
        return view('admin.circles.index', compact('circles', 'exportCircles'));
    }

    public function create(): View { return view('admin.circles.form', ['circle' => new Circle, 'teachers' => Teacher::with('user')->get(), 'editing' => false]); }

    public function store(Request $request): RedirectResponse
    {
        Circle::create($this->validated($request));
        return redirect()->route('admin.circles.index')->with('status', 'تم إنشاء الحلقة.');
    }

    public function show(Circle $circle): View
    {
        $circle->load(['teacher.user', 'enrollments' => fn ($query) => $query->where('status', 'active')->whereNull('ended_at')->with('student.user')]);
        $students = Student::with('user')
            ->when($circle->education_stage, fn ($query) => $query->where(fn ($stageQuery) => $stageQuery->where('education_stage', $circle->education_stage)->orWhereNull('education_stage')))
            ->whereDoesntHave('enrollments', fn ($query) => $query->where('status', 'active')->whereNull('ended_at'))
            ->orderBy('id')->get();
        $transferCircles = Circle::where('is_active', true)->where('id', '<>', $circle->id)->orderedByEducationStage()->get();
        return view('admin.circles.show', compact('circle', 'students', 'transferCircles'));
    }

    public function edit(Circle $circle): View { return view('admin.circles.form', ['circle' => $circle, 'teachers' => Teacher::with('user')->get(), 'editing' => true]); }

    public function update(Request $request, Circle $circle): RedirectResponse
    {
        $circle->update($this->validated($request));
        return redirect()->route('admin.circles.show', $circle)->with('status', 'تم تحديث الحلقة.');
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'], 'teacher_id' => ['nullable', Rule::exists('teachers', 'id')->whereNull('deleted_at')], 'education_stage' => ['nullable', Rule::in(array_keys(Circle::EDUCATION_STAGES))],
            'study_days' => ['nullable', 'array'], 'study_days.*' => ['string', Rule::in(Circle::WEEK_DAYS)],
            'notes' => ['nullable', 'string', 'max:2000'], 'is_active' => ['nullable', 'boolean'],
        ]);
        if (! empty($data['teacher_id']) && ! Teacher::whereKey($data['teacher_id'])->whereHas('user', fn ($query) => $query->where('is_active', true))->exists()) {
            throw ValidationException::withMessages(['teacher_id' => 'اختر محفّظًا نشطًا.']);
        }

        $data['study_days'] = implode('، ', $data['study_days'] ?? []);
        return $data + ['is_active' => $request->boolean('is_active')];
    }

    public function destroy(Circle $circle): RedirectResponse
    {
        if ($circle->enrollments()->where('status', 'active')->whereNull('ended_at')->exists()) {
            throw ValidationException::withMessages(['circle' => 'لا يمكن حذف حلقة ما زال فيها طلاب مسجلون. انقل الطلاب أو أزلهم أولًا.']);
        }

        DB::transaction(function () use ($circle) {
            $sessionIds = DB::table('class_sessions')->where('circle_id', $circle->id)->pluck('id');
            DB::table('attendance_adjustments')
                ->whereIn('attendance_record_id', DB::table('attendance_records')->whereIn('class_session_id', $sessionIds)->select('id'))
                ->delete();
            DB::table('attendance_records')->whereIn('class_session_id', $sessionIds)->delete();
            DB::table('class_sessions')->where('circle_id', $circle->id)->delete();
            DB::table('circle_transfers')->where('to_circle_id', $circle->id)->delete();
            DB::table('circle_transfers')->where('from_circle_id', $circle->id)->update(['from_circle_id' => null]);
            DB::table('memorization_records')->where('circle_id', $circle->id)->update(['circle_id' => null]);
            DB::table('circle_enrollments')->where('circle_id', $circle->id)->delete();
            $circle->forceDelete();
        });

        return redirect()->route('admin.circles.index')->with('status', 'تم حذف الحلقة نهائياً مع سجلاتها.');
    }

    public function enroll(Request $request, Circle $circle): RedirectResponse
    {
        $singular = $request->filled('student_id') && ! $request->filled('student_ids');
        if ($singular) {
            $request->merge(['student_ids' => [$request->input('student_id')]]);
        }

        $data = $request->validate([
            'student_ids' => ['required', 'array', 'min:1'],
            'student_ids.*' => ['required', 'integer', 'distinct', Rule::exists('students', 'id')->whereNull('deleted_at')],
            'started_at' => ['required', 'date'], 'reason' => ['nullable', 'string', 'max:255'],
        ]);
        if (! $circle->is_active) throw ValidationException::withMessages(['circle' => 'لا يمكن تسجيل طالب في حلقة غير نشطة.']);

        $registered = DB::transaction(function () use ($data, $circle, $request, $singular) {
            $registered = 0;
            foreach ($data['student_ids'] as $studentId) {
                $student = Student::whereKey($studentId)->lockForUpdate()->firstOrFail();
                if ($circle->education_stage && $student->education_stage && $circle->education_stage !== $student->education_stage) {
                    throw ValidationException::withMessages(['student_ids' => 'تتضمن القائمة طالبًا مرحلته لا تطابق مرحلة الحلقة.']);
                }
                $existingEnrollment = $student->activeEnrollment()->lockForUpdate()->first();
                if ($existingEnrollment) {
                    if (! $singular || (int) $existingEnrollment->circle_id === (int) $circle->id) {
                        throw ValidationException::withMessages(['student_ids' => 'أحد الطلاب المحددين مسجل بالفعل في حلقة نشطة.']);
                    }
                    $minimumDate = $existingEnrollment->started_at->copy()->addDay()->toDateString();
                    if ($data['started_at'] < $minimumDate) {
                        throw ValidationException::withMessages(['student_ids' => 'تاريخ النقل يجب أن يكون بعد تاريخ بداية التسجيل الحالي بيوم على الأقل.']);
                    }
                    $this->closeEnrollment($existingEnrollment, $data['started_at']);
                    $student->enrollments()->create(['circle_id' => $circle->id, 'started_at' => $data['started_at'], 'status' => 'active', 'created_by' => $request->user()->id]);
                    CircleTransfer::create(['student_id' => $student->id, 'from_circle_id' => $existingEnrollment->circle_id, 'to_circle_id' => $circle->id, 'transferred_at' => $data['started_at'], 'transferred_by' => $request->user()->id, 'reason' => $data['reason'] ?? null]);
                    $registered++;
                    continue;
                }
                $student->enrollments()->create(['circle_id' => $circle->id, 'started_at' => $data['started_at'], 'status' => 'active', 'created_by' => $request->user()->id]);
                CircleTransfer::create(['student_id' => $student->id, 'from_circle_id' => null, 'to_circle_id' => $circle->id, 'transferred_at' => $data['started_at'], 'transferred_by' => $request->user()->id, 'reason' => $data['reason'] ?? null]);
                $registered++;
            }
            return $registered;
        });
        return back()->with('status', $registered ? "تم تسجيل {$registered} طالب في الحلقة." : 'لم يتم تسجيل طلاب جدد.');
    }

    public function transfer(Request $request, Circle $circle, int $student): RedirectResponse
    {
        $data = $request->validate([
            'target_circle_id' => ['required', 'integer', Rule::exists('circles', 'id')->whereNull('deleted_at')->where('is_active', true)],
            'started_at' => ['required', 'date'],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        if ((int) $data['target_circle_id'] === (int) $circle->id) {
            throw ValidationException::withMessages(['target_circle_id' => 'اختر حلقة مختلفة عن الحلقة الحالية.']);
        }

        DB::transaction(function () use ($data, $circle, $student, $request) {
            $profile = Student::whereKey($student)->lockForUpdate()->firstOrFail();
            $current = $profile->activeEnrollment()->lockForUpdate()->first();
            if (! $current || (int) $current->circle_id !== (int) $circle->id) {
                throw ValidationException::withMessages(['student' => 'الطالب ليس مسجلًا حاليًا في هذه الحلقة.']);
            }

            $target = Circle::whereKey($data['target_circle_id'])->where('is_active', true)->firstOrFail();
            if ($target->education_stage && $profile->education_stage && $target->education_stage !== $profile->education_stage) {
                throw ValidationException::withMessages(['target_circle_id' => 'مرحلة الطالب الدراسية لا تطابق مرحلة الحلقة الجديدة.']);
            }

            $minimumDate = $current->started_at->copy()->addDay()->toDateString();
            if ($data['started_at'] < $minimumDate) {
                throw ValidationException::withMessages(['started_at' => 'تاريخ النقل يجب أن يكون بعد تاريخ بداية التسجيل الحالي بيوم على الأقل.']);
            }

            $this->closeEnrollment($current, $data['started_at']);
            $profile->enrollments()->create([
                'circle_id' => $target->id,
                'started_at' => $data['started_at'],
                'status' => 'active',
                'created_by' => $request->user()->id,
            ]);
            CircleTransfer::create([
                'student_id' => $profile->id,
                'from_circle_id' => $circle->id,
                'to_circle_id' => $target->id,
                'transferred_at' => $data['started_at'],
                'transferred_by' => $request->user()->id,
                'reason' => $data['reason'] ?? null,
            ]);
        });

        return redirect()->route('admin.circles.show', $circle)->with('status', 'تم نقل الطالب إلى الحلقة الجديدة وحفظ النقل في السجل.');
    }

    public function removeStudent(Circle $circle, int $student): RedirectResponse
    {
        DB::transaction(function () use ($circle, $student) {
            Student::whereKey($student)->lockForUpdate()->firstOrFail();
            $enrollment = $circle->enrollments()->where('status', 'active')->whereNull('ended_at')->where('student_id', $student)->lockForUpdate()->firstOrFail();
            $endDate = max(now()->toDateString(), $enrollment->started_at->toDateString());
            $enrollment->update(['status' => 'withdrawn', 'ended_at' => $endDate]);
        });

        return back()->with('status', 'تمت إزالة الطالب من الحلقة مع الاحتفاظ بسجل تسجيله.');
    }

    private function closeEnrollment(CircleEnrollment $enrollment, string $newStart): void
    {
        $endDate = Carbon::parse($newStart)->subDay()->toDateString();
        $enrollment->update(['ended_at' => $endDate, 'status' => 'transferred']);
    }
}
