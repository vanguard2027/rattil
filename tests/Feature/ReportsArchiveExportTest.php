<?php

namespace Tests\Feature;

use App\Models\AttendanceRecord;
use App\Models\Circle;
use App\Models\ClassSession;
use App\Models\CircleEnrollment;
use App\Models\MemorizationRecord;
use App\Models\Student;
use App\Models\Teacher;
use App\Models\User;
use App\Services\CircleExportService;
use App\Services\GroupRecitationService;
use App\Services\MonthlyReportService;
use App\Services\WeeklyReportService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ReportsArchiveExportTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create(['role' => User::ROLE_ADMIN, 'username' => 'rae-admin']);
    }

    private function makeTeacher(string $username, array $parts = []): Teacher
    {
        $user = User::factory()->create(['role' => User::ROLE_TEACHER, 'username' => $username, 'name' => $username]);

        return Teacher::create(['user_id' => $user->id] + $parts);
    }

    private function makeStudent(string $username, array $parts = [], ?string $name = null): Student
    {
        $user = User::factory()->create(['role' => User::ROLE_STUDENT, 'username' => $username, 'name' => $name ?? $username]);

        $student = Student::create(['user_id' => $user->id] + $parts);
        if ($name !== null && $parts === []) {
            $student->forceFill(['first_name' => $name])->saveQuietly();
        }

        return $student;
    }

    private function enroll(Student $student, Circle $circle, string $startedAt = '2026-12-01'): void
    {
        $student->enrollments()->create([
            'circle_id' => $circle->id,
            'started_at' => $startedAt,
            'status' => 'active',
            'created_by' => $this->admin->id,
        ]);
    }

    private function memorization(Student $student, Teacher $teacher, ?int $circleId, string $date, array $overrides = []): MemorizationRecord
    {
        return MemorizationRecord::create(array_merge([
            'student_id' => $student->id,
            'teacher_id' => $teacher->id,
            'circle_id' => $circleId,
            'recited_at' => $date,
            'record_type' => 'memorization',
            'surah' => 'الناس',
            'from_ayah' => 1,
            'to_ayah' => 6,
            'amount' => 'صفحة',
            'status' => 'approved',
        ], $overrides));
    }

    private function makeSession(Circle $circle, string $date, string $status = 'draft'): ClassSession
    {
        return ClassSession::create([
            'circle_id' => $circle->id,
            'session_date' => $date,
            'status' => $status,
        ]);
    }

    public function test_export_includes_legacy_null_circle_memorization_and_only_selected_sections(): void
    {
        $teacherA = $this->makeTeacher('rae-exp-ta');
        $teacherB = $this->makeTeacher('rae-exp-tb');
        $circleA = Circle::create(['name' => 'حلقة التصدير الأولى', 'teacher_id' => $teacherA->id, 'is_active' => true]);
        $circleB = Circle::create(['name' => 'حلقة التصدير الثانية', 'teacher_id' => $teacherB->id, 'is_active' => true]);
        $studentA = $this->makeStudent('rae-exp-sa', ['first_name' => 'ليث', 'family_name' => 'عابد'], 'ليث عابد');
        $studentB = $this->makeStudent('rae-exp-sb', ['first_name' => 'رامي', 'family_name' => 'سليم'], 'رامي سليم');
        $this->enroll($studentA, $circleA);
        $this->enroll($studentB, $circleB);

        // Legacy row: circle_id and class_session_id are both null.
        $legacy = $this->memorization($studentA, $teacherA, null, '2026-12-05');

        $service = app(CircleExportService::class);

        $onlyMemorization = $service->dataset('center', null, null, null, ['memorization']);
        $this->assertSame(['الحفظ والتسميع'], array_column($onlyMemorization['sections'], 'title'));
        $rows = $onlyMemorization['sections'][0]['rows'];
        $this->assertCount(1, $rows);
        $this->assertContains('حلقة التصدير الأولى', $rows[0]);

        $single = $service->dataset('circle', $circleA->id, null, null, ['memorization', 'students']);
        $this->assertSame(['الطلاب', 'الحفظ والتسميع'], array_column($single['sections'], 'title'));
        $this->assertCount(1, $single['sections'][1]['rows']);

        $other = $service->dataset('circle', $circleB->id, null, null, ['memorization']);
        $this->assertCount(0, $other['sections'][0]['rows']);

        // New rows saved without an explicit circle derive it from the enrollment.
        $this->actingAs($this->admin)
            ->post(route('memorization.store'), [
                'student_id' => $studentA->id,
                'teacher_id' => $teacherA->id,
                'recited_at' => '2026-12-06',
                'record_type' => 'memorization',
                'surah' => 'العلق',
                'from_ayah' => 1,
                'to_ayah' => 2,
            ])->assertRedirect(route('memorization.index'));
        $this->assertSame($circleA->id, MemorizationRecord::where('surah', 'العلق')->value('circle_id'));
        $this->assertNotNull($legacy->fresh());

        // HTTP subset export still produces a real PDF.
        $response = $this->actingAs($this->admin)->get(route('admin.circles.export', [
            'scope' => 'circle', 'circle_id' => $circleA->id, 'sections' => ['memorization'],
        ]));
        $response->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', $response->getContent());
    }

    public function test_weekly_expected_registered_pair_progresses_3_0_to_3_3(): void
    {
        $teacher = $this->makeTeacher('rae-week-teacher');
        $student = $this->makeStudent('rae-week-student');
        $circle = Circle::create([
            'name' => 'حلقة ثلاثة أيام', 'teacher_id' => $teacher->id,
            'study_days' => 'السبت، الاثنين، الأربعاء', 'is_active' => true,
        ]);
        $this->enroll($student, $circle);

        $weekly = app(WeeklyReportService::class);
        [$weekStart, $weekEnd] = $weekly->weekBounds('2026-12-09');
        $dates = $circle->scheduledWeekDates($weekStart, $weekEnd);
        $this->assertCount(3, $dates);

        $this->assertSame(3, $weekly->expectedScheduledDays($circle, $weekStart, $weekEnd));
        $this->assertSame(0, $weekly->registeredSessionsCount($circle->id, $weekStart, $weekEnd));

        [$report] = $weekly->generate($student, '2026-12-09');
        $this->actingAs($teacher->user)->get(route('weekly-reports.show', $report))
            ->assertOk()->assertSee('أيام الدوام / اللقاءات المسجلة:</strong> 3/0', false);

        foreach ($dates as $index => $date) {
            $this->makeSession($circle, $date->toDateString());
            $this->assertSame($index + 1, $weekly->registeredSessionsCount($circle->id, $weekStart, $weekEnd));

            [$report] = $weekly->generate($student, '2026-12-09');
            $this->actingAs($teacher->user)->get(route('weekly-reports.show', $report))
                ->assertOk()->assertSee('أيام الدوام / اللقاءات المسجلة:</strong> 3/'.($index + 1), false);
        }
    }

    public function test_monthly_expected_days_follow_circle_settings_and_registered_sessions_match_weekly(): void
    {
        $teacher = $this->makeTeacher('rae-month-teacher');
        $teacherB = $this->makeTeacher('rae-month-teacher-b');
        $circle = Circle::create([
            'name' => 'حلقة ستة أيام', 'teacher_id' => $teacher->id,
            'study_days' => 'السبت، الاثنين، الأربعاء', 'is_active' => true,
        ]);
        $circleB = Circle::create([
            'name' => 'حلقة يوم واحد', 'teacher_id' => $teacherB->id,
            'study_days' => 'الأحد', 'is_active' => true,
        ]);
        $student = $this->makeStudent('rae-month-student');
        $studentB = $this->makeStudent('rae-month-student-b');
        $this->enroll($student, $circle);
        $this->enroll($studentB, $circleB);

        // Independent expected-days computation for December 2026.
        $expectedDecember = 0;
        for ($day = Carbon::create(2026, 12, 1); $day->month === 12; $day->addDay()) {
            if (in_array(Circle::WEEK_DAYS[$day->dayOfWeek], ['السبت', 'الاثنين', 'الأربعاء'], true)) {
                $expectedDecember++;
            }
        }
        $this->assertSame(13, $expectedDecember);

        $scheduledDates = [];
        for ($day = Carbon::create(2026, 12, 1); $day->month === 12; $day->addDay()) {
            if (in_array(Circle::WEEK_DAYS[$day->dayOfWeek], ['السبت', 'الاثنين', 'الأربعاء'], true)) {
                $scheduledDates[] = $day->toDateString();
            }
        }
        foreach (array_slice($scheduledDates, 0, 9) as $date) {
            $this->makeSession($circle, $date);
        }
        // Cross-month protection: a November session belongs to November
        // and a January one to January (each session counts once, in the
        // month of its real date; the DB also forbids a second session
        // for the same circle and date).
        $this->makeSession($circle, '2026-11-30');
        $this->makeSession($circle, '2027-01-02');

        $monthly = app(MonthlyReportService::class);
        $row = $monthly->forStudent($student, 2026, 12);
        $this->assertSame(13, $row['circle_expected_days']);
        $this->assertSame(9, $row['circle_registered_sessions']);
        $this->assertSame(1, $monthly->forStudent($student, 2026, 11)['circle_registered_sessions']);

        $rowB = $monthly->forStudent($studentB, 2026, 12);
        $this->assertSame(4, $rowB['circle_expected_days']);
        $this->assertSame(0, $rowB['circle_registered_sessions']);

        // Weekly/monthly consistency: the Dec 5 week contributes exactly the
        // three scheduled meetings of that week to both reports.
        $weekly = app(WeeklyReportService::class);
        [$weekStart, $weekEnd] = $weekly->weekBounds('2026-12-09');
        $this->assertSame(3, $weekly->expectedScheduledDays($circle, $weekStart, $weekEnd));
        $this->assertSame(3, $weekly->registeredSessionsCount($circle->id, $weekStart, $weekEnd));
    }

    public function test_monthly_index_is_simplified_and_shows_the_expected_registered_pair(): void
    {
        $teacher = $this->makeTeacher('rae-simple-teacher');
        $circle = Circle::create([
            'name' => 'حلقة التبسيط', 'teacher_id' => $teacher->id,
            'study_days' => 'السبت، الاثنين، الأربعاء', 'is_active' => true,
        ]);
        $student = $this->makeStudent('rae-simple-student', ['first_name' => 'سامر', 'family_name' => 'حبيب'], 'سامر حبيب');
        $this->enroll($student, $circle);
        $this->makeSession($circle, '2026-12-05');

        $this->actingAs($this->admin)
            ->get(route('reports.index', ['year' => 2026, 'month' => 12]))
            ->assertOk()
            ->assertSee('أيام الدوام المتوقعة / اللقاءات المسجلة')
            ->assertSee('13/1')
            ->assertSee('ملخص الحفظ والتسميع')
            ->assertDontSee('نسبة تحقيق الهدف')
            ->assertDontSee('موضع الحفظ الحالي')
            ->assertDontSee('متوسط تحقيق الأهداف');
    }

    public function test_old_attendance_records_with_missing_relations_open_without_errors(): void
    {
        $teacher = $this->makeTeacher('rae-old-teacher');
        $circle = Circle::create(['name' => 'حلقة قديمة', 'teacher_id' => $teacher->id, 'is_active' => true]);
        $student = $this->makeStudent('rae-old-student', ['first_name' => 'منير', 'family_name' => 'سعد'], 'منير سعد');
        $this->enroll($student, $circle);
        $session = $this->makeSession($circle, '2026-12-05', 'approved');
        AttendanceRecord::create(['class_session_id' => $session->id, 'student_id' => $student->id, 'status' => 'present']);
        $this->memorization($student, $teacher, null, '2026-12-05');

        // Relations disappear (soft-deleted student and circle).
        $student->delete();
        $circle->delete();

        $this->actingAs($this->admin)->get(route('attendance.index'))
            ->assertOk()->assertSee('غير محدد');

        $this->actingAs($this->admin)->get(route('attendance.show', $session))
            ->assertOk()
            ->assertSee('غير محدد')
            ->assertSee('طالب غير محدد');

        $this->actingAs($teacher->user)->get(route('attendance.show', $session))
            ->assertForbidden();

        $this->actingAs($this->admin)->get(route('memorization.index'))
            ->assertOk()->assertSee('غير محدد');
    }

    public function test_recitation_summary_uses_only_approved_records_and_never_marks_presence_as_recited(): void
    {
        $teacher = $this->makeTeacher('rae-rec-teacher');
        $circle = Circle::create(['name' => 'حلقة التسميع', 'teacher_id' => $teacher->id, 'is_active' => true]);
        $studentA = $this->makeStudent('rae-rec-a', ['first_name' => 'آدم', 'family_name' => 'رضوان'], 'آدم رضوان');
        $studentB = $this->makeStudent('rae-rec-b', ['first_name' => 'بلال', 'family_name' => 'حمدان'], 'بلال حمدان');
        $studentC = $this->makeStudent('rae-rec-c', ['first_name' => 'كريم', 'family_name' => 'ناصر'], 'كريم ناصر');
        foreach ([$studentA, $studentB, $studentC] as $student) {
            $this->enroll($student, $circle);
        }

        // A already completed page 604 before this session.
        $this->memorization($studentA, $teacher, $circle->id, '2026-11-20');

        $session = $this->makeSession($circle, '2026-12-05', 'approved');
        foreach ([[$studentA, 'present'], [$studentB, 'present'], [$studentC, 'absent']] as [$student, $status]) {
            AttendanceRecord::create(['class_session_id' => $session->id, 'student_id' => $student->id, 'status' => $status]);
        }

        // B recites through the group flow; A has only an unapproved
        // same-day record, which must not count as recited.
        $saved = app(GroupRecitationService::class)->saveFor($session, $studentB, 1);
        $this->assertSame(GroupRecitationService::STATUS_SAVED, $saved['status']);
        $this->memorization($studentA, $teacher, $circle->id, '2026-12-05', [
            'surah' => 'الفاتحة', 'from_ayah' => 1, 'to_ayah' => 1, 'status' => 'pending',
        ]);

        $summary = collect(app(GroupRecitationService::class)->recitationSummaryForSession($session))
            ->keyBy(fn ($row) => (int) $row['student']->id);

        $this->assertFalse($summary[$studentA->id]['recited']);
        // Page 604 spans Al-Ikhlas:1 through An-Nas:6; in the reverse
        // path the ayah after An-Nas:6 is Al-Falaq:1, also on page 604.
        $this->assertSame('الفلق', $summary[$studentA->id]['old_position']['surah']);
        $this->assertSame(604, $summary[$studentA->id]['old_position']['page']);
        $this->assertNull($summary[$studentA->id]['reached_position']);

        $this->assertTrue($summary[$studentB->id]['recited']);
        // Completing page 604 ends at Al-Ikhlas:1 in the reverse path.
        $this->assertSame('الإخلاص', $summary[$studentB->id]['reached_position']['surah']);
        $this->assertSame(604, $summary[$studentB->id]['reached_position']['page']);

        $this->assertArrayNotHasKey($studentC->id, $summary->all());

        $this->actingAs($teacher->user)->get(route('attendance.show', $session))
            ->assertOk()
            ->assertSee('حالة تسميع الحاضرين في هذا السجل')
            ->assertSee('لم يسمّع')
            ->assertSee('سمّع');
    }

    public function test_archive_and_restore_attendance_and_memorization_records(): void
    {
        $teacher = $this->makeTeacher('rae-arch-teacher');
        $otherTeacher = $this->makeTeacher('rae-arch-other');
        $circle = Circle::create(['name' => 'حلقة الأرشفة', 'teacher_id' => $teacher->id, 'is_active' => true]);
        $student = $this->makeStudent('rae-arch-student', ['first_name' => 'فادي', 'family_name' => 'منصور'], 'فادي منصور');
        $this->enroll($student, $circle);
        $session = $this->makeSession($circle, '2026-12-05', 'approved');
        AttendanceRecord::create(['class_session_id' => $session->id, 'student_id' => $student->id, 'status' => 'present']);
        $record = $this->memorization($student, $teacher, $circle->id, '2026-12-05', ['amount' => 'ARCHMARK7']);

        $monthly = app(MonthlyReportService::class);
        $this->assertSame(1, $monthly->forStudent($student, 2026, 12)['attendance_present']);

        // Foreign teacher cannot archive either record.
        $this->actingAs($otherTeacher->user)->post(route('attendance.archive', $session))->assertForbidden();
        $this->actingAs($otherTeacher->user)->post(route('memorization.archive', $record))->assertForbidden();

        // Archive the attendance session: hidden from active lists and
        // reports, visible in the archived tab, restorable exactly once.
        $this->actingAs($teacher->user)->post(route('attendance.archive', $session))
            ->assertRedirect(route('attendance.index'));
        $this->assertSoftDeleted('class_sessions', ['id' => $session->id]);
        $this->assertSame(0, $monthly->forStudent($student->fresh(), 2026, 12)['attendance_present']);

        $this->actingAs($teacher->user)->get(route('attendance.index'))
            ->assertOk()->assertDontSee('2026-12-05');
        $this->actingAs($teacher->user)->get(route('attendance.index', ['archived' => 1]))
            ->assertOk()->assertSee('2026-12-05')->assertSee('استعادة');

        $this->actingAs($teacher->user)->post(route('attendance.archive', $session))->assertNotFound();
        $this->actingAs($teacher->user)->post(route('attendance.restore', $session->id))
            ->assertRedirect(route('attendance.index'));
        $this->assertDatabaseHas('class_sessions', ['id' => $session->id, 'deleted_at' => null]);
        $this->assertSame(1, $monthly->forStudent($student->fresh(), 2026, 12)['attendance_present']);
        $this->actingAs($teacher->user)->post(route('attendance.restore', $session->id))->assertNotFound();

        // Same lifecycle for memorization records.
        $this->actingAs($teacher->user)->post(route('memorization.archive', $record))
            ->assertRedirect(route('memorization.index'));
        $this->assertSoftDeleted('memorization_records', ['id' => $record->id]);

        $this->actingAs($teacher->user)->get(route('memorization.index'))
            ->assertOk()->assertDontSee('ARCHMARK7');
        $this->actingAs($teacher->user)->get(route('memorization.index', ['archived' => 1]))
            ->assertOk()->assertSee('ARCHMARK7')->assertSee('استعادة');

        $this->actingAs($teacher->user)->post(route('memorization.archive', $record))->assertNotFound();
        $this->actingAs($teacher->user)->post(route('memorization.restore', $record->id))
            ->assertRedirect(route('memorization.index'));
        $this->assertDatabaseHas('memorization_records', ['id' => $record->id, 'deleted_at' => null]);
        $this->actingAs($teacher->user)->get(route('memorization.index'))
            ->assertOk()->assertSee('ARCHMARK7');
    }

    public function test_attendance_and_memorization_lists_are_ordered_by_updated_at_desc(): void
    {
        $teacher = $this->makeTeacher('rae-order-teacher');
        $circleNewer = Circle::create(['name' => 'حلقة الأحدث تعديلًا', 'teacher_id' => $teacher->id, 'is_active' => true]);
        $circleOlder = Circle::create(['name' => 'حلقة الأقدم تعديلًا', 'teacher_id' => $teacher->id, 'is_active' => true]);
        $sessionNewer = $this->makeSession($circleNewer, '2026-12-01', 'approved');
        $sessionOlder = $this->makeSession($circleOlder, '2026-12-09', 'approved');
        DB::table('class_sessions')->where('id', $sessionNewer->id)->update(['updated_at' => '2026-12-12 10:00:00']);
        DB::table('class_sessions')->where('id', $sessionOlder->id)->update(['updated_at' => '2026-12-11 10:00:00']);
        $this->assertSame('2026-12-12 10:00:00', DB::table('class_sessions')->where('id', $sessionNewer->id)->value('updated_at'));
        $this->assertSame('2026-12-11 10:00:00', DB::table('class_sessions')->where('id', $sessionOlder->id)->value('updated_at'));

        $this->actingAs($this->admin)->get(route('attendance.index'))
            ->assertOk()
            ->assertSeeInOrder(['حلقة الأحدث تعديلًا', 'حلقة الأقدم تعديلًا']);

        $studentNewer = $this->makeStudent('rae-order-new', ['first_name' => 'نبيل', 'family_name' => 'جديد'], 'نبيل جديد');
        $studentOlder = $this->makeStudent('rae-order-old', ['first_name' => 'وسيم', 'family_name' => 'قديم'], 'وسيم قديم');
        $recordNewer = $this->memorization($studentNewer, $teacher, $circleNewer->id, '2026-12-01');
        $recordOlder = $this->memorization($studentOlder, $teacher, $circleOlder->id, '2026-12-09');
        DB::table('memorization_records')->where('id', $recordNewer->id)->update(['updated_at' => '2026-12-12 10:00:00']);
        DB::table('memorization_records')->where('id', $recordOlder->id)->update(['updated_at' => '2026-12-11 10:00:00']);

        $this->actingAs($this->admin)->get(route('memorization.index'))
            ->assertOk()
            ->assertSeeInOrder(['نبيل جديد', 'وسيم قديم']);
    }
}
