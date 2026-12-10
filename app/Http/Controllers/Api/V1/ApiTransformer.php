<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\AttendanceAdjustment;
use App\Models\AttendanceRecord;
use App\Models\Circle;
use App\Models\CircleEnrollment;
use App\Models\CircleTransfer;
use App\Models\ClassSession;
use App\Models\Course;
use App\Models\CourseEnrollment;
use App\Models\MemorizationRecord;
use App\Models\Student;
use App\Models\StudentMessage;
use App\Models\Teacher;
use App\Models\User;

class ApiTransformer
{
    public static function user(User $user): array
    {
        $user->loadMissing(['student', 'teacher']);

        return [
            'id' => (int) $user->id,
            'name' => (string) $user->name,
            'username' => (string) $user->username,
            'role' => (string) $user->role,
            'is_active' => (bool) $user->is_active,
            'student_id' => $user->student?->id ? (int) $user->student->id : null,
            'teacher_id' => $user->teacher?->id ? (int) $user->teacher->id : null,
        ];
    }

    public static function student(Student $student): array
    {
        $student->loadMissing(['user', 'activeEnrollment.circle']);
        $activeEnrollment = $student->activeEnrollment->first();

        return [
            'id' => (int) $student->id,
            'user_id' => (int) $student->user_id,
            'name' => (string) ($student->user?->name ?? ''),
            'username' => (string) ($student->user?->username ?? ''),
            'is_active' => (bool) ($student->user?->is_active ?? false),
            'phone' => $student->phone,
            'guardian_phone' => $student->guardian_phone,
            'guardian_phone_country_code' => $student->guardian_phone_country_code ?: '+970',
            'guardian_whatsapp_url' => $student->guardian_whatsapp_url,
            'education_stage' => $student->education_stage,
            'current_surah' => $student->current_surah,
            'current_ayah' => $student->current_ayah !== null ? (int) $student->current_ayah : null,
            'tested_juz' => array_values(array_map('intval', $student->tested_juz ?? [])),
            'birth_date' => $student->birth_date?->toDateString(),
            'age' => $student->birth_date?->age,
            'address' => $student->address,
            'school' => $student->school,
            'grade' => $student->grade,
            'notes' => $student->notes,
            'active_circle_id' => $activeEnrollment?->circle_id ? (int) $activeEnrollment->circle_id : null,
            'active_circle_name' => $activeEnrollment?->circle?->name,
            'deleted_at' => $student->deleted_at?->toIso8601String(),
        ];
    }

    public static function studentMessage(StudentMessage $message): array
    {
        $message->loadMissing('sender');

        return [
            'id' => (int) $message->id,
            'student_id' => (int) $message->student_id,
            'sender_name' => $message->sender?->name,
            'title' => (string) $message->title,
            'body' => (string) $message->body,
            'read_at' => $message->read_at?->format('Y-m-d H:i'),
            'created_at' => $message->created_at?->format('Y-m-d H:i') ?? '',
        ];
    }

    public static function teacher(Teacher $teacher): array
    {
        $teacher->loadMissing(['user', 'circles']);

        return [
            'id' => (int) $teacher->id,
            'user_id' => (int) $teacher->user_id,
            'name' => (string) ($teacher->user?->name ?? ''),
            'username' => (string) ($teacher->user?->username ?? ''),
            'is_active' => (bool) ($teacher->user?->is_active ?? false),
            'phone' => $teacher->phone,
            'qualification' => $teacher->qualification,
            'notes' => $teacher->notes,
            'circle_names' => $teacher->circles->pluck('name')->values()->all(),
            'deleted_at' => $teacher->deleted_at?->toIso8601String(),
        ];
    }

    public static function circle(Circle $circle): array
    {
        $circle->loadMissing('teacher.user');
        $studentsCount = $circle->getAttribute('active_students_count')
            ?? $circle->getAttribute('students_count')
            ?? $circle->enrollments()->where('status', 'active')->whereNull('ended_at')->count();

        return [
            'id' => (int) $circle->id,
            'name' => (string) $circle->name,
            'teacher_id' => $circle->teacher_id !== null ? (int) $circle->teacher_id : null,
            'teacher_name' => $circle->teacher?->user?->name,
            'education_stage' => $circle->education_stage,
            'study_days' => $circle->study_days,
            'is_active' => (bool) $circle->is_active,
            'notes' => $circle->notes,
            'active_students_count' => (int) $studentsCount,
        ];
    }

    public static function circleEnrollment(CircleEnrollment $enrollment): array
    {
        $enrollment->loadMissing('student.user');

        return [
            'id' => (int) $enrollment->id,
            'student_id' => (int) $enrollment->student_id,
            'student_name' => (string) ($enrollment->student?->user?->name ?? ''),
            'student_username' => (string) ($enrollment->student?->user?->username ?? ''),
            'student_phone' => $enrollment->student?->phone,
            'education_stage' => $enrollment->student?->education_stage,
            'started_at' => $enrollment->started_at?->toDateString() ?? '',
            'ended_at' => $enrollment->ended_at?->toDateString(),
            'status' => (string) ($enrollment->status ?? 'active'),
        ];
    }

    public static function circleTransfer(CircleTransfer $transfer): array
    {
        $transfer->loadMissing(['student.user', 'fromCircle', 'toCircle']);

        return [
            'id' => (int) $transfer->id,
            'student_name' => (string) ($transfer->student?->user?->name ?? ''),
            'from_circle_name' => $transfer->fromCircle?->name,
            'to_circle_name' => (string) ($transfer->toCircle?->name ?? ''),
            'transferred_at' => $transfer->transferred_at?->toDateString() ?? '',
            'reason' => $transfer->reason,
        ];
    }

    public static function course(Course $course): array
    {
        $enrollmentsCount = $course->getAttribute('enrollments_count')
            ?? $course->enrollments()->where('status', 'active')->count();

        return [
            'id' => (int) $course->id,
            'name' => (string) $course->name,
            'description' => $course->description,
            'trainer_name' => $course->trainer_name,
            'education_stage' => $course->education_stage,
            'starts_on' => $course->starts_on?->toDateString(),
            'ends_on' => $course->ends_on?->toDateString(),
            'meeting_count' => $course->meeting_count !== null ? (int) $course->meeting_count : null,
            'status' => (string) ($course->status ?? 'planned'),
            'enrollments_count' => (int) $enrollmentsCount,
        ];
    }

    public static function courseEnrollment(CourseEnrollment $enrollment): array
    {
        $enrollment->loadMissing(['course', 'student.user']);

        return [
            'id' => (int) $enrollment->id,
            'course_id' => (int) $enrollment->course_id,
            'course_name' => (string) ($enrollment->course?->name ?? ''),
            'student_id' => (int) $enrollment->student_id,
            'student_name' => (string) ($enrollment->student?->user?->name ?? ''),
            'enrolled_at' => $enrollment->enrolled_at?->toDateString() ?? '',
            'status' => (string) ($enrollment->status ?? 'active'),
        ];
    }

    public static function classSession(ClassSession $session): array
    {
        $session->loadMissing(['circle.teacher.user', 'approver']);

        return [
            'id' => (int) $session->id,
            'circle_id' => (int) $session->circle_id,
            'circle_name' => (string) ($session->circle?->name ?? ''),
            'teacher_name' => $session->circle?->teacher?->user?->name,
            'session_date' => $session->session_date?->toDateString() ?? '',
            'status' => (string) ($session->status ?? 'draft'),
            'approved_by_name' => $session->approver?->name,
            'approved_at' => $session->approved_at?->format('Y-m-d H:i'),
        ];
    }

    public static function attendanceAdjustment(AttendanceAdjustment $adjustment): array
    {
        $adjustment->loadMissing('editor');

        return [
            'id' => (int) $adjustment->id,
            'old_status' => (string) $adjustment->old_status,
            'new_status' => (string) $adjustment->new_status,
            'reason' => (string) $adjustment->reason,
            'editor_name' => (string) ($adjustment->editor?->name ?? ''),
            'created_at' => $adjustment->created_at?->format('Y-m-d H:i') ?? '',
        ];
    }

    public static function attendanceRecord(AttendanceRecord $record): array
    {
        $record->loadMissing(['student.user', 'session.circle', 'adjustments.editor']);

        return [
            'id' => (int) $record->id,
            'class_session_id' => (int) $record->class_session_id,
            'student_id' => (int) $record->student_id,
            'student_name' => (string) ($record->student?->user?->name ?? ''),
            'circle_name' => (string) ($record->session?->circle?->name ?? ''),
            'session_date' => $record->session?->session_date?->toDateString() ?? '',
            'status' => (string) $record->status,
            'note' => $record->note,
            'adjustments' => $record->adjustments->map(fn ($adj) => self::attendanceAdjustment($adj))->values()->all(),
        ];
    }

    public static function memorizationRecord(MemorizationRecord $record): array
    {
        $record->loadMissing(['student.user', 'teacher.user', 'circle']);

        return [
            'id' => (int) $record->id,
            'student_id' => (int) $record->student_id,
            'student_name' => (string) ($record->student?->user?->name ?? ''),
            'teacher_id' => (int) $record->teacher_id,
            'teacher_name' => (string) ($record->teacher?->user?->name ?? ''),
            'circle_id' => $record->circle_id !== null ? (int) $record->circle_id : null,
            'circle_name' => $record->circle?->name,
            'recited_at' => $record->recited_at?->toDateString() ?? '',
            'record_type' => (string) ($record->record_type ?? 'memorization'),
            'surah' => (string) $record->surah,
            'from_ayah' => (int) $record->from_ayah,
            'to_ayah' => (int) $record->to_ayah,
            'amount' => $record->amount,
            'notes' => $record->notes,
        ];
    }
}
