<?php

namespace Tests\Feature;

use App\Models\AttendanceRecord;
use App\Models\Circle;
use App\Models\ClassSession;
use App\Models\MemorizationRecord;
use App\Models\QuranPage;
use App\Models\Student;
use App\Models\StudentWeeklyReport;
use App\Models\Teacher;
use App\Models\User;
use App\Services\QuranCatalog;
use App\Services\WeeklyReportService;
use Carbon\Carbon;
use Database\Seeders\QuranPagesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WeeklyFollowupTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Teacher $teacher;

    private Student $student;

    private Circle $circle;

    private Carbon $week1Monday;

    private QuranCatalog $catalog;

    private WeeklyReportService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->catalog = app(QuranCatalog::class);
        $this->service = app(WeeklyReportService::class);
        // Two Saturday-start weeks in the past so generated reports are deterministic.
        // (Property name kept for brevity; it is the Saturday week start.)
        $this->week1Monday = now()->startOfWeek(Carbon::SATURDAY)->subWeeks(2)->startOfDay();

        $this->admin = User::factory()->create(['role' => User::ROLE_ADMIN, 'username' => 'weekly-admin']);
        $teacherUser = User::factory()->create(['role' => User::ROLE_TEACHER, 'username' => 'weekly-teacher']);
        $this->teacher = Teacher::create(['user_id' => $teacherUser->id]);
        $studentUser = User::factory()->create(['role' => User::ROLE_STUDENT, 'username' => 'weekly-student']);
        $this->student = Student::create(['user_id' => $studentUser->id]);
        $this->circle = Circle::create(['name' => 'حلقة المتابعة', 'teacher_id' => $this->teacher->id, 'is_active' => true]);
        $this->student->enrollments()->create([
            'circle_id' => $this->circle->id,
            'started_at' => $this->week1Monday->copy()->subWeek()->toDateString(),
            'status' => 'active',
            'created_by' => $this->admin->id,
        ]);
    }

    private function recordPage(int $page, string $date, string $type = 'memorization', ?int $teacherId = null): void
    {
        foreach ($this->catalog->pageSurahSegments($page) as [$surahNumber, $surahName, $from, $to]) {
            MemorizationRecord::create([
                'student_id' => $this->student->id,
                'teacher_id' => $teacherId ?? $this->teacher->id,
                'circle_id' => $this->circle->id,
                'recited_at' => $date,
                'record_type' => $type,
                'surah' => $surahName,
                'from_ayah' => $from,
                'to_ayah' => $to,
            ]);
        }
    }

    private function record(string $surah, int $from, int $to, string $date, string $type = 'memorization'): void
    {
        MemorizationRecord::create([
            'student_id' => $this->student->id,
            'teacher_id' => $this->teacher->id,
            'circle_id' => $this->circle->id,
            'recited_at' => $date,
            'record_type' => $type,
            'surah' => $surah,
            'from_ayah' => $from,
            'to_ayah' => $to,
        ]);
    }

    private function day(int $offsetFromWeek1): string
    {
        return $this->week1Monday->copy()->addDays($offsetFromWeek1)->toDateString();
    }

    public function test_quran_pages_seeder_inserts_all_604_pages(): void
    {
        $this->seed(QuranPagesSeeder::class);

        $this->assertDatabaseCount('quran_pages', 604);
        $this->assertDatabaseHas('quran_pages', [
            'page_number' => 604,
            'start_surah_number' => 112,
            'end_surah_number' => 114,
            'end_ayah' => 6,
            'juz_number' => 30,
        ]);
        $this->assertSame(604, QuranPage::count());
    }

    public function test_teacher_sets_minimum_and_it_persists_and_board_shows_reverse_start(): void
    {
        $this->actingAs($this->teacher->user)
            ->put(route('weekly-minimums.update', $this->student), ['weekly_minimum_pages' => 2])
            ->assertRedirect(route('weekly-minimums.index'));

        $this->assertSame(2, $this->student->fresh()->weekly_minimum_pages);

        $this->actingAs($this->teacher->user)
            ->get(route('weekly-reports.index', ['week_of' => $this->week1Monday->toDateString()]))
            ->assertOk()
            ->assertSee($this->student->fresh()->short_name)
            ->assertSee('الناس')
            ->assertSee('صفحة 604');
    }

    public function test_generate_counts_only_fully_completed_pages_once_and_excludes_revision(): void
    {
        $this->service->setMinimumPages($this->student, 2);

        // Complete page 604 inside week 1, then recite the same ayahs again
        // (overlap must not double-count), and revise page 603 (must not count).
        $this->recordPage(604, $this->day(1));
        $this->record('الناس', 1, 6, $this->day(2));
        $this->recordPage(603, $this->day(3), 'revision');

        [$report, $wasNew] = $this->service->generate($this->student, $this->day(0));

        $this->assertTrue($wasNew);
        $this->assertSame('الناس', $report->start_surah);
        $this->assertSame(1, $report->start_ayah);
        $this->assertSame(604, $report->start_page);
        $this->assertSame(30, $report->start_juz);
        $this->assertSame([604], $report->completed_pages);
        $this->assertSame(1, $report->completed_page_count);
        $this->assertSame(15, $report->new_ayahs_count);
        $this->assertSame(2, $report->minimum_pages);
        $this->assertSame(2, $report->target_page_count);
        $this->assertNotNull($report->target_surah);
        $this->assertSame(50.0, $report->progress_percent);
        $this->assertSame(1, $report->remaining_pages);
        $this->assertSame(StudentWeeklyReport::RESULT_BELOW_MINIMUM, $report->week_result);
        $this->assertSame(StudentWeeklyReport::STATUS_PENDING_APPROVAL, $report->status);
    }

    public function test_partial_page_does_not_count_until_fully_recited(): void
    {
        $this->service->setMinimumPages($this->student, 1);
        $this->record('الناس', 1, 6, $this->day(1)); // only part of page 604

        $preview = $this->service->preview($this->student, $this->day(0));
        $this->assertSame(0, $preview->completed_page_count);
        $this->assertSame([], $preview->completed_pages ?? []);

        $this->record('الفلق', 1, 5, $this->day(2));
        $this->record('الإخلاص', 1, 4, $this->day(2));

        $preview = $this->service->preview($this->student, $this->day(0));
        $this->assertSame([604], $preview->completed_pages);
        $this->assertSame(StudentWeeklyReport::RESULT_MET_MINIMUM, $preview->week_result);
    }

    public function test_exceeding_the_minimum_is_reported(): void
    {
        $this->service->setMinimumPages($this->student, 1);
        $this->recordPage(604, $this->day(1));
        $this->recordPage(603, $this->day(2));

        $preview = $this->service->preview($this->student, $this->day(0));

        $this->assertSame(2, $preview->completed_page_count);
        $this->assertSame(200.0, $preview->progress_percent);
        $this->assertSame(0, $preview->remaining_pages);
        $this->assertSame(StudentWeeklyReport::RESULT_EXCEEDED_MINIMUM, $preview->week_result);
    }

    public function test_frontier_advances_to_next_week_start_and_target_follows_path(): void
    {
        $this->service->setMinimumPages($this->student, 1);
        $this->recordPage(604, $this->day(1));
        $this->recordPage(603, $this->day(2));

        $week2 = $this->day(7);
        $preview = $this->service->preview($this->student, $week2);

        // Path order after pages 604+603 is surah 108 on page 602 (not page 605).
        $this->assertSame(108, $preview->start_surah_number);
        $this->assertSame(602, $preview->start_page);
        $this->assertSame(0, $preview->completed_page_count);

        // Target: one newly completed page along the path from the frontier.
        $this->assertSame(1, $preview->target_page_count);
        $this->assertNotNull($preview->target_page);
    }

    public function test_attendance_and_commitment_are_counted_for_the_week_only(): void
    {
        $this->service->setMinimumPages($this->student, 1);
        foreach ([[0, 'present'], [2, 'absent'], [4, 'present']] as [$offset, $status]) {
            $session = ClassSession::create([
                'circle_id' => $this->circle->id,
                'session_date' => $this->day($offset),
                'status' => 'approved',
                'approved_by' => $this->admin->id,
                'approved_at' => now(),
            ]);
            AttendanceRecord::create(['class_session_id' => $session->id, 'student_id' => $this->student->id, 'status' => $status]);
        }
        // Previous week session must not leak into this week.
        $old = ClassSession::create([
            'circle_id' => $this->circle->id,
            'session_date' => $this->day(-1),
            'status' => 'approved',
            'approved_by' => $this->admin->id,
            'approved_at' => now(),
        ]);
        AttendanceRecord::create(['class_session_id' => $old->id, 'student_id' => $this->student->id, 'status' => 'absent']);

        $preview = $this->service->preview($this->student, $this->day(0));

        $this->assertSame(2, $preview->attendance_present_days);
        $this->assertSame(1, $preview->attendance_absent_days);
        $this->assertSame(StudentWeeklyReport::COMMITMENT_ACCEPTABLE, $preview->commitment_evaluation);
    }

    public function test_approval_freezes_report_and_notes_are_kept(): void
    {
        $this->service->setMinimumPages($this->student, 2);
        $this->recordPage(604, $this->day(1));
        [$report] = $this->service->generate($this->student, $this->day(0));

        $this->actingAs($this->teacher->user)
            ->post(route('weekly-reports.approve', $report), ['teacher_notes' => 'أداء طيب، واصل.'])
            ->assertRedirect(route('weekly-reports.show', $report));

        $report->refresh();
        $this->assertSame(StudentWeeklyReport::STATUS_APPROVED, $report->status);
        $this->assertSame($this->teacher->user->id, $report->approved_by);
        $this->assertNotNull($report->approved_at);
        $this->assertSame('أداء طيب، واصل.', $report->teacher_notes);
        $this->assertSame([604], $report->completed_pages);

        // A backdated recitation must not rewrite the approved snapshot.
        $this->recordPage(603, $this->day(2));
        $this->service->refresh($report);
        $this->assertSame([604], $report->completed_pages);

        $this->actingAs($this->teacher->user)
            ->post(route('weekly-reports.refresh', $report))
            ->assertSessionHasErrors('report');
    }

    public function test_teacher_scope_and_student_role_cannot_touch_others(): void
    {
        $otherTeacherUser = User::factory()->create(['role' => User::ROLE_TEACHER, 'username' => 'weekly-other-teacher']);
        $otherTeacher = Teacher::create(['user_id' => $otherTeacherUser->id]);

        $this->actingAs($otherTeacher->user)
            ->put(route('weekly-minimums.update', $this->student), ['weekly_minimum_pages' => 5])
            ->assertNotFound();
        $this->assertNull($this->student->fresh()->weekly_minimum_pages);

        $this->actingAs($otherTeacher->user)
            ->get(route('weekly-reports.index', ['week_of' => $this->day(0)]))
            ->assertOk()
            ->assertDontSee($this->student->fresh()->short_name);

        $this->actingAs($this->student->user)
            ->get(route('weekly-minimums.index'))
            ->assertForbidden();
        $this->actingAs($this->student->user)
            ->get(route('weekly-reports.index'))
            ->assertForbidden();

        // Admin may set the minimum for any student.
        $this->actingAs($this->admin)
            ->put(route('weekly-minimums.update', $this->student), ['weekly_minimum_pages' => 3])
            ->assertRedirect(route('weekly-minimums.index'));
        $this->assertSame(3, $this->student->fresh()->weekly_minimum_pages);
    }

    public function test_student_web_plan_page_shows_current_week_and_history(): void
    {
        $this->service->setMinimumPages($this->student, 2);
        $this->recordPage(604, $this->day(1));
        [$report] = $this->service->generate($this->student, $this->day(0));
        $this->service->approve($report, $this->teacher->user, 'ملاحظة المحفّظ');

        $this->actingAs($this->student->user)
            ->get(route('student.weekly-plan'))
            ->assertOk()
            ->assertSee('خطة الحفظ الأسبوعية')
            ->assertSee('ملاحظة المحفّظ')
            ->assertSee($report->week_start->format('Y-m-d'));
    }

    public function test_weekly_api_flow_and_compatibility(): void
    {
        $teacherToken = $this->teacher->user->createToken('test')->plainTextToken;
        $studentToken = $this->student->user->createToken('test')->plainTextToken;

        // Teacher sets minimum via the new additive endpoint.
        $this->withToken($teacherToken)
            ->putJson('/api/v1/weekly-minimums/'.$this->student->id, ['weekly_minimum_pages' => 1])
            ->assertOk()
            ->assertJsonPath('weekly_minimum_pages', 1);

        // Existing memorization endpoint still works exactly as before.
        foreach ($this->catalog->pageSurahSegments(604) as [$surahNumber, $surahName, $from, $to]) {
            $this->withToken($teacherToken)->postJson('/api/v1/memorization', [
                'student_id' => $this->student->id,
                'circle_id' => $this->circle->id,
                'recited_at' => $this->day(1),
                'record_type' => 'memorization',
                'surah' => $surahName,
                'from_ayah' => $from,
                'to_ayah' => $to,
            ])->assertCreated()->assertJsonStructure(['id', 'student_id', 'surah', 'from_ayah', 'to_ayah']);
        }

        // Generate the weekly report for the fixed past week.
        $generate = $this->withToken($teacherToken)->postJson('/api/v1/weekly-reports/generate', [
            'student_id' => $this->student->id,
            'week_of' => $this->day(0),
        ])->assertCreated()
            ->assertJsonPath('completed_page_count', 1)
            ->assertJsonPath('week_result', StudentWeeklyReport::RESULT_MET_MINIMUM)
            ->assertJsonPath('status', StudentWeeklyReport::STATUS_PENDING_APPROVAL)
            ->assertJsonPath('start_position.surah', 'الناس')
            ->assertJsonPath('start_position.page', 604);

        $reportId = $generate->json('id');

        $this->withToken($teacherToken)
            ->postJson("/api/v1/weekly-reports/{$reportId}/approve", ['teacher_notes' => 'معتمد عبر API'])
            ->assertOk()
            ->assertJsonPath('status', StudentWeeklyReport::STATUS_APPROVED)
            ->assertJsonPath('teacher_notes', 'معتمد عبر API');

        $this->withToken($teacherToken)
            ->postJson("/api/v1/weekly-reports/{$reportId}/refresh")
            ->assertUnprocessable();

        // Student consumes own plan/history; teacher endpoints stay forbidden.
        // (Forget cached guard user after switching tokens, like ApiV1Test does.)
        $this->app['auth']->forgetGuards();
        $this->withToken($studentToken)
            ->getJson('/api/v1/student/weekly-plan')
            ->assertOk()
            ->assertJsonPath('weekly_minimum_pages', 1)
            ->assertJsonStructure(['current_week' => ['week_start', 'week_end', 'minimum_pages'], 'history'])
            ->assertJsonPath('history.0.status', StudentWeeklyReport::STATUS_APPROVED);

        $this->withToken($studentToken)->getJson('/api/v1/weekly-reports')->assertForbidden();
        $this->withToken($studentToken)
            ->putJson('/api/v1/weekly-minimums/'.$this->student->id, ['weekly_minimum_pages' => 9])
            ->assertForbidden();

        // Existing student dashboard keeps all previous keys (additive weekly_plan only).
        $this->withToken($studentToken)
            ->getJson('/api/v1/student/dashboard')
            ->assertOk()
            ->assertJsonStructure([
                'student', 'unread_notifications_count', 'active_circle',
                'present_count', 'absent_count', 'attendance_records',
                'memorization_records', 'course_enrollments', 'weekly_plan',
            ])
            ->assertJsonCount(3, 'memorization_records');
    }

    public function test_other_teacher_cannot_use_weekly_api_for_foreign_student(): void
    {
        $otherTeacherUser = User::factory()->create(['role' => User::ROLE_TEACHER, 'username' => 'weekly-api-other']);
        $otherTeacher = Teacher::create(['user_id' => $otherTeacherUser->id]);
        $otherToken = $otherTeacher->user->createToken('test')->plainTextToken;

        $this->withToken($otherToken)
            ->putJson('/api/v1/weekly-minimums/'.$this->student->id, ['weekly_minimum_pages' => 4])
            ->assertNotFound();

        $this->withToken($otherToken)
            ->postJson('/api/v1/weekly-reports/generate', ['student_id' => $this->student->id, 'week_of' => $this->day(0)])
            ->assertNotFound();

        $this->withToken($otherToken)
            ->getJson('/api/v1/weekly-reports?week_of='.$this->day(0))
            ->assertOk()
            ->assertJsonPath('reports', []);
    }

    public function test_start_comes_from_students_own_records_mid_path_not_path_default(): void
    {
        $this->service->setMinimumPages($this->student, 1);
        // Approved records only in the middle of the path (surah 67), none at its beginning.
        $this->record('الملك', 1, 12, $this->day(-2));

        $preview = $this->service->preview($this->student, $this->day(0));

        $this->assertSame(67, $preview->start_surah_number);
        $this->assertSame(13, $preview->start_ayah);
        $this->assertSame($this->catalog->pageOf(67, 13), $preview->start_page);
        $this->assertSame(29, $preview->start_juz);
    }

    public function test_start_uses_actual_coverage_not_latest_record_and_ignores_revision_and_unapproved(): void
    {
        $this->service->setMinimumPages($this->student, 1);
        // Chronologically last memorization record ends at 114:3, but an earlier
        // record already covered 114:4-6, so the furthest covered ayah is 114:6.
        $this->record('الناس', 4, 6, $this->day(-3));
        $this->record('الناس', 1, 3, $this->day(-2));
        // Revision far ahead on the path must not move the new-memorization start.
        $this->record('الملك', 1, 12, $this->day(-1), 'revision');
        // Unapproved records must not move it either.
        MemorizationRecord::create([
            'student_id' => $this->student->id,
            'teacher_id' => $this->teacher->id,
            'circle_id' => $this->circle->id,
            'recited_at' => $this->day(-1),
            'record_type' => 'memorization',
            'surah' => 'الفاتحة',
            'from_ayah' => 1,
            'to_ayah' => 7,
            'status' => 'draft',
        ]);

        $preview = $this->service->preview($this->student, $this->day(0));

        $this->assertSame(113, $preview->start_surah_number);
        $this->assertSame(1, $preview->start_ayah);
    }

    public function test_start_falls_back_to_stored_current_position_only_without_records(): void
    {
        $this->service->setMinimumPages($this->student, 1);
        $this->student->update(['current_surah' => 'الملك', 'current_ayah' => 12]);

        $preview = $this->service->preview($this->student, $this->day(0));

        $this->assertSame(67, $preview->start_surah_number);
        $this->assertSame(13, $preview->start_ayah);
    }

    public function test_student_without_records_or_position_starts_at_path_beginning(): void
    {
        $preview = $this->service->preview($this->student, $this->day(0));

        $this->assertSame(114, $preview->start_surah_number);
        $this->assertSame(1, $preview->start_ayah);
        $this->assertSame(604, $preview->start_page);
    }

    public function test_approved_report_snapshot_unchanged_when_student_position_changes(): void
    {
        $this->service->setMinimumPages($this->student, 2);
        $this->recordPage(604, $this->day(1));
        [$report] = $this->service->generate($this->student, $this->day(0));
        $this->service->approve($report, $this->teacher->user);

        $this->student->update(['current_surah' => 'الملك', 'current_ayah' => 12]);
        $this->record('الملك', 1, 12, $this->day(2));
        $this->service->refresh($report);
        $report->refresh();

        $this->assertSame(114, $report->start_surah_number);
        $this->assertSame(604, $report->start_page);
        $this->assertSame([604], $report->completed_pages);
    }

    public function test_student_form_shows_automatic_page_and_rejects_ayah_without_surah(): void
    {
        $this->actingAs($this->admin)
            ->get(route('admin.students.create'))
            ->assertOk()
            ->assertSee('رقم صفحة المصحف (تلقائي)')
            ->assertSee('current_page_display');
        $this->actingAs($this->admin)
            ->get(route('admin.students.edit', $this->student))
            ->assertOk()
            ->assertSee('رقم صفحة المصحف (تلقائي)');

        $this->student->update(['current_surah' => 'الملك', 'current_ayah' => 12]);
        $this->actingAs($this->admin)
            ->get(route('admin.students.edit', $this->student))
            ->assertOk()
            ->assertSee('value="'.$this->catalog->pageOf(67, 12).'"', false);

        // Ayah without a surah is a contradictory position and must be rejected.
        $this->actingAs($this->admin)
            ->post(route('admin.students.store'), [
                'first_name' => 'طالب', 'father_name' => 'بلا', 'grandfather_name' => 'سورة', 'family_name' => 'الحديث', 'national_id' => '200000001',
                'username' => 'student-no-surah',
                'password' => '1234',
                'current_ayah' => 5,
            ])
            ->assertSessionHasErrors('current_ayah');
        $this->assertDatabaseMissing('users', ['username' => 'student-no-surah']);

        // Valid position is stored as before; the edit form derives its page (2:255 -> page 42).
        $this->actingAs($this->admin)
            ->post(route('admin.students.store'), [
                'first_name' => 'طالب', 'father_name' => 'الصفحة', 'grandfather_name' => 'الأول', 'family_name' => 'الحديث', 'national_id' => '200000002',
                'username' => 'student-page',
                'password' => '1234',
                'current_surah' => 'البقرة',
                'current_ayah' => 255,
            ])
            ->assertRedirect(route('admin.students.index'));
        $created = Student::whereHas('user', fn ($users) => $users->where('username', 'student-page'))->firstOrFail();
        $this->assertDatabaseHas('students', ['id' => $created->id, 'current_surah' => 'البقرة', 'current_ayah' => 255]);

        $this->actingAs($this->admin)
            ->get(route('admin.students.edit', $created))
            ->assertOk()
            ->assertSee('value="42"', false);
    }

    public function test_student_api_includes_derived_current_page_additively(): void
    {
        $this->student->update(['current_surah' => 'الملك', 'current_ayah' => 12]);
        $this->app['auth']->forgetGuards();
        $token = $this->student->user->createToken('test')->plainTextToken;

        $this->withToken($token)
            ->getJson('/api/v1/student/dashboard')
            ->assertOk()
            ->assertJsonPath('student.current_surah', 'الملك')
            ->assertJsonPath('student.current_page', $this->catalog->pageOf(67, 12));
    }
}
