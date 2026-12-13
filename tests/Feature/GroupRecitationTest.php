<?php

namespace Tests\Feature;

use App\Models\AttendanceRecord;
use App\Models\Circle;
use App\Models\ClassSession;
use App\Models\MemorizationRecord;
use App\Models\Student;
use App\Models\Teacher;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GroupRecitationTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Teacher $teacher;

    private Circle $circle;

    private ClassSession $session;

    private string $sessionDate;

    private Student $fresh;

    private Student $storedPosition;

    private Student $withHistory;

    private Student $absent;

    private Student $juzTransition;

    protected function setUp(): void
    {
        parent::setUp();

        $this->sessionDate = now()->toDateString();
        $this->admin = User::factory()->create(['role' => User::ROLE_ADMIN, 'username' => 'gr-admin']);
        $this->teacher = $this->makeTeacher('gr-teacher');
        $otherTeacher = $this->makeTeacher('gr-other-teacher');
        $this->circle = Circle::create(['name' => 'حلقة التسميع الجماعي', 'teacher_id' => $this->teacher->id, 'is_active' => true]);
        Circle::create(['name' => 'حلقة أخرى', 'teacher_id' => $otherTeacher->id, 'is_active' => true]);

        $this->fresh = $this->makeStudent('gr-fresh');
        $this->storedPosition = $this->makeStudent('gr-stored', ['current_surah' => 'الناس', 'current_ayah' => 6]);
        $this->withHistory = $this->makeStudent('gr-history');
        $this->absent = $this->makeStudent('gr-absent');
        $this->juzTransition = $this->makeStudent('gr-juz', ['current_surah' => 'النبأ', 'current_ayah' => 40]);

        foreach ([$this->fresh, $this->storedPosition, $this->withHistory, $this->absent, $this->juzTransition] as $student) {
            $student->enrollments()->create([
                'circle_id' => $this->circle->id,
                'started_at' => $this->sessionDate,
                'status' => 'active',
                'created_by' => $this->admin->id,
            ]);
        }

        // Approved attendance: everyone present except $absent.
        $this->session = ClassSession::create([
            'circle_id' => $this->circle->id,
            'session_date' => $this->sessionDate,
            'status' => 'approved',
            'approved_by' => $this->admin->id,
            'approved_at' => now(),
        ]);
        foreach ([$this->fresh, $this->storedPosition, $this->withHistory, $this->juzTransition] as $student) {
            AttendanceRecord::create(['class_session_id' => $this->session->id, 'student_id' => $student->id, 'status' => 'present']);
        }
        AttendanceRecord::create(['class_session_id' => $this->session->id, 'student_id' => $this->absent->id, 'status' => 'absent']);

        // Prior approved coverage for $withHistory: all of An-Nas yesterday.
        MemorizationRecord::create([
            'student_id' => $this->withHistory->id,
            'teacher_id' => $this->teacher->id,
            'circle_id' => $this->circle->id,
            'recited_at' => now()->subDay()->toDateString(),
            'record_type' => 'memorization',
            'surah' => 'الناس',
            'from_ayah' => 1,
            'to_ayah' => 6,
        ]);
    }

    private function makeTeacher(string $username): Teacher
    {
        $user = User::factory()->create(['role' => User::ROLE_TEACHER, 'username' => $username]);

        return Teacher::create(['user_id' => $user->id]);
    }

    private function makeStudent(string $username, array $attributes = []): Student
    {
        $user = User::factory()->create(['role' => User::ROLE_STUDENT, 'username' => $username]);

        return Student::create(['user_id' => $user->id] + $attributes);
    }

    private function previewAsTeacher(array $students, $session = null)
    {
        return $this->actingAs($this->teacher->user)
            ->postJson(route('attendance.group-recitation.preview', $session ?? $this->session), ['students' => $students]);
    }

    public function test_preview_starts_each_student_from_their_own_last_position(): void
    {
        $response = $this->previewAsTeacher([
            ['student_id' => $this->fresh->id, 'pages' => 1],
            ['student_id' => $this->storedPosition->id, 'pages' => 1],
            ['student_id' => $this->withHistory->id, 'pages' => 1],
            ['student_id' => $this->absent->id, 'pages' => 1],
        ])->assertOk();

        // Fresh student: path beginning An-Nas:1 (page 604); one page completes at Al-Ikhlas:4.
        $response->assertJsonPath('students.0.status', 'ready')
            ->assertJsonPath('students.0.range.from.surah_number', 114)
            ->assertJsonPath('students.0.range.from.ayah', 1)
            ->assertJsonPath('students.0.range.from.page', 604)
            ->assertJsonPath('students.0.range.to.surah_number', 112)
            ->assertJsonPath('students.0.range.to.ayah', 4)
            ->assertJsonPath('students.0.range.to.page', 604)
            ->assertJsonPath('students.0.range.ayah_count', 15);
        // Stored position An-Nas:6 -> next due ayah is Al-Falaq:1. With no
        // approved records, page 604 is not counted complete (same rule as
        // the weekly reports), so the first newly completed page is 603,
        // reached after 23 ayahs (Al-Falaq:1 .. Al-Kafirun:6 in path order).
        $response->assertJsonPath('students.1.range.from.surah_number', 113)
            ->assertJsonPath('students.1.range.from.ayah', 1)
            ->assertJsonPath('students.1.range.to.surah_number', 109)
            ->assertJsonPath('students.1.range.to.page', 603)
            ->assertJsonPath('students.1.range.ayah_count', 23);
        // Approved history covering An-Nas -> same start as the stored-position student.
        $response->assertJsonPath('students.2.range.from.surah_number', 113)
            ->assertJsonPath('students.2.range.from.ayah', 1);
        // Absent students are never offered a recitation range.
        $response->assertJsonPath('students.3.status', 'failed');

        // Preview writes nothing: only the one pre-existing history record exists.
        $this->assertSame(1, MemorizationRecord::count());
    }

    public function test_preview_two_pages_ends_at_page_603_completion_and_juz_transition_starts_at_juz_29(): void
    {
        $response = $this->previewAsTeacher([
            ['student_id' => $this->fresh->id, 'pages' => 2],
            ['student_id' => $this->juzTransition->id, 'pages' => 1],
        ])->assertOk();

        // Pages 604 + 603 = 15 + 14 ayahs; page 603 completes at Al-Kafirun:6 in path order.
        $response->assertJsonPath('students.0.range.to.surah_number', 109)
            ->assertJsonPath('students.0.range.to.ayah', 6)
            ->assertJsonPath('students.0.range.to.page', 603)
            ->assertJsonPath('students.0.range.ayah_count', 29);
        // Stored An-Naba:40 (end of Juz 30 on the path) -> next is Al-Mursalat:1, Juz 29.
        $response->assertJsonPath('students.1.range.from.surah_number', 77)
            ->assertJsonPath('students.1.range.from.ayah', 1)
            ->assertJsonPath('students.1.range.from.juz', 29);
    }

    public function test_save_only_for_present_students_with_positive_pages_and_attendance_is_untouched(): void
    {
        $attendanceBefore = AttendanceRecord::orderBy('id')->get(['student_id', 'status'])->toArray();

        $response = $this->actingAs($this->teacher->user)
            ->postJson(route('attendance.group-recitation.store', $this->session), ['students' => [
                ['student_id' => $this->fresh->id, 'pages' => 1],
                ['student_id' => $this->storedPosition->id, 'pages' => 0],
                ['student_id' => $this->withHistory->id, 'pages' => 1],
                ['student_id' => $this->absent->id, 'pages' => 1],
            ]])->assertOk();

        $response->assertJsonPath('students.0.status', 'saved')
            ->assertJsonPath('students.1.status', 'skipped')
            ->assertJsonPath('students.2.status', 'saved')
            ->assertJsonPath('students.3.status', 'failed')
            ->assertJsonPath('saved_count', 2)
            ->assertJsonPath('failed_count', 1);

        // Fresh student: page 604 split into its three surah segments, linked to the session.
        $freshRecords = MemorizationRecord::where('student_id', $this->fresh->id)->where('class_session_id', $this->session->id)->orderBy('id')->get();
        $this->assertCount(3, $freshRecords);
        $this->assertSame(['الناس', 'الفلق', 'الإخلاص'], $freshRecords->pluck('surah')->all());
        foreach ($freshRecords as $record) {
            $this->assertSame('memorization', $record->record_type);
            $this->assertSame($this->teacher->id, $record->teacher_id);
            $this->assertSame($this->circle->id, $record->circle_id);
            $this->assertSame($this->sessionDate, $record->recited_at->toDateString());
        }
        $this->assertSame(1, $freshRecords[0]->from_ayah);
        $this->assertSame(6, $freshRecords[0]->to_ayah);
        $this->assertSame(4, $freshRecords[2]->to_ayah);

        // Zero pages and absent students got no records for this session.
        $this->assertSame(0, MemorizationRecord::where('student_id', $this->storedPosition->id)->where('class_session_id', $this->session->id)->count());
        $this->assertSame(0, MemorizationRecord::where('student_id', $this->absent->id)->where('class_session_id', $this->session->id)->count());
        // History student: only the two not-yet-covered segments were added.
        $this->assertSame(2, MemorizationRecord::where('student_id', $this->withHistory->id)->where('class_session_id', $this->session->id)->count());

        // Attendance is byte-for-byte untouched, including the zero-page present student.
        $this->assertSame($attendanceBefore, AttendanceRecord::orderBy('id')->get(['student_id', 'status'])->toArray());

        // Stored position updated only for students whose records were saved.
        $this->assertSame('الإخلاص', $this->fresh->fresh()->current_surah);
        $this->assertSame(4, $this->fresh->fresh()->current_ayah);
        $this->assertSame('الإخلاص', $this->withHistory->fresh()->current_surah);
        $this->assertSame('الناس', $this->storedPosition->fresh()->current_surah);
        $this->assertSame(6, $this->storedPosition->fresh()->current_ayah);
    }

    public function test_resubmitting_same_student_for_same_session_does_not_duplicate(): void
    {
        $payload = ['students' => [['student_id' => $this->fresh->id, 'pages' => 1]]];

        $this->actingAs($this->teacher->user)
            ->postJson(route('attendance.group-recitation.store', $this->session), $payload)
            ->assertOk()
            ->assertJsonPath('students.0.status', 'saved');
        $countAfterFirst = MemorizationRecord::where('student_id', $this->fresh->id)->count();

        // Double-click / retry of the whole form must not create duplicates.
        $this->actingAs($this->teacher->user)
            ->postJson(route('attendance.group-recitation.store', $this->session), $payload)
            ->assertOk()
            ->assertJsonPath('students.0.status', 'already_recorded');
        $this->assertSame($countAfterFirst, MemorizationRecord::where('student_id', $this->fresh->id)->count());

        // Preview also reports the recorded state so the card locks as "done".
        $this->previewAsTeacher([['student_id' => $this->fresh->id, 'pages' => 1]])
            ->assertOk()
            ->assertJsonPath('students.0.status', 'already_recorded');
    }

    public function test_manual_range_overrides_pages_and_invalid_manual_range_fails_student_only(): void
    {
        // Invalid manual range (end before start on the reverse path) -> failed for that student.
        $this->previewAsTeacher([[
            'student_id' => $this->storedPosition->id,
            'pages' => 1,
            'from_surah_number' => 112,
            'from_ayah' => 4,
            'to_surah_number' => 114,
            'to_ayah' => 1,
        ]])->assertOk()->assertJsonPath('students.0.status', 'failed');

        // Valid manual range saves exactly that range even with pages = 1.
        $this->actingAs($this->teacher->user)
            ->postJson(route('attendance.group-recitation.store', $this->session), ['students' => [[
                'student_id' => $this->fresh->id,
                'pages' => 1,
                'from_surah_number' => 112,
                'from_ayah' => 1,
                'to_surah_number' => 112,
                'to_ayah' => 4,
            ]]])->assertOk()->assertJsonPath('students.0.status', 'saved');

        $record = MemorizationRecord::where('student_id', $this->fresh->id)->sole();
        $this->assertSame('الإخلاص', $record->surah);
        $this->assertSame(1, $record->from_ayah);
        $this->assertSame(4, $record->to_ayah);
        $this->assertSame('الإخلاص', $this->fresh->fresh()->current_surah);
        $this->assertSame(4, $this->fresh->fresh()->current_ayah);
    }

    public function test_other_circle_teacher_is_forbidden_and_draft_session_cannot_save(): void
    {
        $otherTeacherUser = User::where('username', 'gr-other-teacher')->firstOrFail();
        $this->actingAs($otherTeacherUser)
            ->postJson(route('attendance.group-recitation.preview', $this->session), ['students' => [
                ['student_id' => $this->fresh->id, 'pages' => 1],
            ]])->assertForbidden();

        $draft = ClassSession::create([
            'circle_id' => $this->circle->id,
            'session_date' => now()->subDay()->toDateString(),
            'status' => 'draft',
        ]);
        $this->actingAs($this->teacher->user)
            ->postJson(route('attendance.group-recitation.store', $draft), ['students' => [
                ['student_id' => $this->fresh->id, 'pages' => 1],
            ]])->assertStatus(422);
        $this->assertSame(1, MemorizationRecord::count());
    }

    public function test_save_still_works_when_session_column_migration_has_not_run_yet(): void
    {
        // Simulate a database where 2026_12_12_000001 has not been applied:
        // saving a reciting student must not fail with "unknown column".
        \Illuminate\Support\Facades\Schema::table('memorization_records', function (\Illuminate\Database\Schema\Blueprint $table) {
            $table->dropUnique('memorization_records_session_student_range_unique');
        });
        \Illuminate\Support\Facades\Schema::table('memorization_records', function (\Illuminate\Database\Schema\Blueprint $table) {
            $table->dropForeign(['class_session_id']);
        });
        \Illuminate\Support\Facades\Schema::table('memorization_records', function (\Illuminate\Database\Schema\Blueprint $table) {
            $table->dropColumn('class_session_id');
        });

        $this->actingAs($this->teacher->user)
            ->postJson(route('attendance.group-recitation.store', $this->session), ['students' => [
                ['student_id' => $this->fresh->id, 'pages' => 1],
            ]])->assertOk()->assertJsonPath('students.0.status', 'saved');

        $this->assertSame(3, MemorizationRecord::where('student_id', $this->fresh->id)->count());
        $this->assertSame('الإخلاص', $this->fresh->fresh()->current_surah);
    }

    public function test_attendance_show_page_renders_group_recitation_for_present_students(): void
    {
        $this->actingAs($this->teacher->user)
            ->get(route('attendance.show', $this->session))
            ->assertOk()
            ->assertSee('تسميع الحاضرين')
            ->assertSee('جاهز للتسميع')
            ->assertSee('تعديل النطاق يدويًا')
            ->assertSee('حفظ تسميع الحاضرين');
    }
}
