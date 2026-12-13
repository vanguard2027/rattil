<?php

namespace Tests\Feature;

use App\Models\AttendanceAdjustment;
use App\Models\AttendanceRecord;
use App\Models\Circle;
use App\Models\ClassSession;
use App\Models\Course;
use App\Models\CourseEnrollment;
use App\Models\MemorizationRecord;
use App\Models\Student;
use App\Models\Teacher;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LearningOperationsTest extends TestCase
{
    use RefreshDatabase;

    private function account(string $role, string $username): User
    {
        return User::factory()->create(['role' => $role, 'username' => $username]);
    }

    private function student(string $username = 'student-one'): Student
    {
        $user = $this->account(User::ROLE_STUDENT, $username);
        return Student::create(['user_id' => $user->id]);
    }

    private function teacher(string $username = 'teacher-one'): Teacher
    {
        $user = $this->account(User::ROLE_TEACHER, $username);
        return Teacher::create(['user_id' => $user->id]);
    }

    public function test_admin_can_create_student_and_teacher_accounts(): void
    {
        $admin = $this->account(User::ROLE_ADMIN, 'admin-one');
        $this->actingAs($admin)->post(route('admin.students.store'), ['first_name' => 'طالب', 'father_name' => 'تجريبي', 'grandfather_name' => 'الأول', 'family_name' => 'الحديث', 'national_id' => '100000001', 'username' => 'student-new', 'password' => '1234'])->assertRedirect(route('admin.students.index'));
        $this->assertDatabaseHas('users', ['username' => 'student-new', 'role' => 'student']);
        $this->assertDatabaseHas('students', ['user_id' => User::where('username', 'student-new')->value('id')]);

        $this->post(route('admin.teachers.store'), ['name' => 'محفّظ تجريبي', 'username' => 'teacher-new', 'password' => '1234'])->assertRedirect(route('admin.teachers.index'));
        $this->assertDatabaseHas('users', ['username' => 'teacher-new', 'role' => 'teacher']);
    }

    public function test_student_birth_date_allows_today_and_future_date_has_an_arabic_error(): void
    {
        $admin = $this->account(User::ROLE_ADMIN, 'admin-birthdate');
        $this->actingAs($admin)->post(route('admin.students.store'), [
            'first_name' => 'طالب', 'father_name' => 'اليوم', 'grandfather_name' => 'الأول', 'family_name' => 'الحديث', 'national_id' => '100000002', 'username' => 'student-today', 'password' => '1234', 'birth_date' => today()->toDateString(),
        ])->assertRedirect(route('admin.students.index'));
        $this->assertDatabaseHas('students', ['user_id' => User::where('username', 'student-today')->value('id')]);

        $this->from(route('admin.students.create'))->post(route('admin.students.store'), [
            'first_name' => 'طالب', 'father_name' => 'المستقبل', 'grandfather_name' => 'الأول', 'family_name' => 'الحديث', 'national_id' => '100000003', 'username' => 'student-future', 'password' => '1234', 'birth_date' => today()->addDay()->toDateString(),
        ])->assertRedirect(route('admin.students.create'))->assertSessionHasErrors('birth_date');
        $this->get(route('admin.students.create'))->assertSee('يجب أن يكون تاريخ الميلاد');
    }

    public function test_student_transfer_closes_old_enrollment_and_keeps_transfer_history(): void
    {
        $admin = $this->account(User::ROLE_ADMIN, 'admin-transfer');
        $student = $this->student('student-transfer');
        $first = Circle::create(['name' => 'الحلقة الأولى', 'is_active' => true]);
        $second = Circle::create(['name' => 'الحلقة الثانية', 'is_active' => true]);
        $today = now()->toDateString();

        $this->actingAs($admin)->post(route('admin.circles.enrollments.store', $first), ['student_id' => $student->id, 'started_at' => $today])->assertSessionHasNoErrors();
        $transferDate = now()->addDay()->toDateString();
        $this->post(route('admin.circles.enrollments.store', $second), ['student_id' => $student->id, 'started_at' => $transferDate, 'reason' => 'تغيير الموعد'])->assertSessionHasNoErrors();

        $oldEnrollment = $student->enrollments()->where('circle_id', $first->id)->firstOrFail();
        $this->assertSame('transferred', $oldEnrollment->status);
        $this->assertSame(now()->toDateString(), $oldEnrollment->ended_at->toDateString());
        $newEnrollment = $student->enrollments()->where('circle_id', $second->id)->firstOrFail();
        $this->assertSame('active', $newEnrollment->status);
        $this->assertSame($transferDate, $newEnrollment->started_at->toDateString());
        $this->assertDatabaseHas('circle_transfers', ['student_id' => $student->id, 'from_circle_id' => $first->id, 'to_circle_id' => $second->id]);
    }

    public function test_attendance_is_only_written_on_approval_and_admin_corrections_are_audited(): void
    {
        $teacher = $this->teacher('teacher-attendance');
        $student = $this->student('student-attendance');
        $circle = Circle::create(['name' => 'حلقة الاختبار', 'teacher_id' => $teacher->id, 'is_active' => true]);
        $admin = $this->account(User::ROLE_ADMIN, 'admin-attendance');
        $date = now()->toDateString();
        $student->enrollments()->create(['circle_id' => $circle->id, 'started_at' => $date, 'status' => 'active', 'created_by' => $admin->id]);
        $session = ClassSession::create(['circle_id' => $circle->id, 'session_date' => $date, 'status' => 'draft']);

        $this->actingAs($teacher->user);
        $this->get(route('attendance.show', $session))->assertOk();
        $this->assertDatabaseCount('attendance_records', 0);
        $this->post(route('attendance.approve', $session), ['attendance' => [$student->id => 'absent']])->assertRedirect(route('attendance.show', $session));
        $this->assertDatabaseHas('attendance_records', ['class_session_id' => $session->id, 'student_id' => $student->id, 'status' => 'absent']);
        $this->assertDatabaseHas('class_sessions', ['id' => $session->id, 'status' => 'approved']);

        $this->actingAs($admin)->post(route('attendance.correct', $session), ['attendance' => [AttendanceRecord::first()->id => 'present'], 'reason' => 'تصحيح بعد مراجعة كشف الحضور'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('attendance_records', ['class_session_id' => $session->id, 'student_id' => $student->id, 'status' => 'present']);
        $this->assertDatabaseHas('attendance_adjustments', ['attendance_record_id' => AttendanceRecord::first()->id, 'old_status' => 'absent', 'new_status' => 'present', 'changed_by' => $admin->id]);
        $this->assertSame(1, AttendanceAdjustment::count());
    }

    public function test_course_enrollment_and_memorization_records_are_saved(): void
    {
        $admin = $this->account(User::ROLE_ADMIN, 'admin-learning');
        $student = $this->student('student-learning');
        $teacher = $this->teacher('teacher-learning');
        $course = Course::create(['name' => 'دورة تجريبية', 'status' => 'planned']);

        $this->actingAs($admin)->post(route('admin.courses.enrollments.store', $course), ['student_id' => $student->id, 'enrolled_at' => now()->toDateString()])->assertSessionHasNoErrors();
        $this->assertSame(1, CourseEnrollment::count());
        $this->post(route('memorization.store'), ['student_id' => $student->id, 'teacher_id' => $teacher->id, 'recited_at' => now()->toDateString(), 'record_type' => 'revision', 'surah' => 'البقرة', 'from_ayah' => 1, 'to_ayah' => 5, 'amount' => 'نصف صفحة'])->assertRedirect(route('memorization.index'));
        $this->assertSame(1, MemorizationRecord::count());
    }

    public function test_teacher_cannot_access_admin_data_or_reports(): void
    {
        $teacher = $this->teacher('teacher-scope');
        $this->actingAs($teacher->user)->get(route('admin.students.index'))->assertForbidden();
        $this->get(route('admin.reports.index'))->assertForbidden();
    }

    public function test_report_filters_and_summarizes_approved_attendance(): void
    {
        $admin = $this->account(User::ROLE_ADMIN, 'admin-report');
        $student = $this->student('student-report');
        $circle = Circle::create(['name' => 'حلقة التقرير', 'is_active' => true]);
        $today = now()->toDateString();
        $yesterday = now()->copy()->subDay()->toDateString();
        foreach ([['present', $today], ['absent', $yesterday]] as [$status, $date]) {
            $session = ClassSession::create(['circle_id' => $circle->id, 'session_date' => $date, 'status' => 'approved', 'approved_by' => $admin->id, 'approved_at' => now()]);
            AttendanceRecord::create(['class_session_id' => $session->id, 'student_id' => $student->id, 'status' => $status]);
        }

        $this->assertSame(2, ClassSession::count());
        $this->actingAs($admin)->get(route('admin.reports.index', ['from' => $yesterday, 'to' => $today]))
            ->assertOk()->assertSee($student->fresh()->short_name)->assertSee('50.0');
    }

    public function test_archived_student_can_be_restored_and_reactivated(): void
    {
        $admin = $this->account(User::ROLE_ADMIN, 'admin-restore');
        $student = $this->student('student-restore');

        $this->actingAs($admin)->get(route('admin.students.index'))->assertOk()->assertSee('أرشفة الطالب');

        $this->actingAs($admin)->delete(route('admin.students.destroy', $student))->assertRedirect();
        $this->assertSoftDeleted('students', ['id' => $student->id]);
        $this->assertDatabaseHas('users', ['id' => $student->user_id, 'is_active' => false]);
        $this->get(route('admin.students.trashed'))->assertOk();
        $this->post(route('admin.students.restore', $student->id))->assertRedirect(route('admin.students.trashed'));
        $this->assertDatabaseHas('students', ['id' => $student->id, 'deleted_at' => null]);
        $this->assertDatabaseHas('users', ['id' => $student->user_id, 'is_active' => true]);
    }

    public function test_admin_can_send_bulk_notification_to_selected_students_only(): void
    {
        $admin = $this->account(User::ROLE_ADMIN, 'admin-bulk-msg');
        $one = $this->student('bulk-student-one');
        $two = $this->student('bulk-student-two');
        $three = $this->student('bulk-student-three');

        $this->actingAs($admin)->get(route('admin.students.index'))
            ->assertOk()
            ->assertSee('إرسال إشعار للمحددين');

        $this->actingAs($admin)->post(route('admin.students.bulk-messages'), [
            'title' => 'إشعار جماعي',
            'body' => 'نص الإشعار الجماعي',
            'student_ids' => [$one->id, $two->id],
        ])->assertRedirect();

        $this->assertDatabaseHas('student_messages', ['student_id' => $one->id, 'title' => 'إشعار جماعي', 'sent_by' => $admin->id]);
        $this->assertDatabaseHas('student_messages', ['student_id' => $two->id, 'title' => 'إشعار جماعي']);
        $this->assertDatabaseMissing('student_messages', ['student_id' => $three->id]);

        $teacher = $this->teacher('teacher-whatsapp');
        $teacher->update(['phone' => '0599123456']);
        $this->assertSame('970599123456', $teacher->fresh()->whatsapp_number);
    }

    public function test_management_and_dashboard_pages_render_for_their_roles(): void
    {
        $admin = $this->account(User::ROLE_ADMIN, 'admin-pages');
        $teacher = $this->teacher('teacher-pages');
        $student = $this->student('student-pages');
        $circle = Circle::create(['name' => 'حلقة الصفحات', 'teacher_id' => $teacher->id, 'is_active' => true]);
        $student->enrollments()->create(['circle_id' => $circle->id, 'started_at' => now()->toDateString(), 'status' => 'active', 'created_by' => $admin->id]);
        $course = Course::create(['name' => 'دورة الصفحات', 'status' => 'planned']);
        $session = ClassSession::create(['circle_id' => $circle->id, 'session_date' => now()->toDateString(), 'status' => 'draft']);

        $this->actingAs($admin);
        foreach ([
            route('admin.dashboard'), route('admin.students.index'), route('admin.students.create'), route('admin.students.edit', $student),
            route('admin.teachers.index'), route('admin.teachers.create'), route('admin.teachers.edit', $teacher),
            route('admin.circles.index'), route('admin.circles.create'), route('admin.circles.show', $circle), route('admin.circles.edit', $circle),
            route('admin.courses.index'), route('admin.courses.create'), route('admin.courses.show', $course), route('admin.courses.edit', $course),
            route('attendance.index'), route('attendance.create'), route('attendance.show', $session), route('memorization.index'), route('memorization.create'), route('admin.reports.index'),
        ] as $url) {
            $this->get($url)->assertOk();
        }

        $this->actingAs($teacher->user)->get(route('teacher.dashboard'))->assertOk();
        $this->get(route('teacher.circles.index'))->assertOk();
        $this->get(route('teacher.circles.show', $circle))->assertOk();
        $this->get(route('teacher.students.show', $student))->assertOk();
        $this->actingAs($student->user)->get(route('student.dashboard'))->assertOk();
    }

    public function test_admin_can_bulk_archive_selected_students_and_teachers_with_select_all(): void
    {
        $admin = $this->account(User::ROLE_ADMIN, 'admin-bulk-archive');
        $one = $this->student('bulk-archive-one');
        $two = $this->student('bulk-archive-two');
        $three = $this->student('bulk-archive-three');
        $teacherOne = $this->teacher('bulk-archive-tone');
        $teacherTwo = $this->teacher('bulk-archive-ttwo');

        $this->actingAs($admin)->get(route('admin.students.index'))->assertOk()->assertSee('أرشفة المحددين');
        $this->get(route('admin.teachers.index'))->assertOk()->assertSee('أرشفة المحددين');

        $this->post(route('admin.students.bulk-archive'), ['student_ids' => [$one->id, $two->id]])->assertRedirect();
        $this->assertSoftDeleted('students', ['id' => $one->id]);
        $this->assertSoftDeleted('students', ['id' => $two->id]);
        $this->assertDatabaseHas('students', ['id' => $three->id, 'deleted_at' => null]);
        $this->assertDatabaseHas('users', ['id' => $one->user_id, 'is_active' => false]);

        $this->post(route('admin.teachers.bulk-archive'), ['teacher_ids' => [$teacherOne->id, $teacherTwo->id]])->assertRedirect();
        $this->assertSoftDeleted('teachers', ['id' => $teacherOne->id]);
        $this->assertSoftDeleted('teachers', ['id' => $teacherTwo->id]);
        $this->assertDatabaseHas('users', ['id' => $teacherOne->user_id, 'is_active' => false]);
    }

    public function test_admin_can_bulk_restore_and_permanently_delete_from_archive_with_select_all(): void
    {
        $admin = $this->account(User::ROLE_ADMIN, 'admin-archive-bulk');
        $one = $this->student('archive-student-one');
        $two = $this->student('archive-student-two');
        $three = $this->student('archive-student-three');
        $teacher = $this->teacher('archive-teacher-del');
        $circle = Circle::create(['name' => 'حلقة الحذف النهائي', 'teacher_id' => $teacher->id, 'is_active' => true]);
        $one->enrollments()->create(['circle_id' => $circle->id, 'started_at' => now()->toDateString(), 'status' => 'active', 'created_by' => $admin->id]);
        MemorizationRecord::create(['student_id' => $one->id, 'teacher_id' => $teacher->id, 'circle_id' => $circle->id, 'recited_at' => now()->toDateString(), 'surah' => 'الفاتحة', 'from_ayah' => 1, 'to_ayah' => 7]);

        $this->actingAs($admin)->delete(route('admin.students.destroy', $one));
        $this->delete(route('admin.students.destroy', $two));
        $this->delete(route('admin.students.destroy', $three));
        $this->delete(route('admin.teachers.destroy', $teacher));

        $this->get(route('admin.students.trashed'))->assertOk()->assertSee('حذف نهائي للمحددين');
        $this->get(route('admin.teachers.trashed'))->assertOk()->assertSee('حذف نهائي للمحددين');

        $this->post(route('admin.students.bulk-restore'), ['student_ids' => [$two->id]])->assertRedirect(route('admin.students.trashed'));
        $this->assertDatabaseHas('students', ['id' => $two->id, 'deleted_at' => null]);
        $this->assertDatabaseHas('users', ['id' => $two->user_id, 'is_active' => true]);

        $this->post(route('admin.students.bulk-force-delete'), ['student_ids' => [$one->id, $three->id]])->assertRedirect(route('admin.students.trashed'));
        $this->assertDatabaseMissing('students', ['id' => $one->id]);
        $this->assertDatabaseMissing('students', ['id' => $three->id]);
        $this->assertDatabaseMissing('users', ['id' => $one->user_id]);
        $this->assertDatabaseMissing('circle_enrollments', ['student_id' => $one->id]);
        $this->assertDatabaseMissing('memorization_records', ['student_id' => $one->id]);
        $this->assertDatabaseHas('students', ['id' => $two->id]);

        $this->delete(route('admin.teachers.force-delete', $teacher->id))->assertRedirect(route('admin.teachers.trashed'));
        $this->assertDatabaseMissing('teachers', ['id' => $teacher->id]);
        $this->assertDatabaseMissing('users', ['id' => $teacher->user_id]);
        $this->assertDatabaseHas('circles', ['id' => $circle->id, 'teacher_id' => null]);
    }

    public function test_admin_can_permanently_delete_circle_and_course(): void
    {
        $admin = $this->account(User::ROLE_ADMIN, 'admin-delete-entities');
        $student = $this->student('delete-entity-student');
        $circle = Circle::create(['name' => 'حلقة للحذف', 'is_active' => true]);
        $student->enrollments()->create(['circle_id' => $circle->id, 'started_at' => now()->toDateString(), 'status' => 'active', 'created_by' => $admin->id]);
        $course = Course::create(['name' => 'دورة للحذف', 'status' => 'active']);
        $course->enrollments()->create(['student_id' => $student->id, 'enrolled_at' => now()->toDateString(), 'status' => 'active']);

        $this->actingAs($admin);

        $this->get(route('admin.circles.index'))->assertOk()->assertSee('حذف');
        $this->get(route('admin.courses.index'))->assertOk()->assertSee('حذف');

        // Circle with active students cannot be deleted yet.
        $this->delete(route('admin.circles.destroy', $circle))->assertSessionHasErrors('circle');
        $this->assertDatabaseHas('circles', ['id' => $circle->id]);

        $student->enrollments()->where('circle_id', $circle->id)->update(['status' => 'withdrawn', 'ended_at' => now()->toDateString()]);
        $this->delete(route('admin.circles.destroy', $circle))->assertRedirect(route('admin.circles.index'));
        $this->assertDatabaseMissing('circles', ['id' => $circle->id]);
        $this->assertDatabaseMissing('circle_enrollments', ['circle_id' => $circle->id]);

        $this->delete(route('admin.courses.destroy', $course))->assertRedirect(route('admin.courses.index'));
        $this->assertDatabaseMissing('courses', ['id' => $course->id]);
        $this->assertDatabaseMissing('course_enrollments', ['course_id' => $course->id]);
    }

    public function test_transfer_history_shows_only_in_student_details(): void
    {
        $admin = $this->account(User::ROLE_ADMIN, 'admin-transfer-view');
        $student = $this->student('student-transfer-view');
        $first = Circle::create(['name' => 'حلقة البداية', 'is_active' => true]);
        $second = Circle::create(['name' => 'حلقة المقصد', 'is_active' => true]);

        $this->actingAs($admin)->post(route('admin.circles.enrollments.store', $first), ['student_id' => $student->id, 'started_at' => now()->toDateString()])->assertSessionHasNoErrors();
        $this->post(route('admin.circles.enrollments.store', $second), ['student_id' => $student->id, 'started_at' => now()->addDay()->toDateString()])->assertSessionHasNoErrors();

        $this->get(route('admin.students.show', $student))->assertOk()->assertSee('سجل الانتقالات')->assertSee('حلقة البداية')->assertSee('حلقة المقصد');
        $this->get(route('admin.circles.show', $first))->assertOk()->assertDontSee('سجل الانتقالات');
        $this->get(route('admin.circles.show', $second))->assertOk()->assertDontSee('سجل الانتقالات');
    }

    public function test_student_create_form_has_four_name_parts_and_national_id_and_uses_them(): void
    {
        $admin = $this->account(User::ROLE_ADMIN, 'admin-student-name');

        $this->actingAs($admin)->get(route('admin.students.create'))->assertOk()
            ->assertSee('الاسم الأول')->assertSee('اسم الأب')->assertSee('اسم الجد')
            ->assertSee('اسم العائلة')->assertSee('رقم الهوية');

        $this->post(route('admin.students.store'), [
            'first_name' => 'محمد', 'father_name' => 'أحمد', 'grandfather_name' => 'خالد', 'family_name' => 'النجار',
            'national_id' => '012345678', 'username' => 'mohammed-a', 'password' => '1234',
        ])->assertRedirect(route('admin.students.index'));
        $this->assertDatabaseHas('users', ['username' => 'mohammed-a', 'name' => 'محمد أحمد خالد النجار']);
        $this->assertDatabaseHas('students', [
            'first_name' => 'محمد', 'father_name' => 'أحمد', 'grandfather_name' => 'خالد',
            'family_name' => 'النجار', 'national_id' => '012345678',
        ]);
    }
}
