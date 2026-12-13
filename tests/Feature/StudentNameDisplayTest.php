<?php

namespace Tests\Feature;

use App\Models\AttendanceRecord;
use App\Models\Circle;
use App\Models\ClassSession;
use App\Models\Student;
use App\Models\Teacher;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StudentNameDisplayTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Teacher $teacher;

    private Circle $circle;

    private Student $student;

    private string $sessionDate;

    protected function setUp(): void
    {
        parent::setUp();

        $this->sessionDate = now()->toDateString();
        $this->admin = User::factory()->create(['role' => User::ROLE_ADMIN, 'username' => 'name-admin']);
        $teacherUser = User::factory()->create(['role' => User::ROLE_TEACHER, 'username' => 'name-teacher']);
        $this->teacher = Teacher::create(['user_id' => $teacherUser->id]);
        $this->circle = Circle::create(['name' => 'حلقة الأسماء', 'teacher_id' => $this->teacher->id, 'is_active' => true]);

        $studentUser = User::factory()->create([
            'role' => User::ROLE_STUDENT, 'username' => 'name-student',
            'name' => 'أحمد محمد خالد النجار',
        ]);
        $this->student = Student::create([
            'user_id' => $studentUser->id,
            'first_name' => 'أحمد', 'father_name' => 'محمد',
            'grandfather_name' => 'خالد', 'family_name' => 'النجار',
            'national_id' => '012345678',
        ]);
        $this->student->enrollments()->create([
            'circle_id' => $this->circle->id,
            'started_at' => $this->sessionDate,
            'status' => 'active',
            'created_by' => $this->admin->id,
        ]);

        $session = ClassSession::create([
            'circle_id' => $this->circle->id,
            'session_date' => $this->sessionDate,
            'status' => 'approved',
            'approved_by' => $this->admin->id,
            'approved_at' => now(),
        ]);
        AttendanceRecord::create(['class_session_id' => $session->id, 'student_id' => $this->student->id, 'status' => 'present']);
        $this->approvedSession = $session;
    }

    private ClassSession $approvedSession;

    public function test_name_accessors_from_stored_parts(): void
    {
        $this->assertSame('أحمد محمد خالد النجار', $this->student->full_name);
        $this->assertSame('أحمد النجار', $this->student->short_name);
        $this->assertSame('أحمد', $this->student->given_name);
        $this->assertSame('012345678', $this->student->national_id);
    }

    public function test_name_accessors_derive_from_legacy_user_name_without_parts(): void
    {
        $user = User::factory()->create(['role' => User::ROLE_STUDENT, 'username' => 'legacy-student', 'name' => 'سارة خليل إبراهيم حسن']);
        $legacy = Student::create(['user_id' => $user->id]);

        $this->assertSame('سارة خليل إبراهيم حسن', $legacy->full_name);
        $this->assertSame('سارة حسن', $legacy->short_name);
        $this->assertSame('سارة', $legacy->given_name);
        $this->assertSame('خليل', $legacy->father_name);
        $this->assertSame('إبراهيم', $legacy->grandfather_name);
        $this->assertSame('حسن', $legacy->family_name);
    }

    public function test_admin_detail_shows_full_name_and_national_id_elsewhere_short_name(): void
    {
        $this->actingAs($this->admin)
            ->get(route('admin.students.show', $this->student))
            ->assertOk()
            ->assertSee('أحمد محمد خالد النجار')
            ->assertSee('012345678');

        $this->actingAs($this->admin)
            ->get(route('admin.students.index'))
            ->assertOk()
            ->assertSee('أحمد النجار')
            ->assertDontSee('أحمد محمد خالد النجار');
    }

    public function test_teacher_student_detail_shows_full_name_and_national_id(): void
    {
        $this->actingAs($this->teacher->user)
            ->get(route('teacher.students.show', $this->student))
            ->assertOk()
            ->assertSee('أحمد محمد خالد النجار')
            ->assertSee('012345678');
    }

    public function test_student_welcome_card_shows_first_name_only(): void
    {
        $this->actingAs($this->student->user)
            ->get(route('student.dashboard'))
            ->assertOk()
            ->assertSee('مرحبًا، أحمد')
            ->assertDontSee('أحمد محمد خالد النجار');
    }

    public function test_attendance_page_shows_short_name_and_flows_still_work(): void
    {
        $this->actingAs($this->teacher->user)
            ->get(route('attendance.show', $this->approvedSession))
            ->assertOk()
            ->assertSee('أحمد النجار')
            ->assertDontSee('أحمد محمد خالد النجار');
    }

    public function test_national_id_must_be_exactly_nine_digits_and_unique_with_leading_zero_preserved(): void
    {
        $payload = [
            'first_name' => 'جديد', 'father_name' => 'طالب', 'grandfather_name' => 'الأول', 'family_name' => 'الحديث',
            'username' => 'nid-student', 'password' => '1234',
        ];

        $this->actingAs($this->admin)->from(route('admin.students.create'))
            ->post(route('admin.students.store'), $payload + ['national_id' => '01234567'])
            ->assertSessionHasErrors('national_id');

        $this->actingAs($this->admin)->from(route('admin.students.create'))
            ->post(route('admin.students.store'), $payload + ['national_id' => '01234abcd'])
            ->assertSessionHasErrors('national_id');

        $this->actingAs($this->admin)->from(route('admin.students.create'))
            ->post(route('admin.students.store'), $payload + ['national_id' => '012345678'])
            ->assertSessionHasErrors('national_id');
        $this->assertDatabaseMissing('users', ['username' => 'nid-student']);

        // Valid value is stored verbatim, leading zero included.
        $this->actingAs($this->admin)
            ->post(route('admin.students.store'), $payload + ['national_id' => '098765432'])
            ->assertRedirect(route('admin.students.index'));
        $this->assertDatabaseHas('students', ['national_id' => '098765432']);
        $this->assertSame('098765432', Student::whereHas('user', fn ($u) => $u->where('username', 'nid-student'))->firstOrFail()->national_id);
    }

    public function test_update_keeps_same_national_id_and_syncs_full_name(): void
    {
        $this->actingAs($this->admin)
            ->put(route('admin.students.update', $this->student), [
                'first_name' => 'أحمد', 'father_name' => 'محمود', 'grandfather_name' => 'خالد', 'family_name' => 'النجار',
                'national_id' => '012345678',
                'username' => 'name-student', 'is_active' => '1',
            ])->assertRedirect(route('admin.students.index'));

        $this->assertDatabaseHas('students', ['id' => $this->student->id, 'father_name' => 'محمود', 'national_id' => '012345678']);
        $this->assertDatabaseHas('users', ['id' => $this->student->user_id, 'name' => 'أحمد محمود خالد النجار']);
    }

    public function test_search_matches_any_name_part_short_name_and_national_id(): void
    {
        foreach (['خالد', 'النجار', 'أحمد النجار', 'أحمد محمد خالد النجار', '012345678', 'أحمد'] as $term) {
            $this->actingAs($this->admin)
                ->get(route('admin.students.index', ['q' => $term]))
                ->assertOk()
                ->assertSee('أحمد النجار');
        }

        $this->actingAs($this->admin)
            ->get(route('admin.students.index', ['q' => 'غيرموجود']))
            ->assertOk()
            ->assertDontSee('أحمد النجار');
    }

    public function test_monthly_reports_search_matches_grandfather_name_and_national_id(): void
    {
        $this->actingAs($this->teacher->user)
            ->get(route('reports.index', ['search' => 'خالد']))
            ->assertOk()
            ->assertSee('أحمد النجار');

        $this->actingAs($this->teacher->user)
            ->get(route('reports.index', ['search' => '012345678']))
            ->assertOk()
            ->assertSee('أحمد النجار');
    }
}
