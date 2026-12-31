<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Seeder;

class MessageSeeder extends Seeder
{
    public function run(Collection $users): void
    {
        $users->each(function (User $user) {
            $user->messages()->firstOrCreate(['content' => "Hello from user {$user->id}"]);
        });
    }
}
