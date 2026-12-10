<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class StudentProfileController extends Controller
{
    public function edit(Request $request): View
    {
        return view('student.profile', ['student' => $request->user()->student]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'birth_date' => ['required', 'date', 'before_or_equal:today'],
            'address' => ['required', 'string', 'max:255'],
            'school' => ['required', 'string', 'max:255'],
            'grade' => ['required', 'string', 'max:50'],
            'phone' => ['nullable', 'string', 'max:30'],
            'guardian_phone' => ['required', 'string', 'max:30'],
            'guardian_phone_country_code' => ['required', 'in:+972,+970'],
        ]);

        $student = $request->user()->student;
        if (! $student) {
            abort(404);
        }

        $student->user->update(['name' => $data['name']]);
        $student->update(collect($data)->except('name')->all());

        return redirect()->route('student.dashboard')->with('status', 'تم حفظ البيانات الشخصية والتعليمية.');
    }
}
