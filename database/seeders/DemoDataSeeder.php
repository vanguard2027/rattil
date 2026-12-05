<?php

namespace Database\Seeders;

use App\Models\Course;
use App\Models\Student;
use App\Models\Teacher;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class DemoDataSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('local')) {
            throw new RuntimeException('DemoDataSeeder can only run in the local environment.');
        }

        $password = env('RATTIL_DEMO_PASSWORD', 'RattilDemo2026!');
        if (strlen($password) < 12) {
            throw new RuntimeException('RATTIL_DEMO_PASSWORD must contain at least 12 characters.');
        }

        $firstNames = ['أحمد', 'محمد', 'محمود', 'يوسف', 'عمر', 'عبدالله', 'إبراهيم', 'خالد', 'سليم', 'معاذ', 'آدم', 'يحيى', 'حمزة', 'أنس', 'باسل', 'ليث', 'ريان', 'سارة', 'مريم', 'نور'];
        $familyNames = ['الحسن', 'الخطيب', 'النجار', 'الخالدي', 'العلي', 'الزعبي', 'التميمي', 'القدومي', 'الرفاعي', 'الديري'];
        $stages = array_keys(Course::EDUCATION_STAGES);

        DB::transaction(function () use ($password, $firstNames, $familyNames, $stages) {
            for ($number = 1; $number <= 100; $number++) {
                $username = sprintf('demo_student_%03d', $number);
                $user = User::firstOrCreate(
                    ['username' => $username],
                    ['name' => $firstNames[($number - 1) % count($firstNames)].' '.$familyNames[intdiv($number - 1, count($firstNames))], 'password' => $password, 'role' => User::ROLE_STUDENT, 'is_active' => true]
                );

                if ($user->role !== User::ROLE_STUDENT) {
                    throw new RuntimeException("The username {$username} is already used by a non-student account.");
                }

                Student::withTrashed()->firstOrCreate(
                    ['user_id' => $user->id],
                    ['phone' => sprintf('059%07d', $number), 'guardian_phone' => sprintf('056%07d', $number), 'education_stage' => $stages[min(2, intdiv($number - 1, 34))]]
                );
            }

            $teacherNames = ['الشيخ عبدالرحمن الحسن', 'الشيخ محمود الخطيب', 'الشيخ يوسف النجار', 'الشيخ عمر الخالدي', 'الشيخ إبراهيم العلي', 'الشيخ خالد الزعبي', 'الشيخ سليم التميمي', 'الشيخ معاذ القدومي', 'الشيخ يحيى الرفاعي', 'الشيخ حمزة الديري'];
            foreach ($teacherNames as $index => $name) {
                $username = sprintf('demo_teacher_%03d', $index + 1);
                $user = User::firstOrCreate(
                    ['username' => $username],
                    ['name' => $name, 'password' => $password, 'role' => User::ROLE_TEACHER, 'is_active' => true]
                );

                if ($user->role !== User::ROLE_TEACHER) {
                    throw new RuntimeException("The username {$username} is already used by a non-teacher account.");
                }

                Teacher::withTrashed()->firstOrCreate(
                    ['user_id' => $user->id],
                    ['phone' => sprintf('058%07d', $index + 1), 'qualification' => 'إجازة في القرآن الكريم']
                );
            }

            $courses = [
                ['name' => 'حفظ قصار السور', 'education_stage' => 'primary', 'trainer_name' => $teacherNames[0]],
                ['name' => 'التلاوة والتجويد للمبتدئين', 'education_stage' => 'primary', 'trainer_name' => $teacherNames[1]],
                ['name' => 'حفظ جزء عم وتبارك', 'education_stage' => 'intermediate', 'trainer_name' => $teacherNames[2]],
                ['name' => 'أحكام التجويد المتقدمة', 'education_stage' => 'intermediate', 'trainer_name' => $teacherNames[3]],
                ['name' => 'إتقان القرآن ومراجعته', 'education_stage' => 'secondary', 'trainer_name' => $teacherNames[4]],
            ];

            foreach ($courses as $course) {
                Course::withTrashed()->firstOrCreate(
                    ['name' => $course['name']],
                    $course + ['description' => 'دورة تجريبية لإعداد واختبار نظام رتل.', 'status' => 'active', 'meeting_count' => 12]
                );
            }
        });

        $this->command?->info('تم تجهيز 100 طالب و10 محفّظين و5 دورات تجريبية.');
        $this->command?->line('أسماء الدخول: demo_student_001–demo_student_100 و demo_teacher_001–demo_teacher_010');
        $this->command?->line('كلمة المرور الافتراضية: '.$password);
    }
}
