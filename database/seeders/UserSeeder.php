<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class UserSeeder extends Seeder
{
    public function run(): void
    {
        $users = User::factory()->count(5)->create(fn () => [
            'password' => Hash::make(Str::random(64)),
        ]);

        $this->callWith(MessageSeeder::class, ['users' => $users]);
    }
}
