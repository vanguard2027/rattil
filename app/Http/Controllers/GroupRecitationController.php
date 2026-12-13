<?php

namespace App\Http\Controllers;

use App\Models\Circle;
use App\Models\ClassSession;
use App\Models\Student;
use App\Services\GroupRecitationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class GroupRecitationController extends Controller
{
    public function __construct(private readonly GroupRecitationService $recitation)
    {
    }

    /** Expected-range preview (no writes) for the given students/pages. */
    public function preview(Request $request, ClassSession $attendance): JsonResponse
    {
        $this->authorizeCircle($request, $attendance->circle);
        $data = $this->validatePayload($request);

        $results = [];
        foreach ($data['students'] as $item) {
            $student = Student::find($item['student_id']);
            if (! $student) {
                $results[] = ['student_id' => (int) $item['student_id'], 'status' => GroupRecitationService::STATUS_FAILED, 'message' => 'الطالب غير موجود.'];
                continue;
            }
            $results[] = $this->recitation->previewFor(
                $attendance,
                $student,
                (int) ($item['pages'] ?? 1),
                $this->manualFrom($item),
            );
        }

        return response()->json(['students' => $results]);
    }

    /**
     * Save group recitation for the submitted students. Each student is
     * saved independently: a failure for one never rolls back the others,
     * and attendance records are never modified here.
     */
    public function store(Request $request, ClassSession $attendance): JsonResponse
    {
        $this->authorizeCircle($request, $attendance->circle);

        if ($attendance->status !== 'approved') {
            return response()->json([
                'message' => 'التسميع الجماعي متاح فقط بعد اعتماد سجل الحضور.',
                'students' => [],
            ], 422);
        }

        $data = $this->validatePayload($request);

        $results = [];
        foreach ($data['students'] as $item) {
            $student = Student::find($item['student_id']);
            if (! $student) {
                $results[] = ['student_id' => (int) $item['student_id'], 'status' => GroupRecitationService::STATUS_FAILED, 'message' => 'الطالب غير موجود.'];
                continue;
            }
            $results[] = $this->recitation->saveFor(
                $attendance,
                $student,
                (int) ($item['pages'] ?? 1),
                $this->manualFrom($item),
            );
        }

        $saved = collect($results)->where('status', GroupRecitationService::STATUS_SAVED)->count();
        $failed = collect($results)->where('status', GroupRecitationService::STATUS_FAILED)->count();

        return response()->json([
            'message' => $failed > 0
                ? "تم حفظ تسميع {$saved} طالب، وتعذر حفظ {$failed}. يمكنك إعادة المحاولة للفاشلين فقط."
                : "تم حفظ تسميع {$saved} طالب.",
            'saved_count' => $saved,
            'failed_count' => $failed,
            'students' => $results,
        ]);
    }

    /**
     * @return array<string,mixed>
     */
    private function validatePayload(Request $request): array
    {
        return $request->validate([
            'students' => ['required', 'array', 'min:1'],
            'students.*.student_id' => ['required', 'integer', 'exists:students,id'],
            'students.*.pages' => ['nullable', 'integer', 'min:0', 'max:604'],
            'students.*.from_surah_number' => ['nullable', 'integer', 'min:1', 'max:114'],
            'students.*.from_ayah' => ['nullable', 'integer', 'min:1'],
            'students.*.to_surah_number' => ['nullable', 'integer', 'min:1', 'max:114'],
            'students.*.to_ayah' => ['nullable', 'integer', 'min:1'],
        ]);
    }

    /**
     * @param  array<string,mixed>  $item
     * @return array{from_surah_number:int,from_ayah:int,to_surah_number:int,to_ayah:int}|null
     */
    private function manualFrom(array $item): ?array
    {
        $fields = ['from_surah_number', 'from_ayah', 'to_surah_number', 'to_ayah'];
        foreach ($fields as $field) {
            if (! isset($item[$field]) || $item[$field] === '' || $item[$field] === null) {
                return null;
            }
        }

        return [
            'from_surah_number' => (int) $item['from_surah_number'],
            'from_ayah' => (int) $item['from_ayah'],
            'to_surah_number' => (int) $item['to_surah_number'],
            'to_ayah' => (int) $item['to_ayah'],
        ];
    }

    private function authorizeCircle(Request $request, Circle $circle): void
    {
        if ($request->user()->role === 'teacher') {
            abort_unless($request->user()->teacher && (int) $circle->teacher_id === (int) $request->user()->teacher->id, 403);
        }
    }
}
