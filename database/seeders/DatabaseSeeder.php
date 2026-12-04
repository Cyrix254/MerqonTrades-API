<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $email = config('merqon.owner.email');
        $password = config('merqon.owner.password');

        if (!$email || !$password) {
            $this->command->error('Set OWNER_EMAIL and OWNER_PASSWORD in your environment first.');

            return;
        }

        User::updateOrCreate(
            ['email' => strtolower(trim($email))],
            [
                'name' => config('merqon.owner.name'),
                'password' => $password,
                'role' => 'admin',
                'is_active' => true,
            ]
        );
    }
}