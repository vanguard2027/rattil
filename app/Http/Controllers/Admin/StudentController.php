<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Circle;
use App\Models\Student;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\View\View;

class StudentController extends Controller
{
    public function trashed(): View
    {
        $students = Student::onlyTrashed()->with('user')->latest('deleted_at')->paginate(15);
        return view('admin.students.trashed', compact('students'));
    }

    public function restore(int $student): RedirectResponse
    {
        $record = Student::onlyTrashed()->with('user')->findOrFail($student);
        DB::transaction(function () use ($record) {
            $record->restore();
            $record->user->update(['is_active' => true]);
        });
        return redirect()->route('admin.students.trashed')->with('status', 'تمت استعادة ملف الطالب وتفعيل حسابه.');
    }

    public function bulkRestore(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'student_ids' => ['required', 'array', 'min:1'],
            'student_ids.*' => ['integer', Rule::exists('students', 'id')->whereNotNull('deleted_at')],
        ]);

        $students = Student::onlyTrashed()->with('user')->whereIn('id', $data['student_ids'])->get();

        DB::transaction(function () use ($students) {
            foreach ($students as $student) {
                $student->restore();
                $student->user?->update(['is_active' => true]);
            }
        });

        return redirect()->route('admin.students.trashed')->with('status', 'تمت استعادة '.$students->count().' طلاب وتفعيل حساباتهم.');
    }

    public function forceDelete(int $student, Request $request): RedirectResponse
    {
        $record = Student::onlyTrashed()->with('user')->findOrFail($student);

        DB::transaction(fn () => $this->permanentlyDeleteStudent($record, $request->user()->id));

        return redirect()->route('admin.students.trashed')->with('status', 'تم حذف الطالب نهائياً مع حسابه وسجلاته.');
    }

    public function bulkForceDelete(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'student_ids' => ['required', 'array', 'min:1'],
            'student_ids.*' => ['integer', Rule::exists('students', 'id')->whereNotNull('deleted_at')],
        ]);

        $students = Student::onlyTrashed()->with('user')->whereIn('id', $data['student_ids'])->get();
        $adminId = $request->user()->id;

        DB::transaction(function () use ($students, $adminId) {
            foreach ($students as $student) {
                $this->permanentlyDeleteStudent($student, $adminId);
            }
        });

        return redirect()->route('admin.students.trashed')->with('status', 'تم حذف '.$students->count().' طلاب نهائياً مع حساباتهم وسجلاتهم.');
    }

    private function permanentlyDeleteStudent(Student $student, int $adminId): void
    {
        $userId = $student->user_id;

        DB::table('attendance_adjustments')
            ->whereIn('attendance_record_id', DB::table('attendance_records')->where('student_id', $student->id)->select('id'))
            ->delete();
        DB::table('attendance_records')->where('student_id', $student->id)->delete();
        DB::table('memorization_records')->where('student_id', $student->id)->delete();
        DB::table('student_messages')->where('student_id', $student->id)->delete();
        DB::table('circle_transfers')->where('student_id', $student->id)->delete();
        DB::table('circle_enrollments')->where('student_id', $student->id)->delete();
        DB::table('course_enrollments')->where('student_id', $student->id)->delete();

        $student->forceDelete();

        if ($userId && $userId !== $adminId) {
            DB::table('circle_enrollments')->where('created_by', $userId)->update(['created_by' => $adminId]);
            DB::table('circle_transfers')->where('transferred_by', $userId)->update(['transferred_by' => $adminId]);
            DB::table('attendance_adjustments')->where('changed_by', $userId)->update(['changed_by' => $adminId]);
            User::whereKey($userId)->delete();
        }
    }

    public function index(Request $request): View
    {
        $request->validate(['stage' => ['nullable', 'in:primary,intermediate,secondary']]);

        // Alphabetical by first name, then family name (accessors, so
        // legacy students without stored parts sort by their derived
        // names too); pagination is applied after sorting.
        $all = Student::with(['user', 'activeEnrollment.circle'])
            ->when($request->filled('q'), fn ($query) => $query->searchName($request->q))
            ->when($request->filled('stage'), fn ($query) => $query->where('education_stage', $request->stage))
            ->get()
            ->sortBy(fn (Student $student) => [$student->first_name ?? '', $student->family_name ?? '', $student->id])
            ->values();

        $page = LengthAwarePaginator::resolveCurrentPage();
        $students = new LengthAwarePaginator(
            $all->slice(($page - 1) * 15, 15)->values(),
            $all->count(),
            15,
            $page,
            ['path' => $request->url()]
        );
        $students->withQueryString();

        return view('admin.students.index', compact('students'));
    }

    public function create(): View
    {
        return view('admin.students.form', [
            'student' => new Student,
            'circles' => Circle::where('is_active', true)->orderedByEducationStage()->get(),
            'editing' => false,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $surahs = config('quran.surahs');
        $maxAyah = $surahs[$request->input('current_surah')] ?? 0;

        $data = $request->validate($this->studentNameRules() + [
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

        DB::transaction(function () use ($data) {
            $user = User::create([
                'name' => $this->fullNameFrom($data) ?: $data['username'],
                'username' => $data['username'],
                'password' => $data['password'],
                'role' => User::ROLE_STUDENT,
                'is_active' => (bool) ($data['is_active'] ?? false),
            ]);

            $studentData = collect($data)->only([
                'first_name', 'father_name', 'grandfather_name', 'family_name', 'national_id',
                'phone', 'guardian_phone', 'guardian_phone_country_code', 'education_stage',
                'current_surah', 'current_ayah', 'birth_date', 'address', 'school', 'grade', 'notes',
            ])->all();
            $studentData['tested_juz'] = $data['tested_juz'] ?? [];

            $user->student()->create($studentData);
        });

        return redirect()->route('admin.students.index')->with('status', 'تمت إضافة الطالب وحسابه.');
    }

    public function edit(Student $student): View
    {
        return view('admin.students.form', [
            'student' => $student->load('user'),
            'circles' => Circle::where('is_active', true)->orderedByEducationStage()->get(),
            'editing' => true,
        ]);
    }

    public function show(Student $student): View
    {
        $student->load([
            'user', 'activeEnrollment.circle',
            'messages' => fn ($query) => $query->with('sender')->latest(),
            'transfers' => fn ($query) => $query->with(['fromCircle', 'toCircle'])->latest('transferred_at'),
        ]);

        return view('admin.students.show', compact('student'));
    }

    public function sendMessage(Request $request, Student $student): RedirectResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:160'],
            'body' => ['required', 'string', 'max:5000'],
        ]);

        $student->messages()->create($data + ['sent_by' => $request->user()->id]);

        return back()->with('status', 'تم إرسال الإشعار إلى حساب الطالب.');
    }

    public function sendBulkMessage(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:160'],
            'body' => ['required', 'string', 'max:5000'],
            'student_ids' => ['required', 'array', 'min:1'],
            'student_ids.*' => ['integer', Rule::exists('students', 'id')->whereNull('deleted_at')],
        ]);

        $students = Student::whereIn('id', $data['student_ids'])->get();

        DB::transaction(function () use ($students, $data, $request) {
            foreach ($students as $student) {
                $student->messages()->create([
                    'title' => $data['title'],
                    'body' => $data['body'],
                    'sent_by' => $request->user()->id,
                ]);
            }
        });

        return back()->with('status', 'تم إرسال الإشعار إلى '.$students->count().' طالب.');
    }

    public function update(Request $request, Student $student): RedirectResponse
    {
        $surahs = config('quran.surahs');
        $maxAyah = $surahs[$request->input('current_surah')] ?? 0;

        $data = $request->validate($this->studentNameRules($student->id) + [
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
            $student->user->update(
                collect($data)->only(['username'])->all()
                + ['name' => $this->fullNameFrom($data) ?: $student->user->name, 'is_active' => (bool) ($data['is_active'] ?? false)]
            );

            if (! empty($data['password'])) {
                $student->user->update(['password' => $data['password']]);
            }

            $studentData = collect($data)->only([
                'first_name', 'father_name', 'grandfather_name', 'family_name', 'national_id',
                'phone', 'guardian_phone', 'guardian_phone_country_code', 'education_stage',
                'current_surah', 'current_ayah', 'birth_date', 'address', 'school', 'grade', 'notes',
            ])->all();
            $studentData['tested_juz'] = $data['tested_juz'] ?? [];

            $student->update($studentData);
        });

        return redirect()->route('admin.students.index')->with('status', 'تم تحديث بيانات الطالب.');
    }

    public function destroy(Student $student): RedirectResponse
    {
        DB::transaction(fn () => $this->archiveStudent($student));

        return back()->with('status', 'تم إيقاف حساب الطالب وأرشفة ملفه مع الاحتفاظ بسجلاته.');
    }

    public function bulkDestroy(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'student_ids' => ['required', 'array', 'min:1'],
            'student_ids.*' => ['integer', Rule::exists('students', 'id')->whereNull('deleted_at')],
        ]);

        $students = Student::whereIn('id', $data['student_ids'])->get();

        DB::transaction(function () use ($students) {
            foreach ($students as $student) {
                $this->archiveStudent($student);
            }
        });

        return back()->with('status', 'تمت أرشفة '.$students->count().' طلاب وإيقاف حساباتهم.');
    }

    /**
     * Optional name parts and 9-digit national id (stored as VARCHAR so a
     * leading zero survives). A student can be created with only a
     * username and password; personal data may be completed later.
     * $ignoreStudentId is for updates.
     *
     * @return array<string,array<int,mixed>>
     */
    private function studentNameRules(?int $ignoreStudentId = null): array
    {
        return [
            'first_name' => ['nullable', 'string', 'max:100'],
            'father_name' => ['nullable', 'string', 'max:100'],
            'grandfather_name' => ['nullable', 'string', 'max:100'],
            'family_name' => ['nullable', 'string', 'max:100'],
            'national_id' => ['nullable', 'string', 'regex:/^\d{9}$/', Rule::unique('students', 'national_id')->ignore($ignoreStudentId)],
        ];
    }

    /** @param  array<string,mixed>  $data */
    private function fullNameFrom(array $data): string
    {
        $parts = array_filter([
            trim((string) ($data['first_name'] ?? '')),
            trim((string) ($data['father_name'] ?? '')),
            trim((string) ($data['grandfather_name'] ?? '')),
            trim((string) ($data['family_name'] ?? '')),
        ], fn (string $part) => $part !== '');

        return implode(' ', $parts);
    }

    private function archiveStudent(Student $student): void
    {
        $student->user->update(['is_active' => false]);
        $student->delete();

        foreach ($student->enrollments()->where('status', 'active')->get() as $enrollment) {
            $endDate = max(now()->toDateString(), $enrollment->started_at->toDateString());
            $enrollment->update(['status' => 'withdrawn', 'ended_at' => $endDate]);
        }
    }
}