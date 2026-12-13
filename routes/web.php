<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\AdminDashboardController;
use App\Http\Controllers\TeacherDashboardController;
use App\Http\Controllers\StudentDashboardController;
use App\Http\Controllers\StudentProfileController;
use App\Http\Controllers\StudentNotificationsController;
use App\Http\Controllers\Admin\StudentController;
use App\Http\Controllers\Admin\TeacherController;
use App\Http\Controllers\Admin\CircleController;
use App\Http\Controllers\Admin\CircleExportController;
use App\Http\Controllers\Admin\CourseController;
use App\Http\Controllers\Admin\ReportController;
use App\Http\Controllers\AttendanceController;
use App\Http\Controllers\GroupRecitationController;
use App\Http\Controllers\MemorizationController;
use App\Http\Controllers\ReportsController;
use App\Http\Controllers\StudentWeeklyPlanController;
use App\Http\Controllers\TeacherPortalController;
use App\Http\Controllers\WeeklyReportController;

Route::view('/', 'public.home')->name('home');

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthenticatedSessionController::class, 'create'])->name('login');
    Route::post('/login', [AuthenticatedSessionController::class, 'store'])->middleware('throttle:login')->name('login.store');
});

Route::post('/logout', [AuthenticatedSessionController::class, 'destroy'])->middleware('auth')->name('logout');

Route::middleware('auth')->group(function () {
    Route::get('/dashboard', function () {
        return redirect()->route(auth()->user()->role.'.dashboard');
    })->name('dashboard');

    Route::get('/admin/dashboard', AdminDashboardController::class)->middleware('role:admin')->name('admin.dashboard');
    Route::get('/teacher/dashboard', TeacherDashboardController::class)->middleware('role:teacher')->name('teacher.dashboard');
    Route::get('/student/dashboard', StudentDashboardController::class)->middleware('role:student')->name('student.dashboard');
    Route::get('/student/profile', [StudentProfileController::class, 'edit'])->middleware('role:student')->name('student.profile.edit');
    Route::put('/student/profile', [StudentProfileController::class, 'update'])->middleware('role:student')->name('student.profile.update');
    Route::get('/student/notifications', [StudentNotificationsController::class, 'index'])->middleware('role:student')->name('student.notifications.index');
    Route::post('/student/notifications/{message}/read', [StudentNotificationsController::class, 'markRead'])->middleware('role:student')->name('student.notifications.read');
    Route::get('/student/weekly-plan', StudentWeeklyPlanController::class)->middleware('role:student')->name('student.weekly-plan');

    // Unified reports (weekly + monthly + export), scoped per role
    Route::middleware('role:admin,teacher,student')->group(function () {
        Route::get('/reports', [ReportsController::class, 'index'])->name('reports.index');
        Route::get('/reports/export', [ReportsController::class, 'export'])->name('reports.export');
        Route::get('/reports/student/{student}', [ReportsController::class, 'studentDetail'])->name('reports.student');
    });

    Route::prefix('teacher')->name('teacher.')->middleware('role:teacher')->group(function () {
        Route::get('circles', [TeacherPortalController::class, 'circles'])->name('circles.index');
        Route::get('circles/{circle}', [TeacherPortalController::class, 'circle'])->name('circles.show');
        Route::get('students/{student}', [TeacherPortalController::class, 'student'])->name('students.show');
    });

    Route::prefix('admin')->name('admin.')->middleware('role:admin')->group(function () {
        Route::get('students/trashed', [StudentController::class, 'trashed'])->name('students.trashed');
        Route::post('students/bulk-messages', [StudentController::class, 'sendBulkMessage'])->name('students.bulk-messages');
        Route::post('students/bulk-archive', [StudentController::class, 'bulkDestroy'])->name('students.bulk-archive');
        Route::post('students/bulk-restore', [StudentController::class, 'bulkRestore'])->name('students.bulk-restore');
        Route::post('students/bulk-force-delete', [StudentController::class, 'bulkForceDelete'])->name('students.bulk-force-delete');
        Route::post('students/{student}/restore', [StudentController::class, 'restore'])->name('students.restore');
        Route::delete('students/{student}/force-delete', [StudentController::class, 'forceDelete'])->name('students.force-delete');
        Route::resource('students', StudentController::class)->except('show');
        Route::get('students/{student}', [StudentController::class, 'show'])->name('students.show');
        Route::post('students/{student}/messages', [StudentController::class, 'sendMessage'])->name('students.messages.store');
        Route::get('teachers/trashed', [TeacherController::class, 'trashed'])->name('teachers.trashed');
        Route::post('teachers/bulk-archive', [TeacherController::class, 'bulkDestroy'])->name('teachers.bulk-archive');
        Route::post('teachers/bulk-restore', [TeacherController::class, 'bulkRestore'])->name('teachers.bulk-restore');
        Route::post('teachers/bulk-force-delete', [TeacherController::class, 'bulkForceDelete'])->name('teachers.bulk-force-delete');
        Route::post('teachers/{teacher}/restore', [TeacherController::class, 'restore'])->name('teachers.restore');
        Route::delete('teachers/{teacher}/force-delete', [TeacherController::class, 'forceDelete'])->name('teachers.force-delete');
        Route::resource('teachers', TeacherController::class);
        Route::get('circles/export', [CircleExportController::class, 'export'])->name('circles.export');
        Route::resource('circles', CircleController::class);
        Route::post('circles/{circle}/enrollments', [CircleController::class, 'enroll'])->name('circles.enrollments.store');
        Route::post('circles/{circle}/students/{student}/transfer', [CircleController::class, 'transfer'])->name('circles.students.transfer');
        Route::delete('circles/{circle}/students/{student}', [CircleController::class, 'removeStudent'])->name('circles.students.destroy');
        Route::resource('courses', CourseController::class);
        Route::post('courses/{course}/enrollments', [CourseController::class, 'enroll'])->name('courses.enrollments.store');
        Route::delete('courses/{course}/enrollments/{enrollment}', [CourseController::class, 'unenroll'])->name('courses.enrollments.destroy');
        Route::get('reports', [ReportController::class, 'index'])->name('reports.index');
    });

    Route::middleware('role:admin,teacher')->group(function () {
        Route::get('/attendance', [AttendanceController::class, 'index'])->name('attendance.index');
        Route::get('/attendance/create', [AttendanceController::class, 'create'])->name('attendance.create');
        Route::post('/attendance', [AttendanceController::class, 'store'])->name('attendance.store');
        Route::get('/attendance/{attendance}', [AttendanceController::class, 'show'])->name('attendance.show');
        Route::post('/attendance/{attendance}/approve', [AttendanceController::class, 'approve'])->name('attendance.approve');
        Route::post('/attendance/{attendance}/corrections', [AttendanceController::class, 'correct'])->middleware('role:admin')->name('attendance.correct');
        Route::delete('/attendance/{attendance}', [AttendanceController::class, 'destroy'])->name('attendance.destroy');
        Route::post('/attendance/{attendance}/archive', [AttendanceController::class, 'archive'])->name('attendance.archive');
        Route::post('/attendance/{attendance}/restore', [AttendanceController::class, 'restore'])->name('attendance.restore');
        Route::post('/attendance/{attendance}/group-recitation/preview', [GroupRecitationController::class, 'preview'])->name('attendance.group-recitation.preview');
        Route::post('/attendance/{attendance}/group-recitation', [GroupRecitationController::class, 'store'])->name('attendance.group-recitation.store');
        Route::get('/memorization', [MemorizationController::class, 'index'])->name('memorization.index');
        Route::get('/memorization/create', [MemorizationController::class, 'create'])->name('memorization.create');
        Route::get('/memorization/previous', [MemorizationController::class, 'previous'])->name('memorization.previous');
        Route::post('/memorization', [MemorizationController::class, 'store'])->name('memorization.store');
        Route::post('/memorization/{record}/archive', [MemorizationController::class, 'archive'])->name('memorization.archive');
        Route::post('/memorization/{record}/restore', [MemorizationController::class, 'restore'])->name('memorization.restore');

        // Weekly follow-up & evaluation (additive)
        Route::get('/weekly-reports', [WeeklyReportController::class, 'index'])->name('weekly-reports.index');
        Route::post('/weekly-reports/generate', [WeeklyReportController::class, 'generate'])->name('weekly-reports.generate');
        Route::get('/weekly-reports/{report}', [WeeklyReportController::class, 'show'])->name('weekly-reports.show');
        Route::post('/weekly-reports/{report}/refresh', [WeeklyReportController::class, 'refresh'])->name('weekly-reports.refresh');
        Route::post('/weekly-reports/{report}/approve', [WeeklyReportController::class, 'approve'])->name('weekly-reports.approve');
        Route::put('/weekly-reports/{report}', [WeeklyReportController::class, 'updateNotes'])->name('weekly-reports.update');
        Route::get('/weekly-minimums', [WeeklyReportController::class, 'minimums'])->name('weekly-minimums.index');
        Route::put('/weekly-minimums/{student}', [WeeklyReportController::class, 'updateMinimum'])->name('weekly-minimums.update');
    });
});
