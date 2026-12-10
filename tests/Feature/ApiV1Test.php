<?php

namespace Tests\Feature;

use App\Models\Circle;
use App\Models\Course;
use App\Models\Student;
use App\Models\Teacher;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ApiV1Test extends TestCase
{
    use RefreshDatabase;

    private function createAdmin(string $username = 'api-admin'): User
    {
        return User::create([
            'name' => 'مدير المركز',
            'username' => $username,
            'password' => Hash::make('Password123456'),
            'role' => User::ROLE_ADMIN,
            'is_active' => true,
        ]);
    }

    private function createTeacher(string $username = 'api-teacher'): Teacher
    {
        $user = User::create([
            'name' => 'الشيخ محمد',
            'username' => $username,
            'password' => Hash::make('Password123456'),
            'role' => User::ROLE_TEACHER,
            'is_active' => true,
        ]);

        return Teacher::create(['user_id' => $user->id, 'phone' => '0591111111', 'qualification' => 'إجازة']);
    }

    private function createStudent(string $username = 'api-student', string $stage = 'primary'): Student
    {
        $user = User::create([
            'name' => 'الطالب أحمد',
            'username' => $username,
            'password' => Hash::make('Password123456'),
            'role' => User::ROLE_STUDENT,
            'is_active' => true,
        ]);

        return Student::create([
            'user_id' => $user->id,
            'education_stage' => $stage,
            'guardian_phone' => '0592222222',
            'guardian_phone_country_code' => '+970',
        ]);
    }

    private function apiWithToken(string $token): self
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($token);
    }

    public function test_login_and_inactive_user_and_logout_across_all_roles(): void
    {
        $admin = $this->createAdmin();
        $teacher = $this->createTeacher();
        $student = $this->createStudent();

        foreach ([$admin->username, $teacher->user->username, $student->user->username] as $uname) {
            $res = $this->postJson('/api/v1/auth/login', [
                'username' => $uname,
                'password' => 'Password123456',
                'device_name' => 'phpunit',
            ]);
            $res->assertOk()->assertJsonStructure(['token', 'user' => ['id', 'name', 'username', 'role', 'is_active']]);
            $token = $res->json('token');

            $this->apiWithToken($token)->getJson('/api/v1/auth/me')->assertOk()->assertJsonPath('username', $uname);
            $this->apiWithToken($token)->postJson('/api/v1/auth/logout')->assertOk();
        }

        // Inactive account cannot login
        $student->user->update(['is_active' => false]);
        $this->postJson('/api/v1/auth/login', [
            'username' => $student->user->username,
            'password' => 'Password123456',
        ])->assertStatus(403);
    }

    public function test_role_permissions_enforced_on_all_portals(): void
    {
        $admin = $this->createAdmin();
        $teacherA = $this->createTeacher('teacher-a');
        $teacherB = $this->createTeacher('teacher-b');
        $student = $this->createStudent('student-perm');

        $circleB = Circle::create(['name' => 'حلقة ب', 'teacher_id' => $teacherB->id, 'is_active' => true]);

        $adminToken = $this->postJson('/api/v1/auth/login', ['username' => $admin->username, 'password' => 'Password123456'])->json('token');
        $teacherToken = $this->postJson('/api/v1/auth/login', ['username' => $teacherA->user->username, 'password' => 'Password123456'])->json('token');
        $studentToken = $this->postJson('/api/v1/auth/login', ['username' => $student->user->username, 'password' => 'Password123456'])->json('token');

        // Student denied admin, teacher, attendance, memorization
        $this->apiWithToken($studentToken)->getJson('/api/v1/admin/dashboard')->assertForbidden();
        $this->apiWithToken($studentToken)->getJson('/api/v1/teacher/dashboard')->assertForbidden();
        $this->apiWithToken($studentToken)->getJson('/api/v1/attendance')->assertForbidden();
        $this->apiWithToken($studentToken)->getJson('/api/v1/memorization')->assertForbidden();

        // Teacher denied admin, student, and another teacher's circle/student
        $this->apiWithToken($teacherToken)->getJson('/api/v1/admin/dashboard')->assertForbidden();
        $this->apiWithToken($teacherToken)->getJson('/api/v1/student/dashboard')->assertForbidden();
        $this->apiWithToken($teacherToken)->getJson('/api/v1/teacher/circles/'.$circleB->id)->assertForbidden();
        $this->apiWithToken($teacherToken)->getJson('/api/v1/teacher/students/'.$student->id)->assertNotFound();

        // Admin denied teacher & student personal portals
        $this->apiWithToken($adminToken)->getJson('/api/v1/teacher/dashboard')->assertForbidden();
        $this->apiWithToken($adminToken)->getJson('/api/v1/student/dashboard')->assertForbidden();
    }

    public function test_full_admin_teacher_student_api_operations_flow(): void
    {
        $admin = $this->createAdmin();
        $adminToken = $this->postJson('/api/v1/auth/login', ['username' => $admin->username, 'password' => 'Password123456'])->json('token');

        // Create teacher
        $tRes = $this->withToken($adminToken)->postJson('/api/v1/admin/teachers', [
            'name' => 'الشيخ طارق',
            'username' => 'teacher_tareq',
            'password' => 'Password123456',
            'phone' => '0593333333',
            'qualification' => 'حافظ مجاز',
        ])->assertCreated();
        $teacherId = $tRes->json('id');

        // Update, archive, restore teacher
        $this->withToken($adminToken)->putJson("/api/v1/admin/teachers/{$teacherId}", [
            'name' => 'الشيخ طارق المحدث',
            'username' => 'teacher_tareq',
            'is_active' => true,
        ])->assertOk()->assertJsonPath('name', 'الشيخ طارق المحدث');
        $this->withToken($adminToken)->deleteJson("/api/v1/admin/teachers/{$teacherId}")->assertOk();
        $this->withToken($adminToken)->getJson('/api/v1/admin/teachers/trashed')->assertOk()->assertJsonCount(1);
        $this->withToken($adminToken)->postJson("/api/v1/admin/teachers/{$teacherId}/restore")->assertOk();

        // Create student
        $sRes = $this->withToken($adminToken)->postJson('/api/v1/admin/students', [
            'username' => 'student_ziad',
            'password' => 'Password123456',
            'guardian_phone' => '0594444444',
            'guardian_phone_country_code' => '+970',
            'education_stage' => 'primary',
        ])->assertCreated();
        $studentId = $sRes->json('id');

        // Update student & send message
        $this->withToken($adminToken)->putJson("/api/v1/admin/students/{$studentId}", [
            'name' => 'زياد العلي',
            'username' => 'student_ziad',
            'guardian_phone' => '0594444444',
            'guardian_phone_country_code' => '+970',
            'education_stage' => 'primary',
            'tested_juz' => [1, 2],
            'is_active' => true,
        ])->assertOk()->assertJsonPath('name', 'زياد العلي');

        $this->withToken($adminToken)->postJson("/api/v1/admin/students/{$studentId}/messages", [
            'title' => 'إشعار تجربة',
            'body' => 'يرجى الحضور مبكرًا.',
        ])->assertCreated();

        $detail = $this->withToken($adminToken)->getJson("/api/v1/admin/students/{$studentId}")->assertOk();
        $messageId = $detail->json('messages.0.id');
        $this->assertNotNull($messageId);

        // Create two circles, enroll, transfer, remove
        $c1 = $this->withToken($adminToken)->postJson('/api/v1/admin/circles', [
            'name' => 'حلقة الفجر',
            'teacher_id' => $teacherId,
            'education_stage' => 'primary',
            'study_days' => ['الأحد', 'الثلاثاء'],
            'is_active' => true,
        ])->assertCreated()->json('id');

        $c2 = $this->withToken($adminToken)->postJson('/api/v1/admin/circles', [
            'name' => 'حلقة العصر',
            'teacher_id' => $teacherId,
            'education_stage' => 'primary',
            'study_days' => ['الاثنين'],
            'is_active' => true,
        ])->assertCreated()->json('id');

        $yesterday = now()->subDays(2)->toDateString();
        $today = now()->toDateString();

        $this->withToken($adminToken)->postJson("/api/v1/admin/circles/{$c1}/enrollments", [
            'student_ids' => [$studentId],
            'started_at' => $yesterday,
        ])->assertOk();

        $this->withToken($adminToken)->postJson("/api/v1/admin/circles/{$c1}/students/{$studentId}/transfer", [
            'target_circle_id' => $c2,
            'started_at' => $today,
            'reason' => 'تناسب الوقت',
        ])->assertOk();

        $this->withToken($adminToken)->getJson("/api/v1/admin/circles/{$c2}")
            ->assertOk()
            ->assertJsonCount(1, 'enrollments')
            ->assertJsonCount(1, 'transfers');

        // Create course, enroll, unenroll, cancel
        $courseId = $this->withToken($adminToken)->postJson('/api/v1/admin/courses', [
            'name' => 'دورة التجويد',
            'education_stage' => 'primary',
            'status' => 'active',
        ])->assertCreated()->json('id');

        $this->withToken($adminToken)->postJson("/api/v1/admin/courses/{$courseId}/enrollments", [
            'student_ids' => [$studentId],
            'enrolled_at' => $today,
        ])->assertOk();

        $courseDetail = $this->withToken($adminToken)->getJson("/api/v1/admin/courses/{$courseId}")->assertOk();
        $enrollmentId = $courseDetail->json('enrollments.0.id');

        // Teacher portal & attendance & memorization
        $teacherToken = $this->postJson('/api/v1/auth/login', ['username' => 'teacher_tareq', 'password' => 'Password123456'])->json('token');
        $this->apiWithToken($teacherToken)->getJson('/api/v1/teacher/dashboard')->assertOk()->assertJsonCount(2, 'circles');
        $this->apiWithToken($teacherToken)->getJson("/api/v1/teacher/circles/{$c2}")->assertOk()->assertJsonCount(1, 'enrollments');
        $this->apiWithToken($teacherToken)->getJson("/api/v1/teacher/students/{$studentId}")->assertOk();

        $sessionId = $this->apiWithToken($teacherToken)->postJson('/api/v1/attendance', [
            'circle_id' => $c2,
            'session_date' => $today,
        ])->assertCreated()->json('id');

        $this->apiWithToken($teacherToken)->postJson("/api/v1/attendance/{$sessionId}/approve", [
            'attendance' => [(string) $studentId => 'present'],
        ])->assertOk();

        // Teacher cannot correct approved session; Admin can
        $sessionDetail = $this->apiWithToken($adminToken)->getJson("/api/v1/attendance/{$sessionId}")->assertOk();
        $recordId = $sessionDetail->json('records.0.id');
        $this->apiWithToken($teacherToken)->postJson("/api/v1/attendance/{$sessionId}/correct", [
            'attendance' => [(string) $recordId => 'absent'],
            'reason' => 'محاولة معلم',
        ])->assertForbidden();

        $this->apiWithToken($adminToken)->postJson("/api/v1/attendance/{$sessionId}/correct", [
            'attendance' => [(string) $recordId => 'absent'],
            'reason' => 'تصحيح إداري',
        ])->assertOk();

        // Teacher creates memorization record
        $this->apiWithToken($teacherToken)->getJson('/api/v1/memorization/options')->assertOk();
        $this->apiWithToken($teacherToken)->postJson('/api/v1/memorization', [
            'student_id' => $studentId,
            'circle_id' => $c2,
            'recited_at' => $today,
            'record_type' => 'memorization',
            'surah' => 'الفاتحة',
            'from_ayah' => 1,
            'to_ayah' => 7,
            'amount' => 'سورة كاملة',
            'notes' => 'ممتاز',
        ])->assertCreated();

        $this->apiWithToken($teacherToken)->getJson('/api/v1/memorization/previous?student_id='.$studentId.'&surah='.urlencode('الفاتحة'))
            ->assertOk()
            ->assertJsonPath('current_position.surah', 'الفاتحة')
            ->assertJsonPath('current_position.ayah', 7);

        // Student portal: dashboard, profile update, notifications, mark read
        $studentToken = $this->postJson('/api/v1/auth/login', ['username' => 'student_ziad', 'password' => 'Password123456'])->json('token');
        $this->apiWithToken($studentToken)->getJson('/api/v1/student/dashboard')
            ->assertOk()
            ->assertJsonPath('absent_count', 1)
            ->assertJsonPath('unread_notifications_count', 1)
            ->assertJsonCount(1, 'memorization_records')
            ->assertJsonCount(1, 'course_enrollments');

        $this->apiWithToken($studentToken)->putJson('/api/v1/student/profile', [
            'name' => 'زياد العلي المعدل',
            'birth_date' => '2014-05-01',
            'address' => 'جنين',
            'school' => 'مدرسة النجاح',
            'grade' => 'السادس',
            'phone' => '0595555555',
            'guardian_phone' => '0594444444',
            'guardian_phone_country_code' => '+970',
        ])->assertOk();

        $this->apiWithToken($studentToken)->getJson('/api/v1/student/notifications')->assertOk()->assertJsonPath('unread_count', 1);
        $this->apiWithToken($studentToken)->postJson("/api/v1/student/notifications/{$messageId}/read")->assertOk();
        $this->apiWithToken($studentToken)->getJson('/api/v1/student/notifications')->assertOk()->assertJsonPath('unread_count', 0);

        // Admin reports & unenroll & remove student & archive student -> restore student
        $this->apiWithToken($adminToken)->getJson('/api/v1/admin/reports')->assertOk()->assertJsonPath('totals.sessions', 1);
        $this->apiWithToken($adminToken)->deleteJson("/api/v1/admin/courses/{$courseId}/enrollments/{$enrollmentId}")->assertOk();
        $this->apiWithToken($adminToken)->deleteJson("/api/v1/admin/courses/{$courseId}")->assertOk();
        $this->apiWithToken($adminToken)->deleteJson("/api/v1/admin/circles/{$c2}/students/{$studentId}")->assertOk();
        $this->apiWithToken($adminToken)->deleteJson("/api/v1/admin/circles/{$c1}")->assertOk();
        $this->apiWithToken($adminToken)->deleteJson("/api/v1/admin/students/{$studentId}")->assertOk();
        $this->apiWithToken($adminToken)->getJson('/api/v1/admin/students/trashed')->assertOk()->assertJsonCount(1);
        $this->apiWithToken($adminToken)->postJson("/api/v1/admin/students/{$studentId}/restore")->assertOk();
    }
}
