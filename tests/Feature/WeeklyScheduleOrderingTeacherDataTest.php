<?php

namespace Tests\Feature;

use App\Models\AttendanceRecord;
use App\Models\Circle;
use App\Models\ClassSession;
use App\Models\Student;
use App\Models\Teacher;
use App\Models\User;
use App\Services\WeeklyReportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

class WeeklyScheduleOrderingTeacherDataTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Teacher $teacher;

    private Circle $threeDayCircle;

    private Student $threeDayStudent;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create(['role' => User::ROLE_ADMIN, 'username' => 'sched-admin']);
        $teacherUser = User::factory()->create(['role' => User::ROLE_TEACHER, 'username' => 'sched-teacher']);
        $this->teacher = Teacher::create(['user_id' => $teacherUser->id]);

        $this->threeDayCircle = Circle::create([
            'name' => 'حلقة ثلاثة أيام', 'teacher_id' => $this->teacher->id,
            'study_days' => 'السبت، الاثنين، الأربعاء', 'is_active' => true,
        ]);
        $this->threeDayStudent = $this->makeStudent('sched-three', [
            'first_name' => 'أحمد', 'father_name' => 'محمد', 'grandfather_name' => 'خالد', 'family_name' => 'النجار',
            'national_id' => '012345678',
        ], 'أحمد محمد خالد النجار');
        $this->enroll($this->threeDayStudent, $this->threeDayCircle);
    }

    private function makeStudent(string $username, array $parts = [], ?string $name = null): Student
    {
        $user = User::factory()->create([
            'role' => User::ROLE_STUDENT, 'username' => $username,
            'name' => $name ?? $username,
        ]);

        return Student::create(['user_id' => $user->id] + $parts);
    }

    private function enroll(Student $student, Circle $circle): void
    {
        $student->enrollments()->create([
            'circle_id' => $circle->id,
            'started_at' => now()->toDateString(),
            'status' => 'active',
            'created_by' => $this->admin->id,
        ]);
    }

    public function test_circle_scheduled_days_are_parsed_dynamically_in_week_order(): void
    {
        $this->assertSame(['الاثنين', 'الأربعاء', 'السبت'], $this->threeDayCircle->scheduledDayNames(), 'stored order must not matter; canonical week order applies');

        $service = app(WeeklyReportService::class);
        [$weekStart, $weekEnd] = $service->weekBounds('2026-12-09');
        $dates = $this->threeDayCircle->scheduledWeekDates($weekStart, $weekEnd);
        $this->assertCount(3, $dates);
        $this->assertSame(
            ['السبت', 'الاثنين', 'الأربعاء'],
            array_map(fn ($date) => Circle::WEEK_DAYS[$date->dayOfWeek], $dates)
        );

        $twoDay = Circle::create([
            'name' => 'حلقة يومين', 'teacher_id' => $this->teacher->id,
            'study_days' => 'الأحد، الثلاثاء', 'is_active' => true,
        ]);
        $this->assertSame(['الأحد', 'الثلاثاء'], $twoDay->scheduledDayNames());
        $this->assertCount(2, $twoDay->scheduledWeekDates($weekStart, $weekEnd));

        $unset = Circle::create([
            'name' => 'حلقة بلا دوام', 'teacher_id' => $this->teacher->id,
            'study_days' => null, 'is_active' => true,
        ]);
        $this->assertSame([], $unset->scheduledDayNames());
        $this->assertSame([], $unset->scheduledWeekDates($weekStart, $weekEnd));
    }

    public function test_weekly_report_show_lists_only_the_circles_scheduled_days(): void
    {
        $service = app(WeeklyReportService::class);
        [$weekStart, $weekEnd] = $service->weekBounds('2026-12-09');
        $service->setMinimumPages($this->threeDayStudent, 1);

        $firstScheduled = $this->threeDayCircle->scheduledWeekDates($weekStart, $weekEnd)[0];
        $session = ClassSession::create([
            'circle_id' => $this->threeDayCircle->id,
            'session_date' => $firstScheduled->toDateString(),
            'status' => 'approved',
            'approved_by' => $this->admin->id,
            'approved_at' => now(),
        ]);
        AttendanceRecord::create(['class_session_id' => $session->id, 'student_id' => $this->threeDayStudent->id, 'status' => 'present']);

        [$report] = $service->generate($this->threeDayStudent, '2026-12-09');

        $this->actingAs($this->teacher->user)
            ->get(route('weekly-reports.show', $report))
            ->assertOk()
            ->assertSee('السبت')
            ->assertSee('الاثنين')
            ->assertSee('الأربعاء')
            ->assertSee($firstScheduled->format('Y-m-d'))
            ->assertSee('حاضر')
            ->assertDontSee('الخميس');

        // A different circle with a different schedule shows its own days only.
        $twoDayCircle = Circle::create([
            'name' => 'حلقة يومين', 'teacher_id' => $this->teacher->id,
            'study_days' => 'الأحد، الثلاثاء', 'is_active' => true,
        ]);
        $twoDayStudent = $this->makeStudent('sched-two', ['first_name' => 'سارة', 'family_name' => 'حسن'], 'سارة حسن');
        $this->enroll($twoDayStudent, $twoDayCircle);
        $service->setMinimumPages($twoDayStudent, 1);
        [$twoDayReport] = $service->generate($twoDayStudent, '2026-12-09');

        $this->actingAs($this->teacher->user)
            ->get(route('weekly-reports.show', $twoDayReport))
            ->assertOk()
            ->assertSee('الأحد')
            ->assertSee('الثلاثاء')
            ->assertDontSee('الأربعاء');
    }

    public function test_admin_students_index_is_ordered_by_first_then_family_name(): void
    {
        $this->makeStudent('ord-yousef', ['first_name' => 'يوسف', 'father_name' => 'عمر', 'grandfather_name' => 'سعيد', 'family_name' => 'حداد'], 'يوسف عمر سعيد حداد');
        $this->makeStudent('ord-ahmad-khalil', ['first_name' => 'أحمد', 'father_name' => 'محمد', 'grandfather_name' => 'علي', 'family_name' => 'خليل'], 'أحمد محمد علي خليل');
        $this->makeStudent('ord-ahmad-ibrahim', ['first_name' => 'أحمد', 'father_name' => 'محمد', 'grandfather_name' => 'علي', 'family_name' => 'إبراهيم'], 'أحمد محمد علي إبراهيم');

        $this->actingAs($this->admin)
            ->get(route('admin.students.index'))
            ->assertOk()
            ->assertSeeInOrder(['أحمد إبراهيم', 'أحمد خليل', 'يوسف حداد']);
    }

    public function test_username_column_is_removed_from_tables_but_kept_in_student_detail(): void
    {
        $this->actingAs($this->admin)
            ->get(route('admin.students.index'))
            ->assertOk()
            ->assertDontSee('sched-three');

        $this->actingAs($this->admin)
            ->get(route('admin.students.show', $this->threeDayStudent))
            ->assertOk()
            ->assertSee('sched-three');

        $this->actingAs($this->teacher->user)
            ->get(route('teacher.circles.show', $this->threeDayCircle))
            ->assertOk()
            ->assertDontSee('sched-three');

        $this->actingAs($this->admin)
            ->get(route('admin.teachers.index'))
            ->assertOk()
            ->assertDontSee('sched-teacher');
    }

    public function test_student_form_has_no_hint_text_under_national_id(): void
    {
        $this->actingAs($this->admin)
            ->get(route('admin.students.create'))
            ->assertOk()
            ->assertDontSee('9 أرقام بالضبط، ويُحفظ الصفر في البداية إن وُجد');
    }

    public function test_admin_can_create_student_with_only_username_and_password_then_login(): void
    {
        $this->actingAs($this->admin)
            ->post(route('admin.students.store'), ['username' => 'bare-student', 'password' => '1234'])
            ->assertRedirect(route('admin.students.index'));

        $user = User::where('username', 'bare-student')->firstOrFail();
        $student = Student::where('user_id', $user->id)->firstOrFail();
        $this->assertNull($student->national_id);
        $this->assertTrue(Auth::attempt(['username' => 'bare-student', 'password' => '1234']));
        Auth::logout();

        // Duplicate username is still rejected.
        $this->actingAs($this->admin)->from(route('admin.students.create'))
            ->post(route('admin.students.store'), ['username' => 'bare-student', 'password' => '1234'])
            ->assertSessionHasErrors('username');
    }

    public function test_teacher_without_personal_data_and_with_complete_data_and_validation(): void
    {
        // Without any personal data.
        $this->actingAs($this->admin)
            ->post(route('admin.teachers.store'), ['name' => 'محفّظ بلا بيانات', 'username' => 'bare-teacher', 'password' => '1234'])
            ->assertRedirect(route('admin.teachers.index'));
        $this->assertDatabaseHas('teachers', [
            'user_id' => User::where('username', 'bare-teacher')->value('id'),
            'first_name' => null, 'national_id' => null, 'birth_date' => null,
        ]);

        // With complete personal data (leading zero preserved).
        $this->actingAs($this->admin)
            ->post(route('admin.teachers.store'), [
                'name' => 'اسم احتياطي', 'username' => 'full-teacher', 'password' => '1234',
                'first_name' => 'عمر', 'father_name' => 'خالد', 'grandfather_name' => 'سعيد', 'family_name' => 'الخطيب',
                'national_id' => '012345678', 'birth_date' => '1990-05-17',
            ])->assertRedirect(route('admin.teachers.index'));
        $full = Teacher::whereHas('user', fn ($u) => $u->where('username', 'full-teacher'))->with('user')->firstOrFail();
        $this->assertSame('012345678', $full->national_id);
        $this->assertSame('عمر خالد سعيد الخطيب', $full->full_name);
        $this->assertSame('عمر خالد سعيد الخطيب', $full->user->name);

        // Invalid and duplicate national ids are rejected.
        $this->actingAs($this->admin)->from(route('admin.teachers.create'))
            ->post(route('admin.teachers.store'), [
                'name' => 'محفّظ ثانٍ', 'username' => 'second-teacher', 'password' => '1234', 'national_id' => '01234567',
            ])->assertSessionHasErrors('national_id');
        $this->actingAs($this->admin)->from(route('admin.teachers.create'))
            ->post(route('admin.teachers.store'), [
                'name' => 'محفّظ ثانٍ', 'username' => 'second-teacher', 'password' => '1234', 'national_id' => '012345678',
            ])->assertSessionHasErrors('national_id');
        $this->assertDatabaseMissing('users', ['username' => 'second-teacher']);
    }

    public function test_teacher_personal_data_can_be_edited_and_shown_in_detail_without_username(): void
    {
        $this->actingAs($this->admin)
            ->get(route('admin.teachers.create'))
            ->assertOk()
            ->assertSee('الاسم الأول (اختياري)')
            ->assertSee('رقم الهوية (اختياري)')
            ->assertSee('تاريخ الميلاد (اختياري)');

        $this->actingAs($this->admin)
            ->put(route('admin.teachers.update', $this->teacher), [
                'name' => 'الاسم الحالي', 'username' => 'sched-teacher', 'is_active' => '1',
                'first_name' => 'عمر', 'father_name' => 'خالد', 'grandfather_name' => 'سعيد', 'family_name' => 'الخطيب',
                'national_id' => '098765432', 'birth_date' => '1988-01-02',
            ])->assertRedirect(route('admin.teachers.index'));

        $this->assertDatabaseHas('teachers', [
            'id' => $this->teacher->id, 'family_name' => 'الخطيب',
            'national_id' => '098765432',
        ]);
        $this->assertSame('1988-01-02', $this->teacher->fresh()->birth_date->toDateString());

        $this->actingAs($this->admin)
            ->get(route('admin.teachers.show', $this->teacher))
            ->assertOk()
            ->assertSee('عمر خالد سعيد الخطيب')
            ->assertSee('098765432')
            ->assertSee('1988-01-02')
            ->assertDontSee('sched-teacher');

        // Student data and relations are untouched by the teacher edit.
        $this->assertSame('012345678', $this->threeDayStudent->fresh()->national_id);
        $this->assertTrue($this->threeDayStudent->enrollments()->where('circle_id', $this->threeDayCircle->id)->exists());
    }
}
