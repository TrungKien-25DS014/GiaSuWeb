<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class AdminSeeder extends Seeder
{
    /** Tài khoản admin gốc. Thông tin lấy từ .env: ADMIN_EMAIL / ADMIN_PASSWORD. */
    public function run(): void
    {
        $email = strtolower(env('ADMIN_EMAIL', 'admin@giasu.local'));

        User::firstOrCreate(['email' => $email], [
            'full_name' => env('ADMIN_NAME', 'Quản trị viên'),
            'password_hash' => Hash::make(env('ADMIN_PASSWORD', 'ChangeMe@123')),
            'role' => 'admin',
            'status' => 'active',
        ]);
    }
}
