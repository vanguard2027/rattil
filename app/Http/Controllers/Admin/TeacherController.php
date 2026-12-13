<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Teacher;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class TeacherController extends Controller
{
    public function trashed(): View
    {
        $teachers = Teacher::onlyTrashed()->with(['user', 'circles'])->latest('deleted_at')->paginate(15);
        return view('admin.teachers.trashed', compact('teachers'));
    }

    public function restore(int $teacher): RedirectResponse
    {
        $record = Teacher::onlyTrashed()->with('user')->findOrFail($teacher);
        DB::transaction(function () use ($record) {
            $record->restore();
            $record->user->update(['is_active' => true]);
        });
        return redirect()->route('admin.teachers.trashed')->with('status', 'تمت استعادة ملف المحفّظ وتفعيل حسابه.');
    }

    public function bulkRestore(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'teacher_ids' => ['required', 'array', 'min:1'],
            'teacher_ids.*' => ['integer', Rule::exists('teachers', 'id')->whereNotNull('deleted_at')],
        ]);

        $teachers = Teacher::onlyTrashed()->with('user')->whereIn('id', $data['teacher_ids'])->get();

        DB::transaction(function () use ($teachers) {
            foreach ($teachers as $teacher) {
                $teacher->restore();
                $teacher->user?->update(['is_active' => true]);
            }
        });

        return redirect()->route('admin.teachers.trashed')->with('status', 'تمت استعادة '.$teachers->count().' محفظين وتفعيل حساباتهم.');
    }

    public function forceDelete(int $teacher, Request $request): RedirectResponse
    {
        $record = Teacher::onlyTrashed()->with('user')->findOrFail($teacher);

        DB::transaction(fn () => $this->permanentlyDeleteTeacher($record, $request->user()->id));

        return redirect()->route('admin.teachers.trashed')->with('status', 'تم حذف المحفّظ نهائياً مع حسابه وسجلات الحفظ الخاصة به.');
    }

    public function bulkForceDelete(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'teacher_ids' => ['required', 'array', 'min:1'],
            'teacher_ids.*' => ['integer', Rule::exists('teachers', 'id')->whereNotNull('deleted_at')],
        ]);

        $teachers = Teacher::onlyTrashed()->with('user')->whereIn('id', $data['teacher_ids'])->get();
        $adminId = $request->user()->id;

        DB::transaction(function () use ($teachers, $adminId) {
            foreach ($teachers as $teacher) {
                $this->permanentlyDeleteTeacher($teacher, $adminId);
            }
        });

        return redirect()->route('admin.teachers.trashed')->with('status', 'تم حذف '.$teachers->count().' محفظين نهائياً مع حساباتهم وسجلات الحفظ الخاصة بهم.');
    }

    private function permanentlyDeleteTeacher(Teacher $teacher, int $adminId): void
    {
        $userId = $teacher->user_id;

        DB::table('memorization_records')->where('teacher_id', $teacher->id)->delete();
        DB::table('circles')->where('teacher_id', $teacher->id)->update(['teacher_id' => null]);

        $teacher->forceDelete();

        if ($userId && $userId !== $adminId) {
            DB::table('circle_enrollments')->where('created_by', $userId)->update(['created_by' => $adminId]);
            DB::table('circle_transfers')->where('transferred_by', $userId)->update(['transferred_by' => $adminId]);
            DB::table('attendance_adjustments')->where('changed_by', $userId)->update(['changed_by' => $adminId]);
            User::whereKey($userId)->delete();
        }
    }

    public function index(Request $request): View
    {
        $teachers = Teacher::with(['user', 'circles'])->when($request->filled('q'), fn ($query) => $query->whereHas('user', fn ($users) => $users->where('name', 'like', '%'.$request->q.'%')->orWhere('username', 'like', '%'.$request->q.'%')))->latest()->paginate(15)->withQueryString();
        return view('admin.teachers.index', compact('teachers'));
    }

    public function create(): View { return view('admin.teachers.form', ['teacher' => new Teacher, 'editing' => false]); }

    public function show(Teacher $teacher): View
    {
        $teacher->load(['user', 'circles']);
        return view('admin.teachers.show', ['teacher' => $teacher]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate($this->personalRules() + ['name' => ['nullable', 'string', 'max:255'], 'username' => ['required', 'alpha_dash', 'min:3', 'max:80', 'unique:users,username'], 'password' => ['required', 'string', 'min:4', 'max:4', 'regex:/^\d{4}$/', ], 'phone' => ['nullable', 'string', 'max:30'], 'qualification' => ['nullable', 'string', 'max:255'], 'notes' => ['nullable', 'string', 'max:2000']]);
        DB::transaction(function () use ($data) {
            $user = User::create(['name' => $this->fullNameFrom($data) ?: ($data['name'] ?? $data['username']), 'username' => $data['username'], 'password' => $data['password'], 'role' => User::ROLE_TEACHER, 'is_active' => true]);
            $user->teacher()->create(collect($data)->only(['first_name', 'father_name', 'grandfather_name', 'family_name', 'national_id', 'birth_date', 'phone', 'qualification', 'notes'])->all());
        });
        return redirect()->route('admin.teachers.index')->with('status', 'تمت إضافة المحفّظ وحسابه.');
    }

    public function edit(Teacher $teacher): View { return view('admin.teachers.form', ['teacher' => $teacher->load('user'), 'editing' => true]); }

    public function update(Request $request, Teacher $teacher): RedirectResponse
    {
        $data = $request->validate($this->personalRules($teacher->id) + ['name' => ['nullable', 'string', 'max:255'], 'username' => ['required', 'alpha_dash', 'min:3', 'max:80', 'unique:users,username,'.$teacher->user_id], 'password' => ['nullable', 'string', 'min:4', 'max:4', 'regex:/^\d{4}$/', ], 'phone' => ['nullable', 'string', 'max:30'], 'qualification' => ['nullable', 'string', 'max:255'], 'notes' => ['nullable', 'string', 'max:2000'], 'is_active' => ['nullable', 'boolean']]);
        DB::transaction(function () use ($data, $teacher) {
            $teacher->user->update(collect($data)->only(['username'])->all() + ['name' => $this->fullNameFrom($data) ?: ($data['name'] ?? $teacher->user->name), 'is_active' => (bool) ($data['is_active'] ?? false)]);
            if (! empty($data['password'])) $teacher->user->update(['password' => $data['password']]);
            $teacher->update(collect($data)->only(['first_name', 'father_name', 'grandfather_name', 'family_name', 'national_id', 'birth_date', 'phone', 'qualification', 'notes'])->all());
        });
        return redirect()->route('admin.teachers.index')->with('status', 'تم تحديث بيانات المحفّظ.');
    }

    public function destroy(Teacher $teacher): RedirectResponse
    {
        DB::transaction(fn () => $this->archiveTeacher($teacher));

        return back()->with('status', 'تم إيقاف حساب المحفّظ وأرشفة ملفه.');
    }

    public function bulkDestroy(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'teacher_ids' => ['required', 'array', 'min:1'],
            'teacher_ids.*' => ['integer', Rule::exists('teachers', 'id')->whereNull('deleted_at')],
        ]);

        $teachers = Teacher::whereIn('id', $data['teacher_ids'])->get();

        DB::transaction(function () use ($teachers) {
            foreach ($teachers as $teacher) {
                $this->archiveTeacher($teacher);
            }
        });

        return back()->with('status', 'تمت أرشفة '.$teachers->count().' محفظين وإيقاف حساباتهم.');
    }

    /**
     * Optional teacher personal data: four-part name, 9-digit national id
     * (VARCHAR, unique) and birth date. All may stay empty at creation.
     *
     * @return array<string,array<int,mixed>>
     */
    private function personalRules(?int $ignoreTeacherId = null): array
    {
        return [
            'first_name' => ['nullable', 'string', 'max:100'],
            'father_name' => ['nullable', 'string', 'max:100'],
            'grandfather_name' => ['nullable', 'string', 'max:100'],
            'family_name' => ['nullable', 'string', 'max:100'],
            'national_id' => ['nullable', 'string', 'regex:/^\d{9}$/', Rule::unique('teachers', 'national_id')->ignore($ignoreTeacherId)],
            'birth_date' => ['nullable', 'date', 'before_or_equal:today'],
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

    private function archiveTeacher(Teacher $teacher): void
    {
        $teacher->user->update(['is_active' => false]);
        $teacher->delete();
    }
}
