<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\Message;
use App\Models\User;

class MessageSeeder extends Seeder
{
    public function run(): void
    {
        $users = User::all();

        foreach ($users as $user) {
            Message::create([
                'content' => "Hello from user {$user->id}",
                'user_id' => $user->id,
            ]);
        }
    }
}
