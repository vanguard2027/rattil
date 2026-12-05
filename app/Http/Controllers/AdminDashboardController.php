<?php

namespace App\Http\Controllers;

use App\Models\Circle;
use App\Models\Course;
use App\Models\Student;
use App\Models\Teacher;
use Illuminate\View\View;

class AdminDashboardController extends Controller
{
    public function __invoke(): View
    {
        return view('dashboard.admin', [
            'studentCount' => Student::count(),
            'teacherCount' => Teacher::count(),
            'circleCount' => Circle::where('is_active', true)->count(),
            'courseCount' => Course::whereIn('status', ['planned', 'active'])->count(),
        ]);
    }
}
