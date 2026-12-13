<?php

use App\Http\Controllers\Api\V1\AdminApiController;
use App\Http\Controllers\Api\V1\AppVersionController;
use App\Http\Controllers\Api\V1\AuthApiController;
use App\Http\Controllers\Api\V1\DatabaseSyncController;
use App\Http\Controllers\Api\V1\OperationsApiController;
use App\Http\Controllers\Api\V1\StudentApiController;
use App\Http\Controllers\Api\V1\StudentPortalApiController;
use App\Http\Controllers\Api\V1\TeacherApiController;
use App\Http\Controllers\Api\V1\WeeklyReportApiController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    Route::get('/test', function () {
        return response()->json([
            'success' => true,
            'message' => 'Rattil API is working!',
        ]);
    });

    // Public: latest Android app version (used by the in-app update prompt)
    Route::get('/app/version', AppVersionController::class)->middleware('throttle:60,1');

    // Legacy student-only login endpoint (preserved for compatibility)
    Route::post('/login', [StudentApiController::class, 'login'])->middleware('throttle:login');

    // Unified multi-role Auth endpoints
    Route::post('/auth/login', [AuthApiController::class, 'login'])->middleware('throttle:login');

    // Local <-> hosting database sync (shared-secret protected, no user auth)
    Route::get('/internal/db-sync/export', [DatabaseSyncController::class, 'export'])->middleware('throttle:30,1');
    Route::post('/internal/db-sync/import', [DatabaseSyncController::class, 'import'])->middleware('throttle:30,1');

    Route::middleware(['auth:sanctum', 'active'])->group(function () {
        Route::post('/auth/logout', [AuthApiController::class, 'logout']);
        Route::get('/auth/me', [AuthApiController::class, 'me']);

        // Legacy student-only auth endpoints (preserved)
        Route::middleware('abilities:student-api')->group(function () {
            Route::get('/me', [StudentApiController::class, 'me']);
            Route::post('/logout', [StudentApiController::class, 'logout']);
            Route::get('/student/profile', [StudentApiController::class, 'profile']);
        });

        // Admin Portal API
        Route::prefix('admin')->middleware('role:admin')->group(function () {
            Route::get('/dashboard', [AdminApiController::class, 'dashboard']);
            Route::get('/reports', [AdminApiController::class, 'reports']);

            Route::get('/students', [AdminApiController::class, 'students']);
            Route::post('/students', [AdminApiController::class, 'storeStudent']);
            Route::get('/students/trashed', [AdminApiController::class, 'trashedStudents']);
            Route::post('/students/{student}/restore', [AdminApiController::class, 'restoreStudent']);
            Route::get('/students/{student}', [AdminApiController::class, 'showStudent']);
            Route::put('/students/{student}', [AdminApiController::class, 'updateStudent']);
            Route::delete('/students/{student}', [AdminApiController::class, 'destroyStudent']);
            Route::post('/students/{student}/messages', [AdminApiController::class, 'sendStudentMessage']);

            Route::get('/teachers', [AdminApiController::class, 'teachers']);
            Route::post('/teachers', [AdminApiController::class, 'storeTeacher']);
            Route::get('/teachers/trashed', [AdminApiController::class, 'trashedTeachers']);
            Route::post('/teachers/{teacher}/restore', [AdminApiController::class, 'restoreTeacher']);
            Route::put('/teachers/{teacher}', [AdminApiController::class, 'updateTeacher']);
            Route::delete('/teachers/{teacher}', [AdminApiController::class, 'destroyTeacher']);

            Route::get('/circles', [AdminApiController::class, 'circles']);
            Route::post('/circles', [AdminApiController::class, 'storeCircle']);
            Route::get('/circles/{circle}', [AdminApiController::class, 'showCircle']);
            Route::put('/circles/{circle}', [AdminApiController::class, 'updateCircle']);
            Route::delete('/circles/{circle}', [AdminApiController::class, 'destroyCircle']);
            Route::post('/circles/{circle}/enrollments', [AdminApiController::class, 'enrollCircle']);
            Route::post('/circles/{circle}/students/{student}/transfer', [AdminApiController::class, 'transferCircleStudent']);
            Route::delete('/circles/{circle}/students/{student}', [AdminApiController::class, 'removeCircleStudent']);

            Route::get('/courses', [AdminApiController::class, 'courses']);
            Route::post('/courses', [AdminApiController::class, 'storeCourse']);
            Route::get('/courses/{course}', [AdminApiController::class, 'showCourse']);
            Route::put('/courses/{course}', [AdminApiController::class, 'updateCourse']);
            Route::delete('/courses/{course}', [AdminApiController::class, 'destroyCourse']);
            Route::post('/courses/{course}/enrollments', [AdminApiController::class, 'enrollCourse']);
            Route::delete('/courses/{course}/enrollments/{enrollment}', [AdminApiController::class, 'unenrollCourse']);
        });

        // Shared Attendance & Memorization (Admin + Teacher)
        Route::middleware('role:admin,teacher')->group(function () {
            Route::get('/attendance', [OperationsApiController::class, 'attendanceIndex']);
            Route::post('/attendance', [OperationsApiController::class, 'attendanceStore']);
            Route::get('/attendance/{attendance}', [OperationsApiController::class, 'attendanceShow']);
            Route::post('/attendance/{attendance}/approve', [OperationsApiController::class, 'attendanceApprove']);
            Route::post('/attendance/{attendance}/correct', [OperationsApiController::class, 'attendanceCorrect'])->middleware('role:admin');
            Route::delete('/attendance/{attendance}', [OperationsApiController::class, 'attendanceDestroy']);

            Route::get('/memorization', [OperationsApiController::class, 'memorizationIndex']);
            Route::get('/memorization/options', [OperationsApiController::class, 'memorizationOptions']);
            Route::get('/memorization/previous', [OperationsApiController::class, 'memorizationPrevious']);
            Route::post('/memorization', [OperationsApiController::class, 'memorizationStore']);

            // Weekly follow-up & evaluation (additive; existing endpoints unchanged)
            Route::get('/weekly-reports', [WeeklyReportApiController::class, 'index']);
            Route::post('/weekly-reports/generate', [WeeklyReportApiController::class, 'generate']);
            Route::get('/weekly-reports/{report}', [WeeklyReportApiController::class, 'show']);
            Route::post('/weekly-reports/{report}/refresh', [WeeklyReportApiController::class, 'refresh']);
            Route::post('/weekly-reports/{report}/approve', [WeeklyReportApiController::class, 'approve']);
            Route::put('/weekly-reports/{report}', [WeeklyReportApiController::class, 'updateNotes']);
            Route::get('/weekly-minimums', [WeeklyReportApiController::class, 'minimums']);
            Route::put('/weekly-minimums/{student}', [WeeklyReportApiController::class, 'updateMinimum']);
            Route::get('/reports/monthly', [WeeklyReportApiController::class, 'monthly']);
        });

        // Teacher Portal API
        Route::prefix('teacher')->middleware('role:teacher')->group(function () {
            Route::get('/dashboard', [TeacherApiController::class, 'dashboard']);
            Route::get('/circles/{circle}', [TeacherApiController::class, 'circle']);
            Route::get('/students/{student}', [TeacherApiController::class, 'student']);
        });

        // Student Portal API
        Route::prefix('student')->middleware('role:student')->group(function () {
            Route::get('/dashboard', [StudentPortalApiController::class, 'dashboard']);
            Route::put('/profile', [StudentPortalApiController::class, 'updateProfile']);
            Route::get('/notifications', [StudentPortalApiController::class, 'notifications']);
            Route::post('/notifications/{message}/read', [StudentPortalApiController::class, 'markNotificationRead']);
            Route::get('/weekly-plan', [WeeklyReportApiController::class, 'studentPlan']);
            Route::get('/weekly-reports', [WeeklyReportApiController::class, 'studentReports']);
            Route::get('/reports/monthly', [WeeklyReportApiController::class, 'studentMonthly']);
        });
    });
});
