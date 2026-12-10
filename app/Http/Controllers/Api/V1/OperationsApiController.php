<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\AttendanceAdjustment;
use App\Models\AttendanceRecord;
use App\Models\Circle;
use App\Models\ClassSession;
use App\Models\MemorizationRecord;
use App\Models\Student;
use App\Models\Teacher;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class OperationsApiController extends Controller
{
    public function attendanceIndex(Request $request): JsonResponse
    {
        $sessions = ClassSession::with(['circle.teacher.user', 'approver'])
            ->when(
                $request->user()->role === 'teacher',
                fn ($query) => $query->whereHas('circle', fn ($circles) => $circles->where('teacher_id', $request->user()->teacher?->id))
            )
            ->latest('session_date')
            ->latest('id')
            ->limit(100)
            ->get();

        return response()->json(
            $sessions->map(fn (ClassSession $session) => ApiTransformer::classSession($session))->values()->all()
        );
    }

    public function attendanceStore(Request $request): JsonResponse
    {
        $data = $request->validate([
            'circle_id' => ['required', 'exists:circles,id'],
            'session_date' => ['required', 'date', 'before_or_equal:today'],
        ]);

        $circle = Circle::findOrFail($data['circle_id']);
        $this->authorizeCircle($request, $circle);

        if (! $circle->is_active) {
            throw ValidationException::withMessages(['circle_id' => 'الحلقة غير نشطة.']);
        }

        $session = ClassSession::firstOrCreate(
            ['circle_id' => $circle->id, 'session_date' => $data['session_date']],
            ['status' => 'draft']
        );

        if (! $session->wasRecentlyCreated) {
            throw ValidationException::withMessages(['session_date' => 'يوجد سجل حصة لهذا التاريخ بالفعل.']);
        }

        return response()->json(ApiTransformer::classSession($session), 201);
    }

    public function attendanceShow(Request $request, ClassSession $attendance): JsonResponse
    {
        $this->authorizeCircle($request, $attendance->circle);

        $attendance->load([
            'circle.teacher.user',
            'approver',
            'attendanceRecords.student.user',
            'attendanceRecords.adjustments.editor',
        ]);

        $students = $this->studentsForDate($attendance)
            ->with(['user', 'activeEnrollment.circle'])
            ->orderBy('id')
            ->get();

        return response()->json([
            'session' => ApiTransformer::classSession($attendance),
            'students' => $students->map(fn (Student $student) => ApiTransformer::student($student))->values()->all(),
            'records' => $attendance->attendanceRecords->map(fn (AttendanceRecord $record) => ApiTransformer::attendanceRecord($record))->values()->all(),
        ]);
    }

    public function attendanceApprove(Request $request, ClassSession $attendance): JsonResponse
    {
        $data = $request->validate([
            'attendance' => ['required', 'array', 'min:1'],
            'attendance.*' => ['required', Rule::in(['present', 'absent'])],
        ]);
        $this->authorizeCircle($request, $attendance->circle);

        DB::transaction(function () use ($request, $attendance, $data) {
            $session = ClassSession::whereKey($attendance->id)->lockForUpdate()->firstOrFail();
            if ($session->status !== 'draft' || $session->attendanceRecords()->exists()) {
                throw ValidationException::withMessages(['attendance' => 'تم اعتماد هذه الحصة مسبقًا.']);
            }

            $expected = $this->studentsForDate($session)->pluck('students.id')->map(fn ($id) => (string) $id)->sort()->values()->all();
            $submitted = collect(array_keys($data['attendance']))->map(fn ($id) => (string) $id)->sort()->values()->all();
            if ($expected !== $submitted) {
                throw ValidationException::withMessages(['attendance' => 'تغيّرت قائمة الطلاب منذ فتح السجل. أعد تحميل الصفحة قبل الاعتماد.']);
            }

            foreach ($data['attendance'] as $studentId => $status) {
                AttendanceRecord::create([
                    'class_session_id' => $session->id,
                    'student_id' => $studentId,
                    'status' => $status,
                ]);
            }

            $session->update([
                'status' => 'approved',
                'approved_by' => $request->user()->id,
                'approved_at' => now(),
            ]);
        });

        return response()->json(['message' => 'تم اعتماد الحضور وحفظ سجلات الطلاب.']);
    }

    public function attendanceCorrect(Request $request, ClassSession $attendance): JsonResponse
    {
        abort_unless($request->user()->role === 'admin', 403);
        $data = $request->validate([
            'attendance' => ['required', 'array'],
            'attendance.*' => ['required', Rule::in(['present', 'absent'])],
            'reason' => ['required', 'string', 'max:1000'],
        ]);

        if ($attendance->status !== 'approved') {
            throw ValidationException::withMessages(['attendance' => 'لا يمكن تصحيح حصة غير معتمدة.']);
        }

        DB::transaction(function () use ($request, $attendance, $data) {
            foreach ($data['attendance'] as $recordId => $status) {
                $record = AttendanceRecord::where('class_session_id', $attendance->id)->whereKey($recordId)->lockForUpdate()->firstOrFail();
                if ($record->status === $status) {
                    continue;
                }
                AttendanceAdjustment::create([
                    'attendance_record_id' => $record->id,
                    'old_status' => $record->status,
                    'new_status' => $status,
                    'reason' => $data['reason'],
                    'changed_by' => $request->user()->id,
                ]);
                $record->update(['status' => $status]);
            }
        });

        return response()->json(['message' => 'تم تصحيح السجل وحفظ أثر التعديل.']);
    }

    public function attendanceDestroy(Request $request, ClassSession $attendance): JsonResponse
    {
        $this->authorizeCircle($request, $attendance->circle);
        if ($attendance->status !== 'draft') {
            throw ValidationException::withMessages(['attendance' => 'لا يمكن حذف حصة معتمدة.']);
        }
        $attendance->delete();

        return response()->json(['message' => 'تم إلغاء سجل الحصة غير المعتمد.']);
    }

    public function memorizationIndex(Request $request): JsonResponse
    {
        $records = MemorizationRecord::with(['student.user', 'teacher.user', 'circle'])
            ->when($request->user()->role === 'teacher', fn ($query) => $query->where('teacher_id', $request->user()->teacher?->id))
            ->latest('recited_at')
            ->latest('id')
            ->limit(100)
            ->get();

        return response()->json(
            $records->map(fn (MemorizationRecord $record) => ApiTransformer::memorizationRecord($record))->values()->all()
        );
    }

    public function memorizationOptions(Request $request): JsonResponse
    {
        $circles = Circle::with('teacher.user')
            ->withCount(['enrollments as active_students_count' => fn ($query) => $query->where('status', 'active')->whereNull('ended_at')])
            ->where('is_active', true)
            ->when($request->user()->role === 'teacher', fn ($query) => $query->where('teacher_id', $request->user()->teacher?->id))
            ->orderedByEducationStage()
            ->get();

        $students = Student::with(['user', 'activeEnrollment.circle'])
            ->when($request->user()->role === 'teacher', fn ($query) => $query->whereHas('activeEnrollment.circle', fn ($circlesQuery) => $circlesQuery->where('teacher_id', $request->user()->teacher?->id)))
            ->orderBy('id')
            ->get();

        $teachers = $request->user()->role === 'admin'
            ? Teacher::with(['user', 'circles'])->whereHas('user', fn ($q) => $q->where('is_active', true))->get()
            : collect();

        return response()->json([
            'circles' => $circles->map(fn (Circle $circle) => ApiTransformer::circle($circle))->values()->all(),
            'students' => $students->map(fn (Student $student) => ApiTransformer::student($student))->values()->all(),
            'teachers' => $teachers->map(fn (Teacher $teacher) => ApiTransformer::teacher($teacher))->values()->all(),
        ]);
    }

    public function memorizationPrevious(Request $request): JsonResponse
    {
        $surahs = config('quran.surahs');
        $data = $request->validate([
            'student_id' => ['required', Rule::exists('students', 'id')->whereNull('deleted_at')],
            'surah' => ['required', Rule::in(array_keys($surahs))],
        ]);

        $studentQuery = Student::whereKey($data['student_id']);
        if ($request->user()->role === 'teacher') {
            $teacherId = $request->user()->teacher?->id;
            abort_unless($teacherId, 403);
            $studentQuery->whereHas('enrollments.circle', fn ($query) => $query->where('teacher_id', $teacherId));
        }
        $student = $studentQuery->firstOrFail();

        $previous = MemorizationRecord::query()
            ->where('student_id', $data['student_id'])
            ->where('record_type', 'memorization')
            ->whereIn('surah', [$data['surah'], 'سورة '.$data['surah']])
            ->orderByDesc('recited_at')
            ->orderByDesc('id')
            ->get(['from_ayah', 'to_ayah', 'recited_at']);

        return response()->json([
            'current_position' => [
                'surah' => $student->current_surah,
                'ayah' => $student->current_ayah !== null ? (int) $student->current_ayah : null,
            ],
            'ranges' => $previous->map(fn ($record) => [
                'from' => (int) $record->from_ayah,
                'to' => (int) $record->to_ayah,
                'date' => $record->recited_at->format('Y-m-d'),
            ])->values()->all(),
        ]);
    }

    public function memorizationStore(Request $request): JsonResponse
    {
        $data = $request->validate([
            'student_id' => ['required', Rule::exists('students', 'id')->whereNull('deleted_at')],
            'circle_id' => ['nullable', 'exists:circles,id'],
            'recited_at' => ['required', 'date', 'before_or_equal:today'],
            'record_type' => ['required', Rule::in(['memorization', 'revision'])],
            'surah' => ['required', Rule::in(array_keys(config('quran.surahs')))],
            'from_ayah' => ['required', 'integer', 'min:1'],
            'to_ayah' => ['required', 'integer', 'gte:from_ayah'],
            'amount' => ['nullable', 'string', 'max:100'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'teacher_id' => ['nullable', Rule::exists('teachers', 'id')->whereNull('deleted_at')],
        ]);

        $user = $request->user();
        if ($user->role === 'teacher') {
            $teacher = $user->teacher;
            if (! $teacher || empty($data['circle_id'])) {
                throw ValidationException::withMessages(['circle_id' => 'اختر حلقة مسندة إليك.']);
            }
            $circle = Circle::whereKey($data['circle_id'])->where('teacher_id', $teacher->id)->firstOrFail();
            $enrolled = Student::whereKey($data['student_id'])
                ->whereHas('enrollments', fn ($query) => $query
                    ->where('circle_id', $circle->id)
                    ->whereDate('started_at', '<=', $data['recited_at'])
                    ->where(fn ($ends) => $ends->whereNull('ended_at')->orWhereDate('ended_at', '>=', $data['recited_at'])))
                ->exists();
            if (! $enrolled) {
                throw ValidationException::withMessages(['student_id' => 'الطالب ليس مسجلًا في الحلقة بتاريخ التسميع.']);
            }
            $data['teacher_id'] = $teacher->id;
        } else {
            $data['teacher_id'] = $data['teacher_id'] ?? null;
            if (! $data['teacher_id'] || ! Teacher::whereKey($data['teacher_id'])->whereHas('user', fn ($query) => $query->where('is_active', true))->exists()) {
                throw ValidationException::withMessages(['teacher_id' => 'حدد محفّظًا نشطًا مرتبطًا بالتسميع.']);
            }
        }

        $maxAyah = config('quran.surahs')[$data['surah']];
        if ($data['to_ayah'] > $maxAyah) {
            throw ValidationException::withMessages(['to_ayah' => 'رقم الآية يتجاوز آخر آية في السورة المختارة.']);
        }

        $record = DB::transaction(function () use ($data) {
            $record = MemorizationRecord::create($data);

            if ($data['record_type'] === 'memorization') {
                $student = Student::findOrFail($data['student_id']);
                $surahNames = array_keys(config('quran.surahs'));
                $newSurahPosition = array_search($data['surah'], $surahNames, true);
                $currentSurahPosition = array_search($student->current_surah, $surahNames, true);
                if (
                    $student->current_surah === null
                    || $currentSurahPosition === false
                    || $newSurahPosition > $currentSurahPosition
                    || ($newSurahPosition === $currentSurahPosition && $data['to_ayah'] >= (int) $student->current_ayah)
                ) {
                    $student->update([
                        'current_surah' => $data['surah'],
                        'current_ayah' => $data['to_ayah'],
                    ]);
                }
            }

            return $record;
        });

        return response()->json(ApiTransformer::memorizationRecord($record), 201);
    }

    private function authorizeCircle(Request $request, Circle $circle): void
    {
        if ($request->user()->role === 'teacher') {
            abort_unless($request->user()->teacher && (int) $circle->teacher_id === (int) $request->user()->teacher->id, 403);
        }
    }

    private function studentsForDate(ClassSession $session)
    {
        return Student::query()->whereHas(
            'enrollments',
            fn ($query) => $query
                ->where('circle_id', $session->circle_id)
                ->whereDate('started_at', '<=', $session->session_date)
                ->where(fn ($ends) => $ends->whereNull('ended_at')->orWhereDate('ended_at', '>=', $session->session_date))
        );
    }
}
