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

    public function index(Request $request): View
    {
        $request->validate(['stage' => ['nullable', 'in:primary,intermediate,secondary']]);

        $students = Student::with(['user', 'activeEnrollment.circle'])
            ->when($request->filled('q'), fn ($query) => $query->whereHas('user', fn ($users) => $users->where('name', 'like', '%'.$request->q.'%')->orWhere('username', 'like', '%'.$request->q.'%')))
            ->when($request->filled('stage'), fn ($query) => $query->where('education_stage', $request->stage))
            ->orderByRaw("CASE education_stage WHEN 'primary' THEN 1 WHEN 'intermediate' THEN 2 WHEN 'secondary' THEN 3 ELSE 4 END")
            ->orderBy('id')
            ->paginate(15)->withQueryString();

        return view('admin.students.index', compact('students'));
    }

    public function create(): View { return view('admin.students.form', ['student' => new Student, 'circles' => Circle::where('is_active', true)->orderedByEducationStage()->get(), 'editing' => false]); }

    public function store(Request $request): RedirectResponse
    {
        $surahs = config('quran.surahs');
        $maxAyah = $surahs[$request->input('current_surah')] ?? 286;
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'], 'username' => ['required', 'alpha_dash', 'min:3', 'max:80', 'unique:users,username'],
            'password' => ['required', 'string', 'min:12'], 'phone' => ['nullable', 'string', 'max:30'], 'guardian_phone' => ['nullable', 'string', 'max:30'],
            'birth_date' => ['nullable', 'date', 'before_or_equal:today'], 'education_stage' => ['nullable', 'in:primary,intermediate,secondary'],
            'current_surah' => ['nullable', Rule::in(array_keys($surahs))], 'current_ayah' => ['nullable', 'integer', 'between:1,'.$maxAyah],
            'tested_juz' => ['nullable', 'array'], 'tested_juz.*' => ['integer', 'between:1,30', 'distinct'],
            'notes' => ['nullable', 'string', 'max:2000'], 'is_active' => ['nullable', 'boolean'],
        ]);
        DB::transaction(function () use ($data) {
            $user = User::create(['name' => $data['name'], 'username' => $data['username'], 'password' => $data['password'], 'role' => User::ROLE_STUDENT, 'is_active' => (bool) ($data['is_active'] ?? false)]);
            $studentData = collect($data)->only(['phone', 'guardian_phone', 'education_stage', 'current_surah', 'current_ayah', 'birth_date', 'notes'])->all();
            $studentData['tested_juz'] = $data['tested_juz'] ?? [];
            $user->student()->create($studentData);
        });

        return redirect()->route('admin.students.index')->with('status', 'تمت إضافة الطالب وحسابه.');
    }

    public function edit(Student $student): View
    {
        return view('admin.students.form', ['student' => $student->load('user'), 'circles' => Circle::where('is_active', true)->orderedByEducationStage()->get(), 'editing' => true]);
    }

    public function update(Request $request, Student $student): RedirectResponse
    {
        $surahs = config('quran.surahs');
        $maxAyah = $surahs[$request->input('current_surah')] ?? 286;
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'], 'username' => ['required', 'alpha_dash', 'min:3', 'max:80', 'unique:users,username,'.$student->user_id],
            'password' => ['nullable', 'string', 'min:12'], 'phone' => ['nullable', 'string', 'max:30'], 'guardian_phone' => ['nullable', 'string', 'max:30'],
            'birth_date' => ['nullable', 'date', 'before_or_equal:today'], 'education_stage' => ['nullable', 'in:primary,intermediate,secondary'],
            'current_surah' => ['nullable', Rule::in(array_keys($surahs))], 'current_ayah' => ['nullable', 'integer', 'between:1,'.$maxAyah],
            'tested_juz' => ['nullable', 'array'], 'tested_juz.*' => ['integer', 'between:1,30', 'distinct'],
            'notes' => ['nullable', 'string', 'max:2000'], 'is_active' => ['nullable', 'boolean'],
        ]);
        DB::transaction(function () use ($data, $student) {
            $student->user->update(collect($data)->only(['name', 'username'])->all() + ['is_active' => (bool) ($data['is_active'] ?? false)]);
            if (! empty($data['password'])) $student->user->update(['password' => $data['password']]);
            $studentData = collect($data)->only(['phone', 'guardian_phone', 'education_stage', 'current_surah', 'current_ayah', 'birth_date', 'notes'])->all();
            $studentData['tested_juz'] = $data['tested_juz'] ?? [];
            $student->update($studentData);
        });

        return redirect()->route('admin.students.index')->with('status', 'تم تحديث بيانات الطالب.');
    }

    public function destroy(Student $student): RedirectResponse
    {
        DB::transaction(function () use ($student) {
            $student->user->update(['is_active' => false]);
            $student->delete();
            foreach ($student->enrollments()->where('status', 'active')->get() as $enrollment) {
                $endDate = max(now()->toDateString(), $enrollment->started_at->toDateString());
                $enrollment->update(['status' => 'withdrawn', 'ended_at' => $endDate]);
            }
        });

        return back()->with('status', 'تم إيقاف حساب الطالب وأرشفة ملفه مع الاحتفاظ بسجلاته.');
    }
}
