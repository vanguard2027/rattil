<?php

namespace Tests\Feature;

use App\Models\AttendanceRecord;
use App\Models\Circle;
use App\Models\ClassSession;
use App\Models\MemorizationRecord;
use App\Models\Student;
use App\Models\StudentWeeklyReport;
use App\Models\Teacher;
use App\Models\User;
use App\Services\MonthlyReportService;
use App\Services\QuranCatalog;
use App\Services\WeeklyReportService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReportsUpgradeTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Teacher $teacher;

    private Teacher $otherTeacher;

    private Student $student;

    private Student $otherStudent;

    private Circle $circle;

    private Circle $otherCircle;

    private QuranCatalog $catalog;

    private WeeklyReportService $weekly;

    private MonthlyReportService $monthly;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::parse('2026-12-20 10:00:00'));
        $this->catalog = app(QuranCatalog::class);
        $this->weekly = app(WeeklyReportService::class);
        $this->monthly = app(MonthlyReportService::class);

        $this->admin = User::factory()->create(['role' => User::ROLE_ADMIN, 'username' => 'reports-admin', 'name' => 'مدير المركز']);
        $teacherUser = User::factory()->create(['role' => User::ROLE_TEACHER, 'username' => 'reports-teacher', 'name' => 'المحفّظ الأول']);
        $this->teacher = Teacher::create(['user_id' => $teacherUser->id]);
        $otherTeacherUser = User::factory()->create(['role' => User::ROLE_TEACHER, 'username' => 'reports-other-teacher', 'name' => 'المحفّظ الثاني']);
        $this->otherTeacher = Teacher::create(['user_id' => $otherTeacherUser->id]);

        $studentUser = User::factory()->create(['role' => User::ROLE_STUDENT, 'username' => 'reports-student', 'name' => 'طالب الحلقة الأولى']);
        $this->student = Student::create(['user_id' => $studentUser->id]);
        $otherStudentUser = User::factory()->create(['role' => User::ROLE_STUDENT, 'username' => 'reports-other-student', 'name' => 'طالب الحلقة الثانية']);
        $this->otherStudent = Student::create(['user_id' => $otherStudentUser->id]);

        $this->circle = Circle::create(['name' => 'حلقة التقارير الأولى', 'teacher_id' => $this->teacher->id, 'is_active' => true]);
        $this->otherCircle = Circle::create(['name' => 'حلقة التقارير الثانية', 'teacher_id' => $this->otherTeacher->id, 'is_active' => true]);

        $this->student->enrollments()->create([
            'circle_id' => $this->circle->id,
            'started_at' => '2026-11-01',
            'status' => 'active',
            'created_by' => $this->admin->id,
        ]);
        $this->otherStudent->enrollments()->create([
            'circle_id' => $this->otherCircle->id,
            'started_at' => '2026-11-01',
            'status' => 'active',
            'created_by' => $this->admin->id,
        ]);
    }

    private function recordPage(Student $student, Circle $circle, Teacher $teacher, int $page, string $date, string $type = 'memorization'): void
    {
        foreach ($this->catalog->pageSurahSegments($page) as [$surahNumber, $surahName, $from, $to]) {
            MemorizationRecord::create([
                'student_id' => $student->id,
                'teacher_id' => $teacher->id,
                'circle_id' => $circle->id,
                'recited_at' => $date,
                'record_type' => $type,
                'surah' => $surahName,
                'from_ayah' => $from,
                'to_ayah' => $to,
            ]);
        }
    }

    private function attendance(Student $student, string $date, string $status): void
    {
        $session = ClassSession::create([
            'circle_id' => $this->circle->id,
            'session_date' => $date,
            'status' => 'approved',
            'approved_by' => $this->admin->id,
            'approved_at' => now(),
        ]);
        AttendanceRecord::create(['class_session_id' => $session->id, 'student_id' => $student->id, 'status' => $status]);
    }

    /** Legacy Monday–Sunday draft/approved report overlapping the Sat–Fri week of 2026-12-05. */
    private function legacyReport(string $status): StudentWeeklyReport
    {
        $payload = $this->weekly->compute($this->student, '2026-12-05');
        $report = new StudentWeeklyReport($payload);
        $report->week_start = '2026-11-30'; // Monday
        $report->week_end = '2026-12-06'; // Sunday
        $report->status = $status;
        if ($status === StudentWeeklyReport::STATUS_APPROVED) {
            $report->approved_by = $this->admin->id;
            $report->approved_at = now();
        }
        $report->save();

        return $report;
    }

    public function test_week_bounds_are_saturday_to_friday(): void
    {
        [$start, $end] = $this->weekly->weekBounds('2026-12-09'); // Wednesday

        $this->assertSame('2026-12-05', $start->toDateString());
        $this->assertSame('2026-12-11', $end->toDateString());
        $this->assertSame(Carbon::SATURDAY, $start->dayOfWeek);
        $this->assertSame(Carbon::FRIDAY, $end->dayOfWeek);
    }

    public function test_legacy_draft_is_rebased_onto_saturday_week_without_duplicate(): void
    {
        $this->weekly->setMinimumPages($this->student, 1);
        $legacy = $this->legacyReport(StudentWeeklyReport::STATUS_PENDING_APPROVAL);
        $this->recordPage($this->student, $this->circle, $this->teacher, 604, '2026-12-06');

        [$report, $wasNew] = $this->weekly->generate($this->student, '2026-12-09');

        $this->assertFalse($wasNew);
        $this->assertSame($legacy->id, $report->id);
        $this->assertSame('2026-12-05', $report->week_start->toDateString());
        $this->assertSame('2026-12-11', $report->week_end->toDateString());
        $this->assertSame([604], $report->completed_pages);
        $this->assertDatabaseCount('student_weekly_reports', 1);
    }

    public function test_legacy_approved_report_stays_frozen_during_transition(): void
    {
        $this->legacyReport(StudentWeeklyReport::STATUS_APPROVED);
        $this->recordPage($this->student, $this->circle, $this->teacher, 603, '2026-12-07');

        [$report, $wasNew] = $this->weekly->generate($this->student, '2026-12-09');

        $this->assertFalse($wasNew);
        $this->assertSame('2026-11-30', $report->week_start->toDateString());
        $this->assertSame(StudentWeeklyReport::STATUS_APPROVED, $report->status);

        $this->weekly->refresh($report->fresh());
        $this->assertSame('2026-11-30', $report->fresh()->week_start->toDateString());
        $this->assertDatabaseCount('student_weekly_reports', 1);
    }

    public function test_monthly_report_reuses_coverage_rules_and_null_attendance_rate(): void
    {
        $this->weekly->setMinimumPages($this->student, 1);
        $this->recordPage($this->student, $this->circle, $this->teacher, 604, '2026-12-06');
        $this->recordPage($this->student, $this->circle, $this->teacher, 603, '2026-12-08');
        $this->recordPage($this->student, $this->circle, $this->teacher, 602, '2026-12-09', 'revision');
        $this->attendance($this->student, '2026-12-07', 'present');
        $this->attendance($this->student, '2026-12-08', 'absent');
        $this->attendance($this->student, '2026-12-09', 'late');

        $row = $this->monthly->forStudent($this->student, 2026, 12);

        $this->assertSame(1, $row['attendance_present']);
        $this->assertSame(1, $row['attendance_absent']);
        $this->assertSame(1, $row['attendance_late']);
        $this->assertSame(3, $row['scheduled_days']);
        $this->assertSame(33.33, $row['attendance_rate']);
        $this->assertSame([603, 604], $row['completed_pages']);
        $this->assertSame(2, $row['completed_page_count']);
        $this->assertSame(
            $this->catalog->pageRange(603)['ayah_count'] + $this->catalog->pageRange(604)['ayah_count'],
            $row['new_ayahs_count'],
        );
        $this->assertSame('الناس', $row['start_position']['surah']);
        $this->assertSame(604, $row['start_position']['page']);
        $this->assertSame(603, $row['end_position']['page']);

        $week = collect($row['weekly_breakdown'])->firstWhere('week_start', '2026-12-05');
        $this->assertNotNull($week);
        $this->assertSame(2, $week['completed_page_count']);

        $empty = $this->monthly->forStudent($this->otherStudent, 2026, 12);
        $this->assertNull($empty['attendance_rate']);
        $this->assertSame(StudentWeeklyReport::COMMITMENT_NO_SESSIONS, $empty['commitment_evaluation']);
    }

    public function test_reports_pages_are_scoped_per_role(): void
    {
        $this->weekly->setMinimumPages($this->student, 1);
        $this->recordPage($this->student, $this->circle, $this->teacher, 604, '2026-12-06');
        $this->weekly->generate($this->student, '2026-12-09');

        $this->actingAs($this->admin)
            ->get(route('reports.index', ['year' => 2026, 'month' => 12]))
            ->assertOk()
            ->assertSee('التقارير الشاملة')
            ->assertSee('طالب الأولى')
            ->assertSee('طالب الثانية');

        $this->actingAs($this->teacher->user)
            ->get(route('reports.index', ['year' => 2026, 'month' => 12]))
            ->assertOk()
            ->assertSee('طالب الأولى')
            ->assertDontSee('طالب الثانية');

        $this->actingAs($this->otherTeacher->user)
            ->get(route('reports.index', ['year' => 2026, 'month' => 12]))
            ->assertOk()
            ->assertDontSee('طالب الأولى');

        $this->actingAs($this->student->user)
            ->get(route('reports.index', ['year' => 2026, 'month' => 12]))
            ->assertOk()
            ->assertSee('طالب الأولى')
            ->assertDontSee('طالب الثانية');

        $this->actingAs($this->student->user)
            ->get(route('reports.student', $this->student).'?year=2026&month=12')
            ->assertOk()
            ->assertSee('طالب الأولى');

        $this->actingAs($this->student->user)
            ->get(route('reports.student', $this->otherStudent))
            ->assertNotFound();

        $this->actingAs($this->otherTeacher->user)
            ->get(route('reports.student', $this->student))
            ->assertNotFound();
    }

    public function test_monthly_filters_search_evaluation_and_sort_reflect_in_stats(): void
    {
        $this->recordPage($this->student, $this->circle, $this->teacher, 604, '2026-12-06');
        $this->attendance($this->student, '2026-12-07', 'present');

        $rowIds = fn ($response) => array_map(fn (array $row) => $row['student_id'], $response->viewData('rows'));

        // Search by student name.
        $response = $this->actingAs($this->admin)
            ->get(route('reports.index', ['year' => 2026, 'month' => 12, 'search' => 'الحلقة الأولى']))
            ->assertOk();
        $this->assertSame([$this->student->id], $rowIds($response));
        $this->assertSame(1, $response->viewData('totals')['students_count']);

        // Evaluation filter: the other student has no sessions this month.
        $response = $this->actingAs($this->admin)
            ->get(route('reports.index', ['year' => 2026, 'month' => 12, 'evaluation' => StudentWeeklyReport::COMMITMENT_NO_SESSIONS]))
            ->assertOk();
        $this->assertSame([$this->otherStudent->id], $rowIds($response));

        // Sorting: student completed 1 page, other student 0.
        $response = $this->actingAs($this->admin)
            ->get(route('reports.index', ['year' => 2026, 'month' => 12, 'sort' => 'completed_pages', 'direction' => 'desc']))
            ->assertOk();
        $this->assertSame([$this->student->id, $this->otherStudent->id], $rowIds($response));

        $response = $this->actingAs($this->admin)
            ->get(route('reports.index', ['year' => 2026, 'month' => 12, 'sort' => 'completed_pages', 'direction' => 'asc']))
            ->assertOk();
        $this->assertSame([$this->otherStudent->id, $this->student->id], $rowIds($response));

        // Single combined sort_direction select (UI) behaves identically.
        $response = $this->actingAs($this->admin)
            ->get(route('reports.index', ['year' => 2026, 'month' => 12, 'sort_direction' => 'completed_pages:asc']))
            ->assertOk();
        $this->assertSame([$this->otherStudent->id, $this->student->id], $rowIds($response));

        // Circle filter alone determines the teacher (no independent teacher filter in UI).
        $response = $this->actingAs($this->admin)
            ->get(route('reports.index', ['year' => 2026, 'month' => 12, 'circle_id' => $this->otherCircle->id]))
            ->assertOk()
            ->assertDontSee('id="teacher_id"')
            ->assertSee('خيارات إضافية')
            ->assertSee('name="sort_direction"', false);
        $this->assertSame([$this->otherStudent->id], $rowIds($response));
        $this->assertSame('المحفّظ الثاني', $response->viewData('rows')[0]['teacher_name']);
    }

    public function test_student_detail_page_shows_all_sections(): void
    {
        $this->weekly->setMinimumPages($this->student, 1);
        $this->recordPage($this->student, $this->circle, $this->teacher, 604, '2026-12-06');
        $this->recordPage($this->student, $this->circle, $this->teacher, 603, '2026-12-08', 'revision');
        $this->attendance($this->student, '2026-12-07', 'present');
        [$report] = $this->weekly->generate($this->student, '2026-12-09');
        $this->weekly->approve($report, $this->admin, 'أحمد تقدم جيد');

        $this->actingAs($this->admin)
            ->get(route('reports.student', $this->student).'?year=2026&month=12')
            ->assertOk()
            ->assertSee('ملخص الطالب')
            ->assertSee('المسيرة القرآنية')
            ->assertSee('الناس')
            ->assertSee('جلسات المراجعة')
            ->assertSee('سجل الحضور')
            ->assertSee('2026-12-07')
            ->assertSee('حاضر')
            ->assertSee('الإنجاز الأسبوعي خلال الشهر')
            ->assertSee('حقق الحد الأدنى')
            ->assertSee('معتمد')
            ->assertSee('تقييم المحفظ')
            ->assertSee('أحمد تقدم جيد')
            ->assertSee('تصدير PDF');
    }

    public function test_pdf_exports_for_center_circle_and_student_are_scoped(): void
    {
        if (! class_exists(\Mpdf\Mpdf::class)) {
            $this->markTestSkipped('mPDF not available in this environment.');
        }

        $this->weekly->setMinimumPages($this->student, 1);
        $this->recordPage($this->student, $this->circle, $this->teacher, 604, '2026-12-06');
        $this->recordPage($this->otherStudent, $this->otherCircle, $this->otherTeacher, 604, '2026-12-06');
        $this->weekly->generate($this->student, '2026-12-09');

        // The reports page offers PDF export only.
        $this->actingAs($this->admin)
            ->get(route('reports.index', ['year' => 2026, 'month' => 12]))
            ->assertOk()
            ->assertSee('تصدير PDF')
            ->assertDontSee('تصدير Excel')
            ->assertDontSee('value="xlsx"')
            ->assertDontSee('value="csv"');

        $assertValidPdf = function ($response) {
            $content = $response->getContent();
            $this->assertStringStartsWith('%PDF-', $content);
            $this->assertStringContainsString('%%EOF', substr($content, -2048));
            $this->assertGreaterThan(3000, strlen($content));
        };

        // Center-wide PDF.
        $centerPdf = $this->actingAs($this->admin)
            ->get(route('reports.export', ['format' => 'pdf', 'year' => 2026, 'month' => 12, 'type' => 'all']))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader('Content-Disposition', 'attachment; filename="rattil-report-12-2026-pdf.pdf"');
        $assertValidPdf($centerPdf);

        // Single-circle PDF.
        $circlePdf = $this->actingAs($this->admin)
            ->get(route('reports.export', ['format' => 'pdf', 'year' => 2026, 'month' => 12, 'type' => 'all', 'circle_id' => $this->otherCircle->id]))
            ->assertOk();
        $assertValidPdf($circlePdf);

        // Detailed single-student PDF.
        $studentPdf = $this->actingAs($this->admin)
            ->get(route('reports.export', ['format' => 'pdf', 'year' => 2026, 'month' => 12, 'type' => 'student', 'student_id' => $this->student->id]))
            ->assertOk()
            ->assertHeader('Content-Disposition', 'attachment; filename="rattil-student-report-'.$this->student->id.'-2026-12-pdf.pdf"');
        $assertValidPdf($studentPdf);

        // A teacher cannot export another teacher's student detail.
        $this->actingAs($this->otherTeacher->user)
            ->get(route('reports.export', ['format' => 'pdf', 'year' => 2026, 'month' => 12, 'type' => 'student', 'student_id' => $this->student->id]))
            ->assertNotFound();

        // Non-PDF formats are rejected (PDF-only export).
        $this->actingAs($this->admin)
            ->get(route('reports.export', ['format' => 'xlsx', 'year' => 2026, 'month' => 12, 'type' => 'all']))
            ->assertSessionHasErrors('format');
        $this->actingAs($this->admin)
            ->get(route('reports.export', ['format' => 'csv', 'year' => 2026, 'month' => 12, 'type' => 'all']))
            ->assertSessionHasErrors('format');
    }

    public function test_monthly_api_endpoints_are_additive_and_scoped(): void
    {
        $this->recordPage($this->student, $this->circle, $this->teacher, 604, '2026-12-06');

        $teacherToken = $this->teacher->user->createToken('test')->plainTextToken;
        $this->withToken($teacherToken)
            ->getJson('/api/v1/reports/monthly?year=2026&month=12')
            ->assertOk()
            ->assertJsonPath('year', 2026)
            ->assertJsonPath('month', 12)
            ->assertJsonPath('month_start', '2026-12-01')
            ->assertJsonPath('month_end', '2026-12-31')
            ->assertJsonPath('rows.0.student_id', $this->student->id)
            ->assertJsonPath('rows.0.completed_page_count', 1)
            ->assertJsonCount(1, 'rows');

        $studentToken = $this->student->user->createToken('test')->plainTextToken;
        $this->app['auth']->forgetGuards();
        $this->withToken($studentToken)
            ->getJson('/api/v1/student/reports/monthly?year=2026&month=12')
            ->assertOk()
            ->assertJsonPath('student_id', $this->student->id)
            ->assertJsonPath('completed_page_count', 1);

        // Existing endpoint shape is preserved.
        $this->withToken($studentToken)
            ->getJson('/api/v1/student/dashboard')
            ->assertOk()
            ->assertJsonStructure([
                'student', 'unread_notifications_count', 'active_circle',
                'present_count', 'absent_count', 'attendance_records',
                'memorization_records', 'course_enrollments', 'weekly_plan',
            ]);
    }
}
