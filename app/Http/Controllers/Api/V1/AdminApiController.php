<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\AttendanceRecord;
use App\Models\Circle;
use App\Models\CircleEnrollment;
use App\Models\CircleTransfer;
use App\Models\Course;
use App\Models\CourseEnrollment;
use App\Models\MemorizationRecord;
use App\Models\Student;
use App\Models\Teacher;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AdminApiController extends Controller
{
    public function dashboard(): JsonResponse
    {
        return response()->json([
            'student_count' => (int) Student::count(),
            'teacher_count' => (int) Teacher::count(),
            'circle_count' => (int) Circle::where('is_active', true)->count(),
            'course_count' => (int) Course::whereIn('status', ['planned', 'active'])->count(),
        ]);
    }

    public function reports(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
        ]);
        $from = $filters['from'] ?? now()->startOfMonth()->toDateString();
        $to = $filters['to'] ?? now()->toDateString();

        $base = AttendanceRecord::query()->whereHas(
            'session',
            fn ($query) => $query->whereDate('session_date', '>=', $from)->whereDate('session_date', '<=', $to)
        );

        $totals = [
            'sessions' => (int) (clone $base)->distinct('class_session_id')->count('class_session_id'),
            'records' => (int) (clone $base)->count(),
            'present' => (int) (clone $base)->where('status', 'present')->count(),
            'absent' => (int) (clone $base)->where('status', 'absent')->count(),
            'memorization_count' => (int) MemorizationRecord::whereDate('recited_at', '>=', $from)->whereDate('recited_at', '<=', $to)->count(),
        ];

        $students = AttendanceRecord::query()
            ->join('students', 'students.id', '=', 'attendance_records.student_id')
            ->join('users', 'users.id', '=', 'students.user_id')
            ->join('class_sessions', 'class_sessions.id', '=', 'attendance_records.class_session_id')
            ->when(Schema::hasColumn('class_sessions', 'deleted_at'), fn ($query) => $query->whereNull('class_sessions.deleted_at'))
            ->whereDate('class_sessions.session_date', '>=', $from)
            ->whereDate('class_sessions.session_date', '<=', $to)
            ->groupBy('students.id', 'users.name')
            ->orderBy('users.name')
            ->selectRaw("students.id, users.name, COUNT(*) as total, SUM(CASE WHEN attendance_records.status = 'present' THEN 1 ELSE 0 END) as present, SUM(CASE WHEN attendance_records.status = 'absent' THEN 1 ELSE 0 END) as absent")
            ->limit(200)
            ->get()
            ->map(fn ($row) => [
                'id' => (int) $row->id,
                'name' => (string) $row->name,
                'total' => (int) $row->total,
                'present' => (int) $row->present,
                'absent' => (int) $row->absent,
            ])
            ->values()
            ->all();

        return response()->json([
            'from' => $from,
            'to' => $to,
            'totals' => $totals,
            'students' => $students,
        ]);
    }

    // Students
    public function students(Request $request): JsonResponse
    {
        $request->validate(['stage' => ['nullable', 'in:primary,intermediate,secondary']]);

        $students = Student::with(['user', 'activeEnrollment.circle'])
            ->when(
                $request->filled('q'),
                fn ($query) => $query->searchName($request->q)
            )
            ->when($request->filled('stage'), fn ($query) => $query->where('education_stage', $request->stage))
            ->orderByRaw("CASE education_stage WHEN 'primary' THEN 1 WHEN 'intermediate' THEN 2 WHEN 'secondary' THEN 3 ELSE 4 END")
            ->orderBy('id')
            ->get();

        return response()->json($students->map(fn (Student $s) => ApiTransformer::student($s))->values()->all());
    }

    public function trashedStudents(): JsonResponse
    {
        $students = Student::onlyTrashed()->with(['user', 'activeEnrollment.circle'])->latest('deleted_at')->get();

        return response()->json($students->map(fn (Student $s) => ApiTransformer::student($s))->values()->all());
    }

    public function restoreStudent(int $student): JsonResponse
    {
        $record = Student::onlyTrashed()->with('user')->findOrFail($student);
        DB::transaction(function () use ($record) {
            $record->restore();
            $record->user->update(['is_active' => true]);
        });

        return response()->json(['message' => 'تمت استعادة ملف الطالب وتفعيل حسابه.']);
    }

    public function showStudent(Student $student): JsonResponse
    {
        $student->load(['user', 'activeEnrollment.circle', 'messages' => fn ($query) => $query->with('sender')->latest()]);

        return response()->json([
            'student' => ApiTransformer::student($student),
            'messages' => $student->messages->map(fn ($m) => ApiTransformer::studentMessage($m))->values()->all(),
        ]);
    }

    public function storeStudent(Request $request): JsonResponse
    {
        $surahs = config('quran.surahs');
        $maxAyah = $surahs[$request->input('current_surah')] ?? 286;
        $data = $request->validate([
            'name' => ['nullable', 'string', 'max:255'],
            'username' => ['required', 'alpha_dash', 'min:3', 'max:80', 'unique:users,username'],
            'password' => ['required', 'string', 'min:4', 'max:4', 'regex:/^\d{4}$/'],
            'phone' => ['nullable', 'string', 'max:30'],
            'guardian_phone' => ['nullable', 'string', 'max:30'],
            'guardian_phone_country_code' => ['nullable', 'in:+972,+970'],
            'birth_date' => ['nullable', 'date', 'before_or_equal:today'],
            'address' => ['nullable', 'string', 'max:255'],
            'school' => ['nullable', 'string', 'max:255'],
            'grade' => ['nullable', 'string', 'max:50'],
            'education_stage' => ['nullable', 'in:primary,intermediate,secondary'],
            'current_surah' => ['nullable', Rule::in(array_keys($surahs))],
            'current_ayah' => ['nullable', 'integer', 'between:1,'.$maxAyah],
            'tested_juz' => ['nullable', 'array'],
            'tested_juz.*' => ['integer', 'between:1,30', 'distinct'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $student = DB::transaction(function () use ($data) {
            $user = User::create([
                'name' => ! empty($data['name']) ? $data['name'] : $data['username'],
                'username' => $data['username'],
                'password' => $data['password'],
                'role' => User::ROLE_STUDENT,
                'is_active' => (bool) ($data['is_active'] ?? true),
            ]);
            $studentData = collect($data)->only([
                'phone', 'guardian_phone', 'guardian_phone_country_code', 'education_stage',
                'current_surah', 'current_ayah', 'birth_date', 'address', 'school', 'grade', 'notes',
            ])->all();
            $studentData['tested_juz'] = $data['tested_juz'] ?? [];

            return $user->student()->create($studentData);
        });

        return response()->json(ApiTransformer::student($student->fresh()), 201);
    }

    public function updateStudent(Request $request, Student $student): JsonResponse
    {
        $surahs = config('quran.surahs');
        $maxAyah = $surahs[$request->input('current_surah')] ?? 286;
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'username' => ['required', 'alpha_dash', 'min:3', 'max:80', 'unique:users,username,'.$student->user_id],
            'password' => ['nullable', 'string', 'min:4', 'max:4', 'regex:/^\d{4}$/'],
            'phone' => ['nullable', 'string', 'max:30'],
            'guardian_phone' => ['nullable', 'string', 'max:30'],
            'guardian_phone_country_code' => ['nullable', 'in:+972,+970'],
            'birth_date' => ['nullable', 'date', 'before_or_equal:today'],
            'address' => ['nullable', 'string', 'max:255'],
            'school' => ['nullable', 'string', 'max:255'],
            'grade' => ['nullable', 'string', 'max:50'],
            'education_stage' => ['nullable', 'in:primary,intermediate,secondary'],
            'current_surah' => ['nullable', Rule::in(array_keys($surahs))],
            'current_ayah' => ['nullable', 'integer', 'between:1,'.$maxAyah],
            'tested_juz' => ['nullable', 'array'],
            'tested_juz.*' => ['integer', 'between:1,30', 'distinct'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        DB::transaction(function () use ($data, $student) {
            $isActive = (bool) ($data['is_active'] ?? true);
            $student->user->update(collect($data)->only(['name', 'username'])->all() + ['is_active' => $isActive]);
            if (! $isActive) {
                $student->user->tokens()->delete();
            }
            if (! empty($data['password'])) {
                $student->user->update(['password' => $data['password']]);
            }
            $studentData = collect($data)->only([
                'phone', 'guardian_phone', 'guardian_phone_country_code', 'education_stage',
                'current_surah', 'current_ayah', 'birth_date', 'address', 'school', 'grade', 'notes',
            ])->all();
            $studentData['tested_juz'] = $data['tested_juz'] ?? [];
            $student->update($studentData);
        });

        return response()->json(ApiTransformer::student($student->fresh()));
    }

    public function destroyStudent(Student $student): JsonResponse
    {
        DB::transaction(function () use ($student) {
            $student->user->update(['is_active' => false]);
            $student->user->tokens()->delete();
            $student->delete();
            foreach ($student->enrollments()->where('status', 'active')->get() as $enrollment) {
                $endDate = max(now()->toDateString(), $enrollment->started_at->toDateString());
                $enrollment->update(['status' => 'withdrawn', 'ended_at' => $endDate]);
            }
        });

        return response()->json(['message' => 'تم إيقاف حساب الطالب وأرشفة ملفه مع الاحتفاظ بسجلاته.']);
    }

    public function sendStudentMessage(Request $request, Student $student): JsonResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:160'],
            'body' => ['required', 'string', 'max:5000'],
        ]);

        $student->messages()->create($data + ['sent_by' => $request->user()->id]);

        return response()->json(['message' => 'تم إرسال الإشعار إلى حساب الطالب.'], 201);
    }

    // Teachers
    public function teachers(Request $request): JsonResponse
    {
        $teachers = Teacher::with(['user', 'circles'])
            ->when(
                $request->filled('q'),
                fn ($query) => $query->whereHas(
                    'user',
                    fn ($users) => $users->where('name', 'like', '%'.$request->q.'%')->orWhere('username', 'like', '%'.$request->q.'%')
                )
            )
            ->latest()
            ->get();

        return response()->json($teachers->map(fn (Teacher $t) => ApiTransformer::teacher($t))->values()->all());
    }

    public function trashedTeachers(): JsonResponse
    {
        $teachers = Teacher::onlyTrashed()->with(['user', 'circles'])->latest('deleted_at')->get();

        return response()->json($teachers->map(fn (Teacher $t) => ApiTransformer::teacher($t))->values()->all());
    }

    public function restoreTeacher(int $teacher): JsonResponse
    {
        $record = Teacher::onlyTrashed()->with('user')->findOrFail($teacher);
        DB::transaction(function () use ($record) {
            $record->restore();
            $record->user->update(['is_active' => true]);
        });

        return response()->json(['message' => 'تمت استعادة ملف المحفّظ وتفعيل حسابه.']);
    }

    public function storeTeacher(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'username' => ['required', 'alpha_dash', 'min:3', 'max:80', 'unique:users,username'],
            'password' => ['required', 'string', 'min:4', 'max:4', 'regex:/^\d{4}$/'],
            'phone' => ['nullable', 'string', 'max:30'],
            'qualification' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $teacher = DB::transaction(function () use ($data) {
            $user = User::create([
                'name' => $data['name'],
                'username' => $data['username'],
                'password' => $data['password'],
                'role' => User::ROLE_TEACHER,
                'is_active' => (bool) ($data['is_active'] ?? true),
            ]);

            return $user->teacher()->create(collect($data)->only(['phone', 'qualification', 'notes'])->all());
        });

        return response()->json(ApiTransformer::teacher($teacher->fresh()), 201);
    }

    public function updateTeacher(Request $request, Teacher $teacher): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'username' => ['required', 'alpha_dash', 'min:3', 'max:80', 'unique:users,username,'.$teacher->user_id],
            'password' => ['nullable', 'string', 'min:4', 'max:4', 'regex:/^\d{4}$/'],
            'phone' => ['nullable', 'string', 'max:30'],
            'qualification' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        DB::transaction(function () use ($data, $teacher) {
            $isActive = (bool) ($data['is_active'] ?? true);
            $teacher->user->update(collect($data)->only(['name', 'username'])->all() + ['is_active' => $isActive]);
            if (! $isActive) {
                $teacher->user->tokens()->delete();
            }
            if (! empty($data['password'])) {
                $teacher->user->update(['password' => $data['password']]);
            }
            $teacher->update(collect($data)->only(['phone', 'qualification', 'notes'])->all());
        });

        return response()->json(ApiTransformer::teacher($teacher->fresh()));
    }

    public function destroyTeacher(Teacher $teacher): JsonResponse
    {
        DB::transaction(function () use ($teacher) {
            $teacher->user->update(['is_active' => false]);
            $teacher->user->tokens()->delete();
            $teacher->delete();
        });

        return response()->json(['message' => 'تم إيقاف حساب المحفّظ وأرشفة ملفه.']);
    }

    // Circles
    public function circles(Request $request): JsonResponse
    {
        $request->validate(['stage' => ['nullable', Rule::in(array_keys(Circle::EDUCATION_STAGES))]]);

        $circles = Circle::with('teacher.user')
            ->withCount(['enrollments as active_students_count' => fn ($query) => $query->where('status', 'active')->whereNull('ended_at')])
            ->when($request->filled('q'), fn ($query) => $query->where('name', 'like', '%'.$request->q.'%'))
            ->when($request->filled('stage'), fn ($query) => $query->where('education_stage', $request->stage))
            ->orderedByEducationStage()
            ->get();

        return response()->json($circles->map(fn (Circle $c) => ApiTransformer::circle($c))->values()->all());
    }

    public function showCircle(Circle $circle): JsonResponse
    {
        $circle->load([
            'teacher.user',
            'enrollments' => fn ($query) => $query->where('status', 'active')->whereNull('ended_at')->with('student.user'),
        ]);

        $availableStudents = Student::with(['user', 'activeEnrollment.circle'])
            ->when(
                $circle->education_stage,
                fn ($query) => $query->where(fn ($stageQuery) => $stageQuery->where('education_stage', $circle->education_stage)->orWhereNull('education_stage'))
            )
            ->whereDoesntHave('enrollments', fn ($query) => $query->where('status', 'active')->whereNull('ended_at'))
            ->orderBy('id')
            ->get();

        $transferCircles = Circle::with('teacher.user')
            ->withCount(['enrollments as active_students_count' => fn ($query) => $query->where('status', 'active')->whereNull('ended_at')])
            ->where('is_active', true)
            ->where('id', '<>', $circle->id)
            ->orderedByEducationStage()
            ->get();

        $transfers = CircleTransfer::with(['student.user', 'fromCircle', 'toCircle'])
            ->where('to_circle_id', $circle->id)
            ->orWhere('from_circle_id', $circle->id)
            ->latest('transferred_at')
            ->limit(30)
            ->get();

        return response()->json([
            'circle' => ApiTransformer::circle($circle),
            'enrollments' => $circle->enrollments->map(fn ($e) => ApiTransformer::circleEnrollment($e))->values()->all(),
            'available_students' => $availableStudents->map(fn ($s) => ApiTransformer::student($s))->values()->all(),
            'transfer_circles' => $transferCircles->map(fn ($c) => ApiTransformer::circle($c))->values()->all(),
            'transfers' => $transfers->map(fn ($t) => ApiTransformer::circleTransfer($t))->values()->all(),
        ]);
    }

    public function storeCircle(Request $request): JsonResponse
    {
        $circle = Circle::create($this->validatedCircle($request));

        return response()->json(ApiTransformer::circle($circle->fresh()), 201);
    }

    public function updateCircle(Request $request, Circle $circle): JsonResponse
    {
        $circle->update($this->validatedCircle($request));

        return response()->json(ApiTransformer::circle($circle->fresh()));
    }

    public function destroyCircle(Circle $circle): JsonResponse
    {
        if ($circle->enrollments()->where('status', 'active')->whereNull('ended_at')->exists()) {
            throw ValidationException::withMessages(['circle' => 'لا يمكن أرشفة حلقة ما زال فيها طلاب مسجلون. انقل الطلاب أو أنهِ تسجيلهم أولًا.']);
        }
        $circle->update(['is_active' => false]);

        return response()->json(['message' => 'تم إيقاف الحلقة مع الاحتفاظ بسجلاتها.']);
    }

    public function enrollCircle(Request $request, Circle $circle): JsonResponse
    {
        $data = $request->validate([
            'student_ids' => ['required', 'array', 'min:1'],
            'student_ids.*' => ['required', 'integer', 'distinct', Rule::exists('students', 'id')->whereNull('deleted_at')],
            'started_at' => ['required', 'date'],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);
        if (! $circle->is_active) {
            throw ValidationException::withMessages(['circle' => 'لا يمكن تسجيل طالب في حلقة غير نشطة.']);
        }

        $registered = DB::transaction(function () use ($data, $circle, $request) {
            $registered = 0;
            foreach ($data['student_ids'] as $studentId) {
                $student = Student::whereKey($studentId)->lockForUpdate()->firstOrFail();
                if ($circle->education_stage && $student->education_stage && $circle->education_stage !== $student->education_stage) {
                    throw ValidationException::withMessages(['student_ids' => 'تتضمن القائمة طالبًا مرحلته لا تطابق مرحلة الحلقة.']);
                }
                if ($student->activeEnrollment()->lockForUpdate()->first()) {
                    throw ValidationException::withMessages(['student_ids' => 'أحد الطلاب المحددين مسجل بالفعل في حلقة نشطة.']);
                }
                $student->enrollments()->create([
                    'circle_id' => $circle->id,
                    'started_at' => $data['started_at'],
                    'status' => 'active',
                    'created_by' => $request->user()->id,
                ]);
                CircleTransfer::create([
                    'student_id' => $student->id,
                    'from_circle_id' => null,
                    'to_circle_id' => $circle->id,
                    'transferred_at' => $data['started_at'],
                    'transferred_by' => $request->user()->id,
                    'reason' => $data['reason'] ?? null,
                ]);
                $registered++;
            }

            return $registered;
        });

        return response()->json([
            'message' => $registered ? "تم تسجيل {$registered} طالب في الحلقة." : 'لم يتم تسجيل طلاب جدد.',
        ]);
    }

    public function transferCircleStudent(Request $request, Circle $circle, int $student): JsonResponse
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

            $endDate = Carbon::parse($data['started_at'])->subDay()->toDateString();
            $current->update(['ended_at' => $endDate, 'status' => 'transferred']);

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

        return response()->json(['message' => 'تم نقل الطالب إلى الحلقة الجديدة وحفظ النقل في السجل.']);
    }

    public function removeCircleStudent(Circle $circle, int $student): JsonResponse
    {
        DB::transaction(function () use ($circle, $student) {
            Student::whereKey($student)->lockForUpdate()->firstOrFail();
            $enrollment = $circle->enrollments()
                ->where('status', 'active')
                ->whereNull('ended_at')
                ->where('student_id', $student)
                ->lockForUpdate()
                ->firstOrFail();
            $endDate = max(now()->toDateString(), $enrollment->started_at->toDateString());
            $enrollment->update(['status' => 'withdrawn', 'ended_at' => $endDate]);
        });

        return response()->json(['message' => 'تمت إزالة الطالب من الحلقة مع الاحتفاظ بسجل تسجيله.']);
    }

    // Courses
    public function courses(Request $request): JsonResponse
    {
        $courses = Course::withCount(['enrollments as enrollments_count' => fn ($query) => $query->where('status', 'active')])
            ->when($request->filled('q'), fn ($query) => $query->where('name', 'like', '%'.$request->q.'%'))
            ->latest()
            ->get();

        return response()->json($courses->map(fn (Course $c) => ApiTransformer::course($c))->values()->all());
    }

    public function showCourse(Course $course): JsonResponse
    {
        $course->load(['enrollments' => fn ($query) => $query->where('status', 'active')->with(['student.user', 'course'])]);

        $availableStudents = Student::with(['user', 'activeEnrollment.circle'])
            ->when(
                $course->education_stage,
                fn ($query) => $query->where(fn ($stageQuery) => $stageQuery->where('education_stage', $course->education_stage)->orWhereNull('education_stage'))
            )
            ->whereDoesntHave('courseEnrollments', fn ($query) => $query->where('course_id', $course->id)->where('status', 'active'))
            ->orderBy('id')
            ->get();

        return response()->json([
            'course' => ApiTransformer::course($course),
            'enrollments' => $course->enrollments->map(fn ($e) => ApiTransformer::courseEnrollment($e))->values()->all(),
            'available_students' => $availableStudents->map(fn ($s) => ApiTransformer::student($s))->values()->all(),
        ]);
    }

    public function storeCourse(Request $request): JsonResponse
    {
        $course = Course::create($this->validatedCourse($request));

        return response()->json(ApiTransformer::course($course->fresh()), 201);
    }

    public function updateCourse(Request $request, Course $course): JsonResponse
    {
        $course->update($this->validatedCourse($request));

        return response()->json(ApiTransformer::course($course->fresh()));
    }

    public function destroyCourse(Course $course): JsonResponse
    {
        $course->update(['status' => 'cancelled']);

        return response()->json(['message' => 'تم إلغاء الدورة مع الاحتفاظ بسجلاتها.']);
    }

    public function enrollCourse(Request $request, Course $course): JsonResponse
    {
        $data = $request->validate([
            'student_ids' => ['required', 'array', 'min:1'],
            'student_ids.*' => ['required', 'integer', 'distinct', Rule::exists('students', 'id')->whereNull('deleted_at')],
            'enrolled_at' => ['required', 'date'],
        ]);
        if (in_array($course->status, ['completed', 'cancelled'], true)) {
            throw ValidationException::withMessages(['course' => 'لا يمكن التسجيل في دورة مكتملة أو ملغاة.']);
        }

        $registered = DB::transaction(function () use ($data, $course) {
            $registered = 0;
            foreach ($data['student_ids'] as $studentId) {
                $student = Student::whereKey($studentId)->lockForUpdate()->firstOrFail();
                if ($course->education_stage && $student->education_stage && $course->education_stage !== $student->education_stage) {
                    throw ValidationException::withMessages(['student_ids' => 'تتضمن القائمة طالبًا مرحلته لا تطابق الفئة المستهدفة للدورة.']);
                }
                $enrollment = CourseEnrollment::firstOrNew(['course_id' => $course->id, 'student_id' => $student->id]);
                if ($enrollment->exists && $enrollment->status === 'active') {
                    continue;
                }
                $enrollment->fill(['enrolled_at' => $data['enrolled_at'], 'status' => 'active'])->save();
                $registered++;
            }

            return $registered;
        });

        return response()->json([
            'message' => $registered ? "تم تسجيل {$registered} طالب في الدورة." : 'الطلاب المحددون مسجلون بالفعل في الدورة.',
        ]);
    }

    public function unenrollCourse(Course $course, int $enrollment): JsonResponse
    {
        $record = CourseEnrollment::where('course_id', $course->id)->where('status', 'active')->findOrFail($enrollment);
        $record->update(['status' => 'withdrawn']);

        return response()->json(['message' => 'تمت إزالة الطالب من الدورة.']);
    }

    private function validatedCircle(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'teacher_id' => ['nullable', Rule::exists('teachers', 'id')->whereNull('deleted_at')],
            'education_stage' => ['nullable', Rule::in(array_keys(Circle::EDUCATION_STAGES))],
            'study_days' => ['nullable', 'array'],
            'study_days.*' => ['string', Rule::in(Circle::WEEK_DAYS)],
            'notes' => ['nullable', 'string', 'max:2000'],
            'is_active' => ['nullable', 'boolean'],
        ]);
        if (! empty($data['teacher_id']) && ! Teacher::whereKey($data['teacher_id'])->whereHas('user', fn ($query) => $query->where('is_active', true))->exists()) {
            throw ValidationException::withMessages(['teacher_id' => 'اختر محفّظًا نشطًا.']);
        }

        $data['study_days'] = implode('، ', $data['study_days'] ?? []);

        return $data + ['is_active' => $request->boolean('is_active', true)];
    }

    private function validatedCourse(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:3000'],
            'trainer_name' => ['nullable', 'string', 'max:255'],
            'education_stage' => ['nullable', Rule::in(array_keys(Course::EDUCATION_STAGES))],
            'starts_on' => ['nullable', 'date'],
            'ends_on' => ['nullable', 'date', 'after_or_equal:starts_on'],
            'meeting_count' => ['nullable', 'integer', 'min:1', 'max:1000'],
            'status' => ['required', Rule::in(['planned', 'active', 'completed', 'cancelled'])],
        ]);
    }
}
