<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(QuranPagesSeeder::class);

        $username = env('RATTIL_ADMIN_USERNAME');
        $password = env('RATTIL_ADMIN_PASSWORD');

        if (! $username || ! $password) throw new \RuntimeException('Set RATTIL_ADMIN_USERNAME and RATTIL_ADMIN_PASSWORD before creating the first administrator.');
        if (! preg_match('/^[A-Za-z0-9_-]{3,80}$/', $username)) throw new \RuntimeException('RATTIL_ADMIN_USERNAME must be 3–80 letters, numbers, underscores, or hyphens.');
        if (strlen($password) < 4) throw new \RuntimeException('RATTIL_ADMIN_PASSWORD must contain at least 4 characters.');
        if (User::where('username', $username)->exists()) {
            $this->command?->warn('هذا الاسم مستخدم بالفعل؛ لم يتم تغيير الحساب الموجود.');
            return;
        }

        User::create([
            'name' => env('RATTIL_ADMIN_NAME', 'مدير المركز'),
            'username' => $username,
            'password' => $password,
            'role' => User::ROLE_ADMIN,
            'is_active' => true,
        ]);

        $this->command?->info('تم تجهيز حساب المدير المحدد في إعدادات RATTIL.');
    }
}
