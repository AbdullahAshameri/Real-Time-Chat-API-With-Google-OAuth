<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\User;
use Illuminate\Support\Facades\Hash;

class UserSeeder extends Seeder
{
    public function run(): void
    {
        // 5 مستخدمين عشوائيين
        User::factory()->count(5)->create();

        // مستخدم تجريبي بكلمة مرور معروفة
        User::create([
            'name' => 'Abdullah',
            'email' => 'abdullah@gmail.com',
            'password' => Hash::make('123456789'), // كلمة المرور المعروفة
        ]);
    }
}
