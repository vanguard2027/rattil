<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\View\View;

class StudentDashboardController extends Controller
{
    public function __invoke(Request $request): View
    {
        $student = $request->user()->student;
        if ($student) {
            $student->setAttribute('unread_notifications_count', $student->messages()->whereNull('read_at')->count());
            $student->load('activeEnrollment.circle.teacher.user');
            $student->loadCount([
                'attendanceRecords as present_count' => fn ($query) => $query->where('status', 'present'),
                'attendanceRecords as absent_count' => fn ($query) => $query->where('status', 'absent'),
            ]);
            $student->setRelation('attendanceRecords', $student->attendanceRecords()->with('session.circle')->latest()->limit(15)->get());
            $student->setRelation('memorizationRecords', $student->memorizationRecords()->with('teacher.user')->latest('recited_at')->limit(10)->get());
            $student->setRelation('courseEnrollments', $student->courseEnrollments()->with('course')->latest()->limit(20)->get());
        }
        return view('dashboard.student', compact('student'));
    }
}
