<?php

namespace App\Http\Controllers;

use App\Models\Circle;
use App\Models\CircleEnrollment;
use App\Models\MemorizationRecord;
use App\Models\Student;
use App\Models\Teacher;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class MemorizationController extends Controller
{
    public function index(Request $request): View
    {
        $archived = $request->boolean('archived');
        $records = MemorizationRecord::with(['student.user', 'teacher.user', 'circle'])
            ->when($archived, fn ($query) => $query->onlyTrashed())
            ->when($request->user()->role === 'teacher', fn ($query) => $query->where('teacher_id', $request->user()->teacher?->id))
            ->orderByDesc('updated_at')->orderByDesc('created_at')->orderByDesc('id')
            ->paginate(20)->withQueryString();
        return view('memorization.index', compact('records', 'archived'));
    }

    /** Archive (soft delete) a memorization record; the row and its links are kept. */
    public function archive(Request $request, MemorizationRecord $record): RedirectResponse
    {
        $this->authorizeRecord($request, $record);
        $record->delete();

        return redirect()->route('memorization.index')->with('status', 'تمت أرشفة سجل التسميع.');
    }

    /** Restore an archived memorization record. Active records cannot be restored twice. */
    public function restore(Request $request, int $record): RedirectResponse
    {
        $existing = MemorizationRecord::onlyTrashed()->findOrFail($record);
        $this->authorizeRecord($request, $existing);
        $existing->restore();

        return redirect()->route('memorization.index')->with('status', 'تمت استعادة سجل التسميع.');
    }

    private function authorizeRecord(Request $request, MemorizationRecord $record): void
    {
        if ($request->user()->role === 'teacher') {
            $teacherId = $record->teacher_id ?? $record->circle?->teacher_id;
            abort_unless($teacherId && $request->user()->teacher && (int) $teacherId === (int) $request->user()->teacher->id, 403);
        }
    }

    public function create(Request $request): View
    {
        $circles = Circle::with('enrollments.student.user')->where('is_active', true)->when($request->user()->role === 'teacher', fn ($query) => $query->where('teacher_id', $request->user()->teacher?->id))->orderedByEducationStage()->get();
        $students = Student::with('user')->when($request->user()->role === 'teacher', fn ($query) => $query->whereHas('activeEnrollment.circle', fn ($circlesQuery) => $circlesQuery->where('teacher_id', $request->user()->teacher?->id)))->orderBy('id')->get();
        $teachers = $request->user()->role === 'admin' ? Teacher::with('user')->get() : collect();
        return view('memorization.create', compact('circles', 'students', 'teachers'));
    }

    public function previous(Request $request): JsonResponse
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
                'ayah' => $student->current_ayah,
            ],
            'ranges' => $previous->map(fn ($record) => [
                'from' => $record->from_ayah,
                'to' => $record->to_ayah,
                'date' => $record->recited_at->format('Y-m-d'),
            ])->values(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'student_id' => ['required', Rule::exists('students', 'id')->whereNull('deleted_at')], 'circle_id' => ['nullable', 'exists:circles,id'], 'recited_at' => ['required', 'date', 'before_or_equal:today'],
            'record_type' => ['required', Rule::in(['memorization', 'revision'])], 'surah' => ['required', Rule::in(array_keys(config('quran.surahs')))], 'from_ayah' => ['required', 'integer', 'min:1'],
            'to_ayah' => ['required', 'integer', 'gte:from_ayah'], 'amount' => ['nullable', 'string', 'max:100'], 'notes' => ['nullable', 'string', 'max:2000'],
            'teacher_id' => ['nullable', Rule::exists('teachers', 'id')->whereNull('deleted_at')],
        ]);
        $user = $request->user();
        if ($user->role === 'teacher') {
            $teacher = $user->teacher;
            if (! $teacher || ! $data['circle_id']) throw ValidationException::withMessages(['circle_id' => 'اختر حلقة مسندة إليك.']);
            $circle = Circle::whereKey($data['circle_id'])->where('teacher_id', $teacher->id)->firstOrFail();
            $enrolled = Student::whereKey($data['student_id'])->whereHas('enrollments', fn ($query) => $query->where('circle_id', $circle->id)->whereDate('started_at', '<=', $data['recited_at'])->where(fn ($ends) => $ends->whereNull('ended_at')->orWhereDate('ended_at', '>=', $data['recited_at'])))->exists();
            if (! $enrolled) throw ValidationException::withMessages(['student_id' => 'الطالب ليس مسجلًا في الحلقة بتاريخ التسميع.']);
            $data['teacher_id'] = $teacher->id;
        } else {
            $data['teacher_id'] = $data['teacher_id'] ?? null;
            if (! $data['teacher_id'] || ! Teacher::whereKey($data['teacher_id'])->whereHas('user', fn ($query) => $query->where('is_active', true))->exists()) throw ValidationException::withMessages(['teacher_id' => 'حدد محفّظًا نشطًا مرتبطًا بالتسميع.']);
        }

        $maxAyah = config('quran.surahs')[$data['surah']];
        if ($data['to_ayah'] > $maxAyah) {
            throw ValidationException::withMessages(['to_ayah' => 'رقم الآية يتجاوز آخر آية في السورة المختارة.']);
        }

        if (empty($data['circle_id'])) {
            $data['circle_id'] = CircleEnrollment::query()
                ->where('student_id', $data['student_id'])
                ->whereDate('started_at', '<=', $data['recited_at'])
                ->where(fn ($ends) => $ends->whereNull('ended_at')->orWhereDate('ended_at', '>=', $data['recited_at']))
                ->orderByDesc('started_at')
                ->value('circle_id');
        }

        MemorizationRecord::create($data);

        if ($data['record_type'] === 'memorization') {
            $student = Student::findOrFail($data['student_id']);
            $surahNames = array_keys(config('quran.surahs'));
            $newSurahPosition = array_search($data['surah'], $surahNames, true);
            $currentSurahPosition = array_search($student->current_surah, $surahNames, true);
            if ($student->current_surah === null || $currentSurahPosition === false || $newSurahPosition > $currentSurahPosition || ($newSurahPosition === $currentSurahPosition && $data['to_ayah'] >= (int) $student->current_ayah)) {
                $student->update(['current_surah' => $data['surah'], 'current_ayah' => $data['to_ayah']]);
            }
        }
        return redirect()->route('memorization.index')->with('status', 'تم حفظ سجل التسميع.');
    }
}
