<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            SystemConfigSeeder::class,
            AdminSeeder::class,
        ]);

        // Dữ liệu mẫu chỉ nạp ở môi trường local để không lọt tài khoản demo lên production
        if (app()->environment('local')) {
            $this->call(DemoSeeder::class);
        }
    }
}
