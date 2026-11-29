<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;

class CreateAdmin extends Command
{
    protected $signature = 'admin:create {email} {--name=Quản trị viên} {--password= : Bỏ trống để nhập ẩn}';

    protected $description = 'Tạo (hoặc nâng quyền) tài khoản Admin';

    public function handle(): int
    {
        $email = strtolower($this->argument('email'));
        $password = $this->option('password') ?: $this->secret('Mật khẩu (tối thiểu 8 ký tự)');

        if (strlen((string) $password) < 8) {
            $this->error('Mật khẩu phải có ít nhất 8 ký tự.');

            return self::FAILURE;
        }

        $user = User::updateOrCreate(
            ['email' => $email],
            ['full_name' => $this->option('name'), 'password_hash' => Hash::make($password), 'role' => 'admin', 'status' => 'active']
        );

        $this->info("Admin sẵn sàng: {$user->email}");

        return self::SUCCESS;
    }
}
