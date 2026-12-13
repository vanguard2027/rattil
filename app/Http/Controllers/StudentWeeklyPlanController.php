<?php

namespace App\Http\Controllers;

use App\Services\WeeklyReportService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

class StudentWeeklyPlanController extends Controller
{
    public function __construct(private readonly WeeklyReportService $service)
    {
    }

    public function __invoke(Request $request): View
    {
        $student = $request->user()->student;
        abort_unless($student, 404);

        $currentWeek = $this->service->preview($student);
        $history = Schema::hasTable('student_weekly_reports')
            ? $student->weeklyReports()->latest('week_start')->limit(12)->get()
            : collect();

        return view('student.weekly-plan', compact('student', 'currentWeek', 'history'));
    }
}
