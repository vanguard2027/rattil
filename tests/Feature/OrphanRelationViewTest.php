<?php

namespace Tests\Feature;

use App\Models\MemorizationRecord;
use App\Models\Student;
use App\Models\Teacher;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Pagination\LengthAwarePaginator;
use Tests\TestCase;

/**
 * Regression: a teacher/student row whose user row is missing (e.g. after a
 * DB sync import) used to crash the memorization pages with
 * "Attempt to read property user on null". Views must render a fallback.
 */
class OrphanRelationViewTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        // Direct view renders bypass ShareErrorsFromSession middleware.
        view()->share('errors', new \Illuminate\Support\ViewErrorBag);
    }

    public function test_memorization_index_renders_when_teacher_or_student_user_is_missing(): void
    {
        $this->actingAs(User::factory()->create(['role' => User::ROLE_ADMIN, 'username' => 'orphan-admin']));

        $student = new Student();
        $student->id = 42;
        $student->setRelation('user', null);

        $teacher = new Teacher();
        $teacher->id = 43;
        $teacher->setRelation('user', null);

        $record = new MemorizationRecord([
            'recited_at' => now()->toDateString(),
            'record_type' => 'memorization',
            'surah' => 'الناس',
            'from_ayah' => 1,
            'to_ayah' => 6,
        ]);
        $record->setRelation('student', $student);
        $record->setRelation('teacher', $teacher);

        $paginator = new LengthAwarePaginator([$record], 1, 20, 1);
        $paginator->setPath('/memorization');

        $html = view('memorization.index', ['records' => $paginator])->render();

        $this->assertStringContainsString('الناس', $html);
        $this->assertStringContainsString('—', $html);
    }

    public function test_memorization_create_renders_fallback_labels_for_missing_users(): void
    {
        $this->actingAs(User::factory()->create(['role' => User::ROLE_ADMIN, 'username' => 'orphan-admin-2']));

        $student = new Student();
        $student->id = 42;
        $student->setRelation('user', null);

        $teacher = new Teacher();
        $teacher->id = 43;
        $teacher->setRelation('user', null);

        $html = view('memorization.create', [
            'students' => collect([$student]),
            'circles' => collect(),
            'teachers' => collect([$teacher]),
        ])->render();

        $this->assertStringContainsString('طالب #42', $html);
        $this->assertStringContainsString('محفّظ #43', $html);
    }
}
