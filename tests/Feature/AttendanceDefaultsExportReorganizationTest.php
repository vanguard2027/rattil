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
use App\Services\CircleExportService;
use App\Services\WeeklyReportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AttendanceDefaultsExportReorganizationTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create(['role' => User::ROLE_ADMIN, 'username' => 'ade-admin']);
    }

    private function makeTeacher(string $username, array $parts = [], ?string $name = null): Teacher
    {
        $user = User::factory()->create([
            'role' => User::ROLE_TEACHER, 'username' => $username,
            'name' => $name ?? $username,
        ]);

        return Teacher::create(['user_id' => $user->id] + $parts);
    }

    private function makeStudent(string $username, array $parts = [], ?string $name = null): Student
    {
        $user = User::factory()->create([
            'role' => User::ROLE_STUDENT, 'username' => $username,
            'name' => $name ?? $username,
        ]);

        return Student::create(['user_id' => $user->id] + $parts);
    }

    private function enroll(Student $student, Circle $circle, string $startedAt): void
    {
        $student->enrollments()->create([
            'circle_id' => $circle->id,
            'started_at' => $startedAt,
            'status' => 'active',
            'created_by' => $this->admin->id,
        ]);
    }

    public function test_teacher_form_has_one_field_per_name_part_and_no_separate_name_field(): void
    {
        $teacher = $this->makeTeacher('ade-teacher-form');

        foreach ([route('admin.teachers.create'), route('admin.teachers.edit', $teacher)] as $url) {
            $response = $this->actingAs($this->admin)->get($url)->assertOk()
                ->assertSee('الاسم الأول (اختياري)')
                ->assertSee('اسم الأب (اختياري)')
                ->assertSee('اسم الجد (اختياري)')
                ->assertSee('اسم العائلة (اختياري)')
                ->assertSee('رقم الهوية (اختياري)')
                ->assertDontSee('name="name"');

            $content = $response->getContent();
            $this->assertSame(1, substr_count($content, 'name="first_name"'));
            $this->assertSame(1, substr_count($content, 'name="father_name"'));
            $this->assertSame(1, substr_count($content, 'name="grandfather_name"'));
            $this->assertSame(1, substr_count($content, 'name="family_name"'));
        }
    }

    public function test_teacher_can_be_created_and_updated_without_personal_data_or_separate_name(): void
    {
        // Username + password only: creation must succeed.
        $this->actingAs($this->admin)
            ->post(route('admin.teachers.store'), ['username' => 'ade-bare', 'password' => '1234'])
            ->assertRedirect(route('admin.teachers.index'));

        $bare = Teacher::whereHas('user', fn ($u) => $u->where('username', 'ade-bare'))->with('user')->firstOrFail();
        $this->assertNull($bare->national_id);
        $this->assertNull($bare->birth_date);
        $this->assertSame('ade-bare', $bare->user->name);

        // Update without personal data or a separate name keeps the account usable.
        $this->actingAs($this->admin)
            ->put(route('admin.teachers.update', $bare), ['username' => 'ade-bare', 'password' => '', 'is_active' => '1'])
            ->assertRedirect(route('admin.teachers.index'));
        $this->assertSame('ade-bare', $bare->fresh()->user->name);
        $this->assertNull($bare->fresh()->national_id);

        // The four parts alone (no separate name field) sync the account name.
        $this->actingAs($this->admin)
            ->post(route('admin.teachers.store'), [
                'username' => 'ade-full', 'password' => '1234',
                'first_name' => 'عمر', 'father_name' => 'خالد', 'grandfather_name' => 'سعيد', 'family_name' => 'الخطيب',
                'national_id' => '012345678',
            ])->assertRedirect(route('admin.teachers.index'));
        $full = Teacher::whereHas('user', fn ($u) => $u->where('username', 'ade-full'))->with('user')->firstOrFail();
        $this->assertSame('عمر خالد سعيد الخطيب', $full->user->name);
        $this->assertSame('012345678', $full->national_id);
    }

    public function test_approval_form_preselects_nothing_and_only_explicit_status_is_recorded(): void
    {
        $teacher = $this->makeTeacher('ade-att-teacher');
        $present = $this->makeStudent('ade-att-present');
        $absent = $this->makeStudent('ade-att-absent');
        $circle = Circle::create(['name' => 'حلقة الاعتماد', 'teacher_id' => $teacher->id, 'is_active' => true]);
        foreach ([$present, $absent] as $student) {
            $this->enroll($student, $circle, now()->toDateString());
        }
        $session = ClassSession::create([
            'circle_id' => $circle->id, 'session_date' => now()->toDateString(), 'status' => 'draft',
        ]);

        // Merely viewing the approval form writes nothing and preselects nothing.
        $this->actingAs($teacher->user)
            ->get(route('attendance.show', $session))
            ->assertOk()
            ->assertSee('<option value="" selected>اختر الحالة</option>', false)
            ->assertDontSee('value="present" selected');
        $this->assertSame(0, AttendanceRecord::count());

        // Explicit choices are recorded exactly as chosen.
        $this->actingAs($teacher->user)
            ->post(route('attendance.approve', $session), [
                'attendance' => [$present->id => 'present', $absent->id => 'absent'],
            ])
            ->assertRedirect(route('attendance.show', $session));

        $this->assertDatabaseHas('attendance_records', ['student_id' => $present->id, 'status' => 'present']);
        $this->assertDatabaseHas('attendance_records', ['student_id' => $absent->id, 'status' => 'absent']);
        $this->assertSame(2, AttendanceRecord::count());
    }

    public function test_one_session_is_recorded_on_only_one_of_the_circles_scheduled_days(): void
    {
        $teacher = $this->makeTeacher('ade-days-teacher');
        $student = $this->makeStudent('ade-days-student');
        $circle = Circle::create([
            'name' => 'حلقة ثلاثة أيام', 'teacher_id' => $teacher->id,
            'study_days' => 'السبت، الاثنين، الأربعاء', 'is_active' => true,
        ]);
        $this->enroll($student, $circle, '2026-12-01');

        $service = app(WeeklyReportService::class);
        [$weekStart, $weekEnd] = $service->weekBounds('2026-12-09');
        $dates = $circle->scheduledWeekDates($weekStart, $weekEnd);
        $this->assertCount(3, $dates);

        // A session exists on only the first scheduled day.
        $session = ClassSession::create([
            'circle_id' => $circle->id,
            'session_date' => $dates[0]->toDateString(),
            'status' => 'approved', 'approved_by' => $this->admin->id, 'approved_at' => now(),
        ]);
        AttendanceRecord::create(['class_session_id' => $session->id, 'student_id' => $student->id, 'status' => 'present']);

        $service->setMinimumPages($student, 1);
        [$report] = $service->generate($student, '2026-12-09');

        $this->assertSame(1, $report->attendance_present_days);
        $this->assertSame(0, $report->attendance_absent_days);
        $this->assertSame(1, AttendanceRecord::count());
    }

    public function test_navigation_duplicates_are_removed_but_access_paths_remain(): void
    {
        $teacher = $this->makeTeacher('ade-nav-teacher');

        $this->actingAs($this->admin)->get(route('admin.dashboard'))
            ->assertOk()
            ->assertDontSee(route('weekly-minimums.index'))
            ->assertDontSee(route('admin.reports.index'));

        $this->actingAs($teacher->user)->get(route('teacher.dashboard'))
            ->assertOk()
            ->assertDontSee(route('weekly-minimums.index'));

        // The minimums page stays reachable from the weekly follow-up page...
        $this->actingAs($this->admin)->get(route('weekly-reports.index'))
            ->assertOk()
            ->assertSee(route('weekly-minimums.index'));

        // ...and the custom-period attendance summary from the monthly reports page,
        // while the overlapping weekly section no longer duplicates the weekly page.
        $this->actingAs($this->admin)->get(route('reports.index'))
            ->assertOk()
            ->assertSee('ملخص حضور بفترة مخصصة')
            ->assertSee(route('admin.reports.index'))
            ->assertDontSee('التقارير الأسبوعية المتداخلة مع الشهر');
    }

    public function test_circles_index_offers_pdf_export_and_export_is_scoped_and_pdf_only(): void
    {
        $teacherA = $this->makeTeacher('ade-exp-teacher-a');
        $teacherB = $this->makeTeacher('ade-exp-teacher-b');
        $circleA = Circle::create([
            'name' => 'حلقة التصدير الأولى', 'teacher_id' => $teacherA->id,
            'study_days' => 'السبت، الاثنين', 'is_active' => true,
        ]);
        $circleB = Circle::create([
            'name' => 'حلقة التصدير الثانية', 'teacher_id' => $teacherB->id,
            'study_days' => 'الأحد', 'is_active' => true,
        ]);
        $studentA = $this->makeStudent('ade-exp-a', [
            'first_name' => 'ليث', 'father_name' => 'سامي', 'grandfather_name' => 'نبيل', 'family_name' => 'عابد',
            'national_id' => '011122233',
        ], 'ليث سامي نبيل عابد');
        $studentB = $this->makeStudent('ade-exp-b', [
            'first_name' => 'رامي', 'father_name' => 'جهاد', 'grandfather_name' => 'حسن', 'family_name' => 'سليم',
            'national_id' => '044455566',
        ], 'رامي جهاد حسن سليم');
        $this->enroll($studentA, $circleA, '2026-12-01');
        $this->enroll($studentB, $circleB, '2026-12-01');

        $sessionA = ClassSession::create([
            'circle_id' => $circleA->id, 'session_date' => '2026-12-05',
            'status' => 'approved', 'approved_by' => $this->admin->id, 'approved_at' => now(),
        ]);
        AttendanceRecord::create(['class_session_id' => $sessionA->id, 'student_id' => $studentA->id, 'status' => 'present']);
        MemorizationRecord::create([
            'student_id' => $studentA->id, 'teacher_id' => $teacherA->id, 'circle_id' => $circleA->id,
            'recited_at' => '2026-12-05', 'record_type' => 'memorization', 'surah' => 'الناس',
            'from_ayah' => 1, 'to_ayah' => 6, 'amount' => 'صفحة', 'status' => 'approved',
        ]);
        StudentWeeklyReport::create([
            'student_id' => $studentA->id, 'teacher_id' => $teacherA->id, 'circle_id' => $circleA->id,
            'week_start' => '2026-12-05', 'week_end' => '2026-12-11', 'minimum_pages' => 1,
            'completed_page_count' => 1, 'new_ayahs_count' => 6, 'progress_percent' => 100,
            'remaining_pages' => 0, 'week_result' => 'met_minimum',
            'attendance_present_days' => 1, 'attendance_absent_days' => 0,
            'commitment_evaluation' => 'excellent', 'status' => 'approved',
        ]);

        $service = app(CircleExportService::class);
        $flatten = fn (array $dataset): string => collect($dataset['sections'])
            ->flatMap(fn ($section) => collect($section['rows'])->flatten())
            ->implode("\n");

        $single = $service->dataset('circle', $circleA->id, null, null);
        $this->assertSame(['الحلقات', 'المحفّظون', 'الطلاب', 'الحضور والغياب', 'الحفظ والتسميع', 'المتابعة الأسبوعية'],
            array_column($single['sections'], 'title'));
        $singleText = $flatten($single);
        $this->assertStringContainsString('حلقة التصدير الأولى', $singleText);
        $this->assertStringContainsString('ليث سامي نبيل عابد', $singleText);
        $this->assertStringNotContainsString('حلقة التصدير الثانية', $singleText);
        $this->assertStringNotContainsString('رامي جهاد حسن سليم', $singleText);
        // No credentials or account data anywhere in the dataset.
        $this->assertStringNotContainsString('ade-exp-a', $singleText);
        $this->assertStringNotContainsString('$2y$', $singleText);

        $centerText = $flatten($service->dataset('center', null, null, null));
        $this->assertStringContainsString('حلقة التصدير الثانية', $centerText);
        $this->assertStringContainsString('رامي جهاد حسن سليم', $centerText);

        // Period filter applies to dated records: the session day is included,
        // the following day excludes that attendance/memorization row (the
        // weekly row still overlaps the period by week).
        $attendanceRows = fn (array $dataset) => collect($dataset['sections'])
            ->firstWhere('title', 'الحضور والغياب')['rows'];
        $inPeriod = $service->dataset('circle', $circleA->id, '2026-12-05', '2026-12-05');
        $this->assertCount(1, $attendanceRows($inPeriod));
        $outOfPeriod = $service->dataset('circle', $circleA->id, '2026-12-06', '2026-12-06');
        $this->assertCount(0, $attendanceRows($outOfPeriod));

        // The circles page exposes the export control.
        $this->actingAs($this->admin)->get(route('admin.circles.index'))
            ->assertOk()
            ->assertSee('تصدير PDF')
            ->assertSee(route('admin.circles.export'));

        // Real PDF responses for a single circle and for the whole center.
        $allSections = ['circles', 'teachers', 'students', 'attendance', 'memorization', 'weekly'];
        foreach ([
            ['scope' => 'circle', 'circle_id' => $circleA->id, 'sections' => $allSections, 'expect' => 'rattil-circle-'.$circleA->id.'-export.pdf'],
            ['scope' => 'center', 'sections' => $allSections, 'expect' => 'rattil-center-export.pdf'],
        ] as $case) {
            $response = $this->actingAs($this->admin)->get(route('admin.circles.export', $case));
            $response->assertOk()->assertHeader('Content-Type', 'application/pdf');
            $this->assertStringStartsWith('%PDF', $response->getContent());
            $this->assertStringContainsString($case['expect'], $response->headers->get('Content-Disposition'));
        }

        // Validation and authorization.
        $this->actingAs($this->admin)->from(route('admin.circles.index'))
            ->get(route('admin.circles.export', ['scope' => 'circle', 'sections' => ['circles']]))
            ->assertSessionHasErrors('circle_id');
        $this->actingAs($this->admin)->from(route('admin.circles.index'))
            ->get(route('admin.circles.export', ['scope' => 'bogus', 'sections' => ['circles']]))
            ->assertSessionHasErrors('scope');
        $this->actingAs($this->admin)->from(route('admin.circles.index'))
            ->get(route('admin.circles.export', ['scope' => 'center']))
            ->assertSessionHasErrors('sections');
        $this->actingAs($teacherA->user)
            ->get(route('admin.circles.export', ['scope' => 'center', 'sections' => ['circles']]))
            ->assertForbidden();
    }
}
