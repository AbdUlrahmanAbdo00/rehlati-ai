<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

class UserSeeder extends Seeder
{
    public function run(): void
    {
        User::firstOrCreate(
            ['email' => 'admin@rehlati.ai'],
            [
                'name'        => 'مدير النظام',
                'role'        => 'Admin',
                'is_verified' => true,
            ]
        );
    }
}
